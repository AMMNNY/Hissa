<?php

namespace Tests\Feature;

use App\Models\Investment;
use App\Models\Property;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class FinancialOperationsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('hissa_auth_test', DB::connection()->getDatabaseName());
    }

    public function test_deposits_and_withdrawal_submissions_are_idempotent_and_reserve_available_funds(): void
    {
        $investor = $this->account('investor');
        $admin = $this->account('admin');
        $depositKey = (string) Str::uuid();
        $withdrawalKey = (string) Str::uuid();

        $this->postJson('/api/wallet/deposits', ['amount' => '20.125'], $this->headers($investor))->assertUnprocessable();
        $deposit = $this->postJson('/api/wallet/deposits', ['amount' => '20.125'], $this->headers($investor, $depositKey))
            ->assertCreated()->assertJsonPath('amount', '20.125')->json('id');
        $this->postJson('/api/wallet/deposits', ['amount' => '20.125'], $this->headers($investor, $depositKey))
            ->assertOk()->assertJsonPath('id', $deposit);
        $this->postJson('/api/wallet/deposits', ['amount' => '20.126'], $this->headers($investor, $depositKey))->assertConflict();

        $withdrawal = $this->postJson('/api/wallet/withdrawals', ['amount' => '15.125'], $this->headers($investor, $withdrawalKey))
            ->assertCreated()->assertJsonPath('status', 'pending')->json('id');
        $this->postJson('/api/wallet/withdrawals', ['amount' => '15.125'], $this->headers($investor, $withdrawalKey))
            ->assertOk()->assertJsonPath('id', $withdrawal);
        $this->postJson('/api/wallet/withdrawals', ['amount' => '5.000'], $this->headers($investor, $withdrawalKey))->assertConflict();
        $this->postJson('/api/wallet/withdrawals', ['amount' => '5.001'], $this->headers($investor, (string) Str::uuid()))->assertConflict();
        $this->getJson('/api/wallet', $this->headers($investor))->assertOk()
            ->assertJsonPath('balance', '20.125')->assertJsonPath('available_balance', '5.000')
            ->assertJsonPath('reserved_balance', '15.125')->assertJsonPath('pending_withdrawal_amount', '15.125');

        $this->patchJson('/api/admin/withdrawals/'.$withdrawal.'/review', ['decision' => 'rejected', 'admin_notes' => 'Demo rejection.'], $this->headers($admin))
            ->assertOk();
        $this->getJson('/api/wallet', $this->headers($investor))->assertOk()
            ->assertJsonPath('balance', '20.125')->assertJsonPath('available_balance', '20.125')
            ->assertJsonPath('reserved_balance', '0.000')->assertJsonPath('pending_withdrawal_amount', '0.000');
        $this->assertSame(1, $investor->wallet->transactions()->count());
        $this->assertSame(1, $investor->wallet->withdrawalRequests()->count());
    }

    public function test_purchases_use_server_price_transfer_to_owner_and_prevent_overselling_and_replays(): void
    {
        $owner = $this->account('owner');
        $buyer = $this->account('investor', '7.500');
        $otherBuyer = $this->account('investor', '20.000');
        $property = $this->listing($owner);
        $second = $this->listing($owner);
        $url = '/api/marketplace/'.$property->id.'/purchases';
        $key = (string) Str::uuid();

        $this->postJson('/api/wallet/withdrawals', ['amount' => '5.000'], $this->headers($buyer, (string) Str::uuid()))->assertCreated();
        $this->postJson($url, ['shares_count' => 2], $this->headers($buyer, $key))->assertConflict();

        $investment = $this->postJson($url, ['shares_count' => 1, 'total_amount' => '0.001'], $this->headers($buyer, $key))
            ->assertCreated()->assertJsonPath('share_price', '2.500')->assertJsonPath('total_amount', '2.500')->json('id');
        $this->postJson($url, ['shares_count' => 1], $this->headers($buyer, $key))->assertOk()->assertJsonPath('id', $investment);
        $this->postJson($url, ['shares_count' => 2], $this->headers($buyer, $key))->assertConflict();
        $this->postJson('/api/marketplace/'.$second->id.'/purchases', ['shares_count' => 1], $this->headers($buyer, $key))->assertConflict();
        $this->postJson($url, ['shares_count' => 2], $this->headers($otherBuyer, (string) Str::uuid()))->assertConflict();

        $this->assertSame('5.000', $buyer->wallet()->firstOrFail()->balance);
        $this->assertSame('2.500', $owner->wallet()->firstOrFail()->balance);
        $this->assertDatabaseHas('transactions', ['wallet_id' => $buyer->wallet->id, 'type' => 'investment', 'amount' => '2.500', 'reference_id' => $investment]);
        $this->assertDatabaseHas('transactions', ['wallet_id' => $owner->wallet->id, 'type' => 'owner_payout', 'amount' => '2.500', 'reference_id' => $investment]);
        $this->getJson('/api/marketplace/'.$property->id, $this->headers($otherBuyer))->assertOk()->assertJsonPath('available_shares', 1);

        $this->postJson($url, ['shares_count' => 1], $this->headers($otherBuyer, (string) Str::uuid()))->assertCreated();
        $this->assertSame('funded', $property->fresh()->status);
        $this->postJson($url, ['shares_count' => 1], $this->headers($buyer, $key))->assertOk()->assertJsonPath('id', $investment);
        $this->postJson($url, ['shares_count' => 1], $this->headers($otherBuyer, (string) Str::uuid()))->assertConflict();
        $this->assertSame(2, $property->investments()->count());
        $this->assertSame(4, Transaction::count());
        $this->getJson('/api/notifications', $this->headers($buyer))->assertOk()->assertJsonFragment(['event' => 'shares_purchased']);
    }

    public function test_purchase_rolls_back_if_the_owner_credit_fails(): void
    {
        $owner = $this->account('owner');
        $buyer = $this->account('investor', '10.000');
        $property = $this->listing($owner);

        Transaction::creating(function (Transaction $transaction): void {
            if ($transaction->type === 'owner_payout') {
                throw new RuntimeException('Simulated credit failure.');
            }
        });
        $this->withoutExceptionHandling();

        try {
            $this->postJson('/api/marketplace/'.$property->id.'/purchases', ['shares_count' => 1], $this->headers($buyer, (string) Str::uuid()));
            $this->fail('Expected the credit error to propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated credit failure.', $exception->getMessage());
        }

        $this->assertSame('10.000', $buyer->wallet()->firstOrFail()->balance);
        $this->assertSame('0.000', $owner->wallet()->firstOrFail()->balance);
        $this->assertDatabaseCount('investments', 0);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_rental_payout_excludes_mid_period_purchases_and_rounds_to_exact_proceeds(): void
    {
        $owner = $this->account('owner');
        $earlyBuyer = $this->account('investor');
        $lateBuyer = $this->account('investor');
        $admin = $this->account('admin');
        $property = $this->listing($owner);
        $this->recordPurchase($earlyBuyer, $property, '2025-03-31 23:59:59');
        $this->recordPurchase($lateBuyer, $property, '2025-04-01 00:00:00');

        $url = '/api/owner/properties/'.$property->id.'/revenues';
        $revenue = ['period_start' => '2025-04-01', 'period_end' => '2025-04-30', 'amount' => '0.101', 'expenses' => '0.001'];
        $id = $this->postJson($url, $revenue, $this->headers($owner))->assertCreated()->json('id');
        $this->postJson($url, [...$revenue, 'period_start' => '2025-04-30', 'period_end' => '2025-05-31'], $this->headers($owner))
            ->assertConflict();

        $payout = '/api/admin/revenues/'.$id.'/distribute';
        $this->postJson($payout, [], $this->headers($owner))->assertForbidden();
        $this->postJson($payout, [], $this->headers($admin))->assertConflict();
        $this->patchJson('/api/admin/revenues/'.$id.'/review', ['decision' => 'approved'], $this->headers($admin))->assertOk();
        $this->postJson($payout, [], $this->headers($admin))->assertOk()
            ->assertJsonPath('total_distributed', '0.100')->assertJsonPath('recipients_count', 2);
        $this->postJson($payout, [], $this->headers($admin))->assertOk()->assertJsonPath('total_distributed', '0.100');

        $this->assertSame('0.067', $owner->wallet()->firstOrFail()->balance);
        $this->assertSame('0.033', $earlyBuyer->wallet()->firstOrFail()->balance);
        $this->assertSame('0.000', $lateBuyer->wallet()->firstOrFail()->balance);
        $this->assertSame('open', $property->fresh()->status);
        $this->assertDatabaseCount('profit_distributions', 2);
        $this->assertDatabaseCount('transactions', 2);
        $this->getJson('/api/notifications', $this->headers($owner))->assertOk()->assertJsonFragment(['event' => 'profit_distributed']);
    }

    public function test_sale_blocks_new_purchases_distributes_and_closes_investments(): void
    {
        Storage::fake('local');
        $owner = $this->account('owner');
        $first = $this->account('investor', '20.000');
        $second = $this->account('investor', '9.000');
        $admin = $this->account('admin');
        $property = $this->listing($owner, 'resale', 3);
        $this->recordPurchase($first, $property, '2025-06-14 12:00:00');
        $this->recordPurchase($second, $property, '2025-06-15 23:50:00');

        $url = '/api/owner/properties/'.$property->id.'/sale';
        $payload = fn (string $date) => [
            'sold_at' => $date, 'selling_price' => '1.005', 'expenses' => '1.000',
            'proof' => UploadedFile::fake()->createWithContent('proof.pdf', '%PDF-1.7'),
        ];
        $this->post($url, $payload('2025-06-14'), $this->headers($owner))->assertConflict();
        $id = $this->post($url, $payload('2025-06-15'), $this->headers($owner))->assertCreated()->json('id');

        $this->postJson('/api/marketplace/'.$property->id.'/purchases', ['shares_count' => 1], $this->headers($first, (string) Str::uuid()))
            ->assertConflict();
        $this->patchJson('/api/admin/sales/'.$id.'/review', ['decision' => 'approved'], $this->headers($admin))->assertOk();
        $this->postJson('/api/admin/sales/'.$id.'/distribute', [], $this->headers($admin))->assertOk()
            ->assertJsonPath('total_distributed', '0.005')->assertJsonPath('recipients_count', 3);
        $this->postJson('/api/admin/sales/'.$id.'/distribute', [], $this->headers($admin))->assertOk();
        $this->assertSame('0.002', $owner->wallet()->firstOrFail()->balance);
        $this->assertSame('20.002', $first->wallet()->firstOrFail()->balance);
        $this->assertSame('9.001', $second->wallet()->firstOrFail()->balance);
        $this->assertSame('closed', $property->fresh()->status);
        $this->assertSame(2, $property->investments()->where('status', 'completed')->count());
        $this->assertDatabaseCount('profit_distributions', 3);
        $this->getJson('/api/portfolio/'.$property->id, $this->headers($first))->assertOk()
            ->assertJsonPath('actual_earnings', '0.002')->assertJsonPath('property.status', 'closed');
    }

    public function test_negative_net_amount_never_debits_recipient_wallets(): void
    {
        $owner = $this->account('owner', '5.000');
        $admin = $this->account('admin');
        $property = $this->listing($owner);
        $record = $property->revenues()->create([
            'period_start' => '2025-04-01', 'period_end' => '2025-04-30', 'amount' => '1.000', 'expenses' => '2.000',
        ]);
        $record->forceFill(['status' => 'approved'])->save();

        $this->postJson('/api/admin/revenues/'.$record->id.'/distribute', [], $this->headers($admin))->assertConflict();
        $this->assertSame('5.000', $owner->wallet()->firstOrFail()->balance);
        $this->assertSame('approved', $record->fresh()->status);
        $this->assertDatabaseCount('profit_distributions', 0);
        $this->assertDatabaseCount('transactions', 0);
    }

    private function account(string $role, string $balance = '0.000'): User
    {
        $user = new User(['name' => ucfirst($role), 'email' => Str::uuid().'@example.test', 'password' => 'Test-password-42']);
        $user->forceFill(['role' => $role, 'status' => 'active'])->save();
        if ($role !== 'admin') {
            $wallet = new Wallet;
            $wallet->balance = $balance;
            $user->wallet()->save($wallet);
        }

        return $user;
    }

    private function listing(User $owner, string $type = 'rental', int $offeredShares = 2): Property
    {
        $listing = $owner->properties()->create([
            'title' => 'Test listing', 'description' => 'Test apartment', 'property_type' => 'apartment',
            'investment_type' => $type, 'city' => 'Amman', 'address' => 'Test Street', 'area' => '100.00',
            'total_value' => '7.500', 'total_shares' => 3, 'offered_shares' => $offeredShares, 'share_price' => '2.500',
        ]);
        $listing->forceFill(['verification_status' => 'approved', 'status' => 'open'])->save();

        return $listing;
    }

    private function recordPurchase(User $investor, Property $property, string $at): void
    {
        $investment = new Investment;
        $investment->forceFill([
            'user_id' => $investor->id, 'shares_count' => 1, 'share_price' => '2.500',
            'total_amount' => '2.500', 'status' => 'active', 'created_at' => $at,
        ]);
        $property->investments()->save($investment);
    }

    private function headers(User $user, ?string $requestKey = null): array
    {
        $this->app['auth']->forgetGuards();
        $headers = ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
        if ($requestKey !== null) {
            $headers['Idempotency-Key'] = $requestKey;
        }

        return $headers;
    }
}
