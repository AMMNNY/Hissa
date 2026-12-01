<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\ShareLot;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecondaryMarketplaceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('hissa_auth_test', DB::connection()->getDatabaseName());
    }

    public function test_reservations_partial_fills_cost_basis_and_withdrawal_of_proceeds(): void
    {
        $owner = $this->account('owner');
        $seller = $this->account('investor', '100.000');
        $buyer = $this->account('investor', '100.000');
        $admin = $this->account('admin');
        $property = $this->property($owner);
        $lot = $this->acquire($seller, $property, 8);
        $initial = $this->getJson('/api/owner/properties/'.$property->id, $this->headers($owner))->assertOk()->json();

        $key = (string) Str::uuid();
        $list = ['share_lot_id' => $lot->id, 'shares_count' => 5, 'asking_price' => '8.125'];
        $path = '/api/share-listings';
        $listing = $this->postJson($path, $list, $this->headers($seller, $key))->assertCreated()->json('id');
        $this->postJson($path, $list, $this->headers($seller, $key))->assertOk()->assertJsonPath('id', $listing);
        $this->postJson($path, [...$list, 'asking_price' => '8.126'], $this->headers($seller, $key))->assertConflict();
        $this->postJson($path, $list, $this->headers($buyer))->assertNotFound();
        $this->postJson($path, [...$list, 'shares_count' => 4], $this->headers($seller))->assertConflict();
        $this->getJson($path, $this->headers($buyer))->assertOk()->assertJsonPath('data.0.id', $listing)
            ->assertJsonMissingPath('data.0.seller_id')->assertJsonMissingPath('data.0.share_lot_id');
        $this->getJson($path, $this->headers($seller))->assertOk()->assertJsonPath('total', 0);
        $this->getJson($path, $this->headers($owner))->assertForbidden();
        $this->deleteJson($path.'/'.$listing, [], $this->headers($buyer))->assertNotFound();
        $this->getJson('/api/portfolio/holdings', $this->headers($seller))->assertOk()
            ->assertJsonPath('data.0.owned_shares', 8)->assertJsonPath('data.0.reserved_shares', 5)->assertJsonPath('data.0.available_shares', 3);
        $this->assertSame('60.000', $seller->wallet()->firstOrFail()->balance);

        $reserved = $this->postJson('/api/wallet/withdrawals', ['amount' => '85.000'], $this->headers($buyer))->assertCreated()->json('id');
        $purchase = $path.'/'.$listing.'/purchase';
        $this->postJson($purchase, ['shares_count' => 3], $this->headers($seller))->assertConflict();
        $this->postJson($purchase, ['shares_count' => 3], $this->headers($buyer))->assertConflict();
        $this->patchJson('/api/admin/withdrawals/'.$reserved.'/review', ['decision' => 'rejected', 'admin_notes' => 'Released for test.'], $this->headers($admin))->assertOk();

        $purchaseKey = (string) Str::uuid();
        $trade = $this->postJson($purchase, ['shares_count' => 3], $this->headers($buyer, $purchaseKey))
            ->assertCreated()->assertJsonPath('proceeds', '24.375')->json('id');
        $this->postJson($purchase, ['shares_count' => 3], $this->headers($buyer, $purchaseKey))->assertOk()->assertJsonPath('id', $trade);
        $this->postJson($purchase, ['shares_count' => 1], $this->headers($buyer, $purchaseKey))->assertConflict();
        $this->postJson($purchase, ['shares_count' => 3], $this->headers($buyer))->assertConflict();
        $this->assertSame('84.375', $seller->wallet()->firstOrFail()->balance);
        $this->assertSame('75.625', $buyer->wallet()->firstOrFail()->balance);
        $this->assertSame(2, Transaction::whereIn('type', ['share_purchase', 'share_sale'])->count());

        $this->deleteJson($path.'/'.$listing, [], $this->headers($seller))->assertOk()->assertJsonPath('status', 'cancelled');
        $this->getJson('/api/portfolio/holdings', $this->headers($seller))->assertOk()
            ->assertJsonPath('data.0.owned_shares', 5)->assertJsonPath('data.0.reserved_shares', 0);
        $this->getJson('/api/portfolio/holdings', $this->headers($buyer))->assertOk()
            ->assertJsonPath('data.0.owned_shares', 3)->assertJsonPath('data.0.cost_per_share', '8.125');
        $this->getJson('/api/portfolio/'.$property->id, $this->headers($buyer))->assertOk()->assertJsonPath('shares_count', 3);

        $this->getJson('/api/owner/properties/'.$property->id, $this->headers($owner))->assertOk()
            ->assertJsonPath('purchased_shares', $initial['purchased_shares'])->assertJsonPath('funding_percent', $initial['funding_percent'])
            ->assertJsonPath('status', 'funded');
        $this->assertSame(1, $property->investments()->count());

        $this->getJson('/api/portfolio/performance', $this->headers($seller))->assertOk()
            ->assertJsonPath('totals.total_invested', '40.000')->assertJsonPath('totals.active_cost_basis', '25.000')
            ->assertJsonPath('totals.share_sale_proceeds', '24.375')->assertJsonPath('totals.capital_recovered', '15.000')
            ->assertJsonPath('totals.realized_profit', '9.375')->assertJsonPath('totals.realized_return_percent', '23.43');
        $this->getJson('/api/portfolio/performance', $this->headers($buyer))->assertOk()
            ->assertJsonPath('totals.total_invested', '24.375')->assertJsonPath('totals.active_cost_basis', '24.375')
            ->assertJsonPath('totals.realized_profit', '0.000');

        $withdrawal = $this->postJson('/api/wallet/withdrawals', ['amount' => '24.375'], $this->headers($seller))->assertCreated()->json('id');
        $this->getJson('/api/wallet', $this->headers($seller))->assertOk()->assertJsonPath('available_balance', '60.000');
        $this->patchJson('/api/admin/withdrawals/'.$withdrawal.'/review', ['decision' => 'approved'], $this->headers($admin))->assertOk();
        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/admin/withdrawals/'.$withdrawal.'/process', [], $this->headers($admin))->assertOk();
        }
        $this->assertSame('60.000', $seller->wallet()->firstOrFail()->balance);
        $this->assertSame(1, $seller->wallet()->firstOrFail()->transactions()->where('type', 'withdrawal')->count());
        $this->getJson('/api/portfolio/performance', $this->headers($seller))->assertOk()->assertJsonPath('totals.realized_profit', '9.375');
    }

    public function test_rent_uses_period_start_ownership_even_if_payout_is_after_transfer(): void
    {
        $owner = $this->account('owner');
        $seller = $this->account('investor', '100.000');
        $buyer = $this->account('investor', '100.000');
        $admin = $this->account('admin');
        $property = $this->property($owner);
        $this->travelTo(Carbon::parse('2025-09-29 12:00'));
        $lot = $this->acquire($seller, $property, 4);
        $this->travelTo(Carbon::parse('2025-10-15 10:00'));
        $listing = $this->list($seller, $lot, 4);
        $this->postJson('/api/share-listings/'.$listing.'/purchase', ['shares_count' => 2], $this->headers($buyer))->assertCreated();
        $this->travelTo(Carbon::parse('2025-12-01 10:00'));

        foreach (['10' => '31', '11' => '30'] as $month => $lastDay) {
            $revenue = $property->revenues()->create([
                'period_start' => '2025-'.$month.'-01', 'period_end' => '2025-'.$month.'-'.$lastDay,
                'amount' => '10.000', 'expenses' => '0.000',
            ]);
            $revenue->forceFill(['status' => 'approved'])->save();
            $route = '/api/admin/revenues/'.$revenue->id.'/distribute';
            $this->postJson($route, [], $this->headers($admin))->assertOk()->assertJsonPath('total_distributed', '10.000');
            $this->postJson($route, [], $this->headers($admin))->assertOk()->assertJsonPath('total_distributed', '10.000');
        }

        $this->assertSame('6.000', (string) $seller->profitDistributions()->sum('amount'));
        $this->assertSame('2.000', (string) $buyer->profitDistributions()->sum('amount'));
        $this->assertSame('12.000', (string) $owner->profitDistributions()->sum('amount'));
        $this->getJson('/api/portfolio/performance?year=2025&month=10&property_id='.$property->id, $this->headers($seller))
            ->assertOk()->assertJsonPath('totals.share_sale_proceeds', '16.000')->assertJsonPath('totals.rental_income', '0.000')
            ->assertJsonPath('totals.realized_profit', '6.000')->assertJsonPath('monthly.0.month', '2025-10');
        $this->getJson('/api/portfolio/performance?year=2025&month=12&property_id='.$property->id, $this->headers($seller))
            ->assertOk()->assertJsonPath('totals.rental_income', '6.000')->assertJsonPath('totals.realized_profit', '6.000')
            ->assertJsonPath('monthly.0.cumulative_profit', '12.000');
    }

    public function test_sale_freezes_trades_validates_ownership_cutoff_and_realizes_zero_payout_losses(): void
    {
        Storage::fake('local');
        $owner = $this->account('owner');
        $seller = $this->account('investor', '100.000');
        $buyer = $this->account('investor', '100.000');
        $admin = $this->account('admin');
        $property = $this->property($owner, 'resale');
        $this->travelTo(Carbon::parse('2025-01-01 10:00'));
        $lot = $this->acquire($seller, $property, 4);
        $this->travelTo(Carbon::parse('2025-01-02 23:50'));
        $listing = $this->list($seller, $lot, 4);
        $buy = '/api/share-listings/'.$listing.'/purchase';
        $this->postJson($buy, ['shares_count' => 2], $this->headers($buyer))->assertCreated();
        $this->travelTo(Carbon::parse('2025-01-03 12:00'));
        $sale = '/api/owner/properties/'.$property->id.'/sale';
        $report = fn ($date) => [
            'sold_at' => $date, 'selling_price' => '10.000', 'expenses' => '10.000',
            'proof' => UploadedFile::fake()->createWithContent('proof.pdf', '%PDF-1.7'),
        ];
        $this->post($sale, $report('2025-01-01'), $this->headers($owner))->assertConflict();
        $saleId = $this->post($sale, $report('2025-01-02'), $this->headers($owner))->assertCreated()->json('id');
        $this->postJson($buy, ['shares_count' => 1], $this->headers($buyer))->assertConflict();
        $this->patchJson('/api/admin/sales/'.$saleId.'/review', ['decision' => 'approved'], $this->headers($admin))->assertOk();
        $this->postJson($buy, ['shares_count' => 1], $this->headers($buyer))->assertConflict();
        $this->postJson('/api/admin/sales/'.$saleId.'/distribute', [], $this->headers($admin))
            ->assertOk()->assertJsonPath('total_distributed', '0.000')->assertJsonPath('recipients_count', 0);
        $this->getJson('/api/share-listings/'.$listing, $this->headers($seller))->assertOk()->assertJsonPath('status', 'cancelled');
        $this->getJson('/api/portfolio/performance?year=2025&month=1', $this->headers($buyer))->assertOk()
            ->assertJsonPath('totals.active_cost_basis', '0.000')->assertJsonPath('totals.realized_profit', '-16.000')
            ->assertJsonPath('totals.realized_return_percent', '-100.00');
        $this->getJson('/api/portfolio/performance?year=2025&month=1', $this->headers($seller))->assertOk()
            ->assertJsonPath('totals.active_cost_basis', '0.000')->assertJsonPath('totals.capital_recovered', '10.000')
            ->assertJsonPath('totals.realized_profit', '-4.000');
    }

    public function test_multiple_resales_and_a_positive_final_sale_reconcile_all_costs(): void
    {
        $owner = $this->account('owner');
        $seller = $this->account('investor', '100.000');
        $buyer = $this->account('investor', '100.000');
        $lastBuyer = $this->account('investor', '100.000');
        $admin = $this->account('admin');
        $property = $this->property($owner, 'resale');
        $this->travelTo(Carbon::parse('2025-06-01 13:00'));
        $originalLot = $this->acquire($seller, $property, 4);
        $listing = $this->list($seller, $originalLot, 2);
        $buyerLot = $this->postJson('/api/share-listings/'.$listing.'/purchase', ['shares_count' => 2], $this->headers($buyer))
            ->assertCreated()->json('buyer_lot_id');
        $this->travelTo(Carbon::parse('2025-06-02 13:00'));
        $secondListing = $this->postJson('/api/share-listings', [
            'share_lot_id' => $buyerLot, 'shares_count' => 1, 'asking_price' => '7.000',
        ], $this->headers($buyer))->assertCreated()->json('id');
        $this->postJson('/api/share-listings/'.$secondListing.'/purchase', ['shares_count' => 1], $this->headers($lastBuyer))->assertCreated();
        $sale = $property->sale()->create(['selling_price' => '22.000', 'expenses' => '2.000', 'sold_at' => '2025-06-02', 'proof_path' => 'fixture.pdf']);
        $sale->forceFill(['status' => 'approved'])->save();
        $this->postJson('/api/admin/sales/'.$sale->id.'/distribute', [], $this->headers($admin))->assertOk()
            ->assertJsonPath('total_distributed', '20.000')->assertJsonPath('recipients_count', 4);
        $this->assertSame('4.000', $seller->profitDistributions()->firstOrFail()->amount);
        $this->assertSame('2.000', $buyer->profitDistributions()->firstOrFail()->amount);
        $this->assertSame('2.000', $lastBuyer->profitDistributions()->firstOrFail()->amount);
        $this->getJson('/api/portfolio/performance?year=2025', $this->headers($buyer))->assertOk()
            ->assertJsonPath('totals.total_invested', '16.000')->assertJsonPath('totals.active_cost_basis', '0.000')
            ->assertJsonPath('totals.share_sale_proceeds', '7.000')->assertJsonPath('totals.property_sale_proceeds', '2.000')
            ->assertJsonPath('totals.capital_recovered', '9.000')->assertJsonPath('totals.realized_profit', '-7.000');
        $this->getJson('/api/portfolio/performance?year=2025', $this->headers($lastBuyer))->assertOk()
            ->assertJsonPath('totals.total_invested', '7.000')->assertJsonPath('totals.realized_profit', '-5.000');
    }

    public function test_failed_credit_leaves_the_listing_and_ownership_unchanged(): void
    {
        $owner = $this->account('owner');
        $seller = $this->account('investor', '100.000');
        $buyer = $this->account('investor', '100.000');
        $property = $this->property($owner);
        $lot = $this->acquire($seller, $property, 2);
        $listing = $this->list($seller, $lot, 2);
        $seller->wallet()->update(['balance' => Wallet::MAX_BALANCE]);
        $this->postJson('/api/share-listings/'.$listing.'/purchase', ['shares_count' => 2], $this->headers($buyer))->assertConflict();
        $this->assertSame('100.000', $buyer->wallet()->firstOrFail()->balance);
        $this->assertDatabaseCount('share_trades', 0);
        $this->assertDatabaseCount('share_lots', 1);
        $this->assertDatabaseHas('share_listings', ['id' => $listing, 'remaining_shares' => 2, 'status' => 'open']);

        $seller->wallet()->update(['balance' => '90.000']);
        Transaction::creating(function (Transaction $transaction): void {
            if ($transaction->type === 'share_sale') {
                throw new \RuntimeException('Simulated seller ledger failure.');
            }
        });
        $this->postJson('/api/share-listings/'.$listing.'/purchase', ['shares_count' => 2], $this->headers($buyer))->assertServerError();
        $this->assertSame('90.000', $seller->wallet()->firstOrFail()->balance);
        $this->assertSame('100.000', $buyer->wallet()->firstOrFail()->balance);
        $this->assertDatabaseCount('share_trades', 0);
        $this->assertDatabaseCount('share_lots', 1);
        $this->assertDatabaseMissing('transactions', ['type' => 'share_purchase']);
        $this->assertDatabaseHas('share_listings', ['id' => $listing, 'remaining_shares' => 2, 'status' => 'open']);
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

    private function property(User $owner, string $type = 'rental'): Property
    {
        $property = $owner->properties()->create([
            'title' => 'Test property', 'description' => 'Test.', 'property_type' => 'villa', 'investment_type' => $type,
            'city' => 'Amman', 'address' => 'Test street', 'area' => '99.00', 'total_value' => '50.000',
            'total_shares' => 10, 'offered_shares' => 8, 'share_price' => '5.000',
        ]);
        $property->forceFill(['status' => 'open', 'verification_status' => 'approved'])->save();

        return $property;
    }

    private function acquire(User $buyer, Property $property, int $shares): ShareLot
    {
        $id = $this->postJson('/api/marketplace/'.$property->id.'/purchases', ['shares_count' => $shares], $this->headers($buyer))
            ->assertCreated()->json('id');

        return ShareLot::where('investment_id', $id)->firstOrFail();
    }

    private function list(User $seller, ShareLot $lot, int $shares): int
    {
        return $this->postJson('/api/share-listings', [
            'share_lot_id' => $lot->id, 'shares_count' => $shares, 'asking_price' => '8.000',
        ], $this->headers($seller))->assertCreated()->json('id');
    }

    private function headers(User $user, ?string $key = null): array
    {
        $this->app['auth']->forgetGuards();

        return ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken,
            'Idempotency-Key' => $key ?? (string) Str::uuid()];
    }
}
