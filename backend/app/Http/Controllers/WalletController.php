<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Notifications\AccountNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WalletController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        // Read the ledger balance and both withdrawal totals in one database snapshot.
        $wallet = $request->user()->wallet()
            ->withSum(['withdrawalRequests as reserved_balance' => fn ($query) => $query->whereIn('status', Wallet::RESERVED_WITHDRAWAL_STATUSES)], 'amount')
            ->withSum(['withdrawalRequests as pending_withdrawal_amount' => fn ($query) => $query->where('status', 'pending')], 'amount')
            ->firstOrFail();
        $reserved = bcadd((string) ($wallet->reserved_balance ?? '0'), '0', 3);

        return response()->json([
            ...$wallet->toArray(),
            'available_balance' => $wallet->availableBalance($reserved),
            'reserved_balance' => $reserved,
            'pending_withdrawal_amount' => bcadd((string) ($wallet->pending_withdrawal_amount ?? '0'), '0', 3),
        ]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $wallet = $request->user()->wallet()->firstOrFail();

        return response()->json($wallet->transactions()->latest('id')->paginate(20));
    }

    public function withdrawals(Request $request): JsonResponse
    {
        $wallet = $request->user()->wallet()->firstOrFail();

        return response()->json($wallet->withdrawalRequests()->latest('id')->paginate(20));
    }

    public function adminWithdrawals(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'completed'])],
        ]);

        return response()->json(WithdrawalRequest::query()
            ->where('status', $filters['status'] ?? 'pending')
            ->with('wallet.user:id,name,email')->oldest('id')->paginate(20)->withQueryString());
    }

    public function review(Request $request, WithdrawalRequest $withdrawal): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'admin_notes' => ['required_if:decision,rejected', 'nullable', 'string', 'max:3000'],
        ]);

        $withdrawal = DB::transaction(function () use ($request, $withdrawal, $data): WithdrawalRequest {
            $locked = WithdrawalRequest::lockForUpdate()->findOrFail($withdrawal->id);
            abort_unless($locked->status === 'pending', 409, 'This withdrawal has already been reviewed.');

            $locked->forceFill([
                'status' => $data['decision'],
                'reviewed_by' => $request->user()->id,
                'admin_notes' => $data['admin_notes'] ?? null,
                'reviewed_at' => now(),
            ])->save();
            $locked->wallet->user->notify(new AccountNotification('withdrawal_'.$locked->status, ['withdrawal_id' => $locked->id]));

            return $locked->unsetRelation('wallet');
        });

        return response()->json($withdrawal);
    }

    public function process(WithdrawalRequest $withdrawal): JsonResponse
    {
        $withdrawal = DB::transaction(function () use ($withdrawal): WithdrawalRequest {
            // Hold the wallet lock for the balance check, debit, and ledger write.
            $wallet = Wallet::lockForUpdate()->findOrFail($withdrawal->wallet_id);
            $locked = WithdrawalRequest::lockForUpdate()->findOrFail($withdrawal->id);
            if ($locked->status === 'completed') {
                return $locked;
            }
            abort_unless($locked->status === 'approved', 409, 'Only approved withdrawals can be processed.');
            abort_if(bccomp($locked->amount, '0', 3) <= 0, 409, 'The withdrawal amount is invalid.');
            abort_if(bccomp($wallet->balance, $locked->amount, 3) < 0, 409, 'The wallet has insufficient funds.');

            $wallet->balance = bcsub($wallet->balance, $locked->amount, 3);
            $wallet->save();

            $transaction = new Transaction;
            $transaction->forceFill([
                'type' => 'withdrawal',
                'amount' => $locked->amount,
                'direction' => 'debit',
                'status' => 'completed',
            ]);
            $transaction->reference()->associate($locked);
            $wallet->transactions()->save($transaction);

            $locked->status = 'completed';
            $locked->save();
            $wallet->user->notify(new AccountNotification('withdrawal_completed', ['withdrawal_id' => $locked->id]));

            return $locked;
        });

        return response()->json($withdrawal);
    }

    public function deposit(Request $request): JsonResponse
    {
        $data = $this->validateAmount($request);

        [$transaction, $created] = DB::transaction(function () use ($request, $data): array {
            $wallet = $request->user()->wallet()->lockForUpdate()->firstOrFail();
            $existing = $wallet->transactions()->where('type', 'deposit')->where('request_key', $data['request_key'])->first();
            if ($existing) {
                abort_if(bccomp($existing->amount, (string) $data['amount'], 3) !== 0, 409, 'This request key was used for a different deposit.');

                return [$existing, false];
            }

            $balance = bcadd($wallet->balance, (string) $data['amount'], 3);
            abort_if(bccomp($balance, Wallet::MAX_BALANCE, 3) > 0, 409, 'The resulting balance is too large.');
            $wallet->balance = $balance;
            $wallet->save();

            $deposit = new Transaction;
            $deposit->forceFill([
                'type' => 'deposit', 'amount' => $data['amount'], 'direction' => 'credit',
                'status' => 'completed', 'request_key' => $data['request_key'],
            ]);
            $wallet->transactions()->save($deposit);

            return [$deposit, true];
        });

        return response()->json($transaction, $created ? 201 : 200);
    }

    public function requestWithdrawal(Request $request): JsonResponse
    {
        $data = $this->validateAmount($request);

        [$withdrawal, $created] = DB::transaction(function () use ($request, $data): array {
            $wallet = $request->user()->wallet()->lockForUpdate()->firstOrFail();
            $existing = $wallet->withdrawalRequests()->where('request_key', $data['request_key'])->first();
            if ($existing) {
                abort_if(bccomp($existing->amount, (string) $data['amount'], 3) !== 0, 409, 'This request key was used for a different withdrawal.');

                return [$existing, false];
            }

            abort_if(bccomp($wallet->availableBalance(), (string) $data['amount'], 3) < 0, 409, 'The wallet has insufficient available funds.');
            $withdrawal = new WithdrawalRequest;
            $withdrawal->forceFill(['amount' => $data['amount'], 'request_key' => $data['request_key'], 'status' => 'pending']);
            $wallet->withdrawalRequests()->save($withdrawal);

            return [$withdrawal, true];
        });

        return response()->json($withdrawal, $created ? 201 : 200);
    }

    private function validateAmount(Request $request): array
    {
        $request->merge(['request_key' => $request->header('Idempotency-Key')]);
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'decimal:0,3', 'min:0.001', 'max:'.Wallet::MAX_BALANCE],
        ]);
        $data['request_key'] = strtolower($data['request_key']);

        return $data;
    }
}
