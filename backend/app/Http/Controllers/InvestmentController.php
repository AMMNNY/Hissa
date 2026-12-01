<?php

namespace App\Http\Controllers;

use App\Models\Investment;
use App\Models\Property;
use App\Models\ShareLot;
use App\Models\ShareTrade;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Notifications\AccountNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvestmentController extends Controller
{
    public function purchase(Request $request, Property $property): JsonResponse
    {
        $request->merge(['request_key' => $request->header('Idempotency-Key')]);
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'shares_count' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ]);
        $key = strtolower($data['request_key']);
        $buyer = $request->user();

        [$investment, $created] = DB::transaction(function () use ($buyer, $property, $data, $key): array {
            $listing = Property::lockForUpdate()->findOrFail($property->id);
            abort_if($buyer->id === $listing->owner_id, 409, 'You cannot buy shares from yourself.');
            // Lock the two wallets in a consistent order before reading their balances.
            $wallets = Wallet::whereIn('user_id', [$buyer->id, $listing->owner_id])->orderBy('id')
                ->lockForUpdate()->get()->keyBy('user_id');
            $buyerWallet = $wallets->get($buyer->id);
            $ownerWallet = $wallets->get($listing->owner_id);
            abort_unless($buyerWallet && $ownerWallet, 409, 'Both parties must have a wallet.');

            $existing = $buyerWallet->transactions()->where('type', 'investment')->where('request_key', $key)->first();
            if ($existing) {
                $investment = $existing->reference;
                abort_unless($investment instanceof Investment && $investment->property_id === $listing->id
                    && $investment->shares_count === (int) $data['shares_count'], 409, 'This request key was used for a different purchase.');

                return [$investment, false];
            }

            abort_unless($listing->status === 'open' && $listing->verification_status === 'approved', 409, 'This property is not open for investment.');
            abort_if($listing->sale()->where('status', '!=', 'rejected')->exists(), 409, 'A sale has already been reported for this property.');

            $purchased = (int) $listing->investments()->where('status', '!=', 'cancelled')->sum('shares_count');
            $shares = (int) $data['shares_count'];
            abort_if($shares > $listing->offered_shares - $purchased, 409, 'Not enough shares are available.');

            $cost = bcmul($listing->share_price, (string) $shares, 3);
            abort_if(bccomp($cost, '0', 3) <= 0, 409, 'The listing has an invalid share price.');
            abort_if(bccomp($buyerWallet->availableBalance(), $cost, 3) < 0, 409, 'The wallet has insufficient available funds.');
            $ownerBalance = bcadd($ownerWallet->balance, $cost, 3);
            abort_if(bccomp($ownerBalance, Wallet::MAX_BALANCE, 3) > 0, 409, 'The owner wallet cannot receive this payment.');

            $investment = new Investment;
            $investment->forceFill([
                'user_id' => $buyer->id, 'shares_count' => $shares, 'share_price' => $listing->share_price,
                'total_amount' => $cost, 'status' => 'active',
            ]);
            $listing->investments()->save($investment);

            $lot = new ShareLot;
            $lot->forceFill([
                'investment_id' => $investment->id, 'user_id' => $buyer->id, 'property_id' => $listing->id,
                'shares_count' => $shares, 'cost_per_share' => $listing->share_price, 'acquired_at' => $investment->created_at,
            ])->save();

            $buyerWallet->balance = bcsub($buyerWallet->balance, $cost, 3);
            $buyerWallet->save();
            $ownerWallet->balance = $ownerBalance;
            $ownerWallet->save();

            $debit = new Transaction;
            $debit->forceFill([
                'type' => 'investment', 'amount' => $cost, 'direction' => 'debit', 'status' => 'completed', 'request_key' => $key,
            ]);
            $debit->reference()->associate($investment);
            $buyerWallet->transactions()->save($debit);

            $credit = new Transaction;
            $credit->forceFill([
                'type' => 'owner_payout', 'amount' => $cost, 'direction' => 'credit', 'status' => 'completed',
                'description' => 'Proceeds from an investor share purchase.',
            ]);
            $credit->reference()->associate($investment);
            $ownerWallet->transactions()->save($credit);

            if ($purchased + $shares === $listing->offered_shares) {
                $listing->status = 'funded';
                $listing->save();
            }

            $details = ['property_id' => $listing->id, 'investment_id' => $investment->id, 'shares_count' => $shares];
            $buyer->notify(new AccountNotification('shares_purchased', $details));
            $listing->owner->notify(new AccountNotification('property_shares_purchased', $details));

            return [$investment, true];
        }, 3);

        return response()->json($investment, $created ? 201 : 200);
    }

    public function portfolio(Request $request): JsonResponse
    {
        return response()->json($request->user()->investments()
            ->with('property:id,title,city,investment_type,status,share_price,total_shares,offered_shares')
            ->latest('id')->paginate(20));
    }

    public function portfolioProperty(Request $request, Property $property): JsonResponse
    {
        $investor = $request->user();
        $purchases = $investor->investments()->where('property_id', $property->id)->where('status', '!=', 'cancelled');
        $secondary = ShareTrade::where('buyer_id', $investor->id)->where('property_id', $property->id);
        abort_unless((clone $purchases)->exists() || (clone $secondary)->exists(), 404);

        return response()->json([
            'property' => $property->only('id', 'title', 'city', 'investment_type', 'status'),
            'shares_count' => (int) (clone $purchases)->sum('shares_count') + (int) (clone $secondary)->sum('shares_count'),
            'total_invested' => bcadd((string) (clone $purchases)->sum('total_amount'), (string) $secondary->sum('proceeds'), 3),
            'actual_earnings' => bcadd((string) $investor->profitDistributions()->where('property_id', $property->id)->sum('amount'), '0', 3),
            'purchases' => $purchases->latest('id')->paginate(20),
        ]);
    }

    public function ownerInvestors(Request $request, Property $property): JsonResponse
    {
        abort_unless($request->user()->id === $property->owner_id, 404);

        return response()->json($property->investments()->where('status', '!=', 'cancelled')
            ->with('user:id,name')->latest('id')->paginate(20));
    }

    public function adminIndex(): JsonResponse
    {
        return response()->json(Investment::query()->with(['user:id,name', 'property:id,title'])
            ->latest('id')->paginate(20));
    }
}
