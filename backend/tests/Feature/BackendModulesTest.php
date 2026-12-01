<?php

namespace Tests\Feature;

use App\Models\Investment;
use App\Models\ProfitDistribution;
use App\Models\Property;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class BackendModulesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('hissa_auth_test', DB::connection()->getDatabaseName());
    }

    public function test_owner_files_admin_review_and_marketplace_visibility(): void
    {
        Storage::fake('local');
        $owner = $this->account('owner');
        $otherOwner = $this->account('owner');
        $admin = $this->account('admin');
        $investor = $this->account('investor');

        $listing = $this->postJson('/api/owner/properties', $this->listingData(), $this->headers($owner))
            ->assertCreated()->assertJsonPath('available_shares', 80)->json('id');

        $this->getJson('/api/owner/properties', $this->headers($owner))->assertOk()->assertJsonPath('data.0.available_shares', 80);
        $this->getJson('/api/owner/properties/'.$listing, $this->headers($otherOwner))->assertNotFound();
        $this->getJson('/api/marketplace/'.$listing, $this->headers($investor))->assertNotFound();
        $this->patchJson('/api/admin/property-verifications/'.$listing, ['decision' => 'approved'], $this->headers($admin))
            ->assertConflict();

        $image = $this->post('/api/owner/properties/'.$listing.'/images', [
            'image' => UploadedFile::fake()->createWithContent('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jv2YAAAAASUVORK5CYII=')),
        ], $this->headers($owner))->assertCreated()->assertJsonPath('is_primary', true)->json('id');

        $this->patchJson('/api/owner/properties/'.$listing.'/images/'.$image.'/primary', [], $this->headers($owner))
            ->assertOk()->assertJsonPath('is_primary', true);
        $this->assertDatabaseHas('property_images', ['id' => $image, 'is_primary' => true]);

        $document = $this->post('/api/owner/properties/'.$listing.'/documents', [
            'document_type' => 'deed', 'document' => UploadedFile::fake()->createWithContent('deed.pdf', '%PDF-1.7'),
        ], $this->headers($owner))->assertCreated()->assertJsonMissingPath('file_path')->json('id');

        $path = '/api/properties/'.$listing.'/documents/'.$document;
        $this->getJson($path, $this->headers($investor))->assertNotFound();
        $this->getJson($path, $this->headers($otherOwner))->assertNotFound();
        $this->getJson($path, $this->headers($admin))->assertOk();

        $this->getJson('/api/admin/property-verifications', $this->headers($admin))->assertOk()
            ->assertJsonPath('data.0.documents.0.id', $document)->assertJsonMissingPath('data.0.documents.0.file_path');

        $this->patchJson('/api/admin/property-verifications/'.$listing, ['decision' => 'approved'], $this->headers($owner))
            ->assertForbidden();
        $this->patchJson('/api/admin/property-verifications/'.$listing, ['decision' => 'approved'], $this->headers($admin))
            ->assertOk()->assertJsonPath('status', 'open')->assertJsonPath('reviewed_by', $admin->id);
        $this->patchJson('/api/admin/property-verifications/'.$listing, ['decision' => 'approved'], $this->headers($admin))
            ->assertConflict();

        $this->getJson('/api/marketplace?search=Garden&investment_type=rental&max_value=50000&per_page=1&sort=yield_desc', $this->headers($investor))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.estimated_returns.expected_monthly_rent', '350.000')
            ->assertJsonMissingPath('data.0.admin_notes');
        $this->getJson('/api/properties/'.$listing.'/images/'.$image, $this->headers($investor))->assertOk();

        $this->patchJson('/api/owner/properties/'.$listing, ['offered_shares' => 101], $this->headers($owner))->assertUnprocessable();
        $this->patchJson('/api/owner/properties/'.$listing, ['title' => 'Garden View revised'], $this->headers($owner))
            ->assertOk()->assertJsonPath('verification_status', 'pending');
        $this->getJson('/api/marketplace/'.$listing, $this->headers($investor))->assertNotFound();
    }

    public function test_property_with_investment_history_is_locked_and_shares_are_calculated(): void
    {
        $owner = $this->account('owner');
        $investor = $this->account('investor');

        $property = $owner->properties()->create($this->listingData());
        $property->forceFill(['status' => 'open', 'verification_status' => 'approved'])->save();
        $investment = new Investment;
        $investment->forceFill([
            'property_id' => $property->id, 'user_id' => $investor->id,
            'shares_count' => 20, 'share_price' => '500.000', 'total_amount' => '10000.000',
        ])->save();

        $this->getJson('/api/marketplace/'.$property->id, $this->headers($investor))
            ->assertOk()->assertJsonPath('available_shares', 60)->assertJsonPath('funding_percent', '25.00');

        $this->patchJson('/api/owner/properties/'.$property->id, ['share_price' => '999.000'], $this->headers($owner))
            ->assertConflict();
        $this->assertSame('500.000', $property->fresh()->share_price);
    }

    public function test_admin_withdrawal_processing_is_authorized_and_debits_once(): void
    {
        $investor = $this->account('investor');
        $other = $this->account('investor');
        $admin = $this->account('admin');
        $wallet = new Wallet;
        $wallet->balance = '50.000';
        $investor->wallet()->save($wallet);
        $withdrawal = $wallet->withdrawalRequests()->create(['amount' => '15.125'])->refresh();

        $this->getJson('/api/wallet', $this->headers($investor))->assertOk()
            ->assertJsonPath('balance', '50.000')->assertJsonPath('available_balance', '34.875')
            ->assertJsonPath('reserved_balance', '15.125')->assertJsonPath('pending_withdrawal_amount', '15.125');
        $this->getJson('/api/wallet', $this->headers($other))->assertNotFound();
        $this->getJson('/api/wallet/withdrawals', $this->headers($investor))->assertOk()
            ->assertJsonPath('data.0.id', $withdrawal->id);
        $this->getJson('/api/admin/withdrawals', $this->headers($admin))->assertOk()
            ->assertJsonPath('data.0.id', $withdrawal->id);
        $this->getJson('/api/admin/withdrawals', $this->headers($investor))->assertForbidden();

        $process = '/api/admin/withdrawals/'.$withdrawal->id.'/process';
        $review = '/api/admin/withdrawals/'.$withdrawal->id.'/review';
        $this->postJson($process, [], $this->headers($admin))->assertConflict();
        $this->patchJson($review, ['decision' => 'approved'], $this->headers($admin))
            ->assertOk()->assertJsonPath('status', 'approved');
        $this->getJson('/api/wallet', $this->headers($investor))->assertOk()
            ->assertJsonPath('balance', '50.000')->assertJsonPath('available_balance', '34.875')
            ->assertJsonPath('reserved_balance', '15.125')->assertJsonPath('pending_withdrawal_amount', '0.000');
        $this->postJson($process, [], $this->headers($investor))->assertForbidden();
        $this->postJson($process, [], $this->headers($admin))->assertOk()->assertJsonPath('status', 'completed');
        $this->postJson($process, [], $this->headers($admin))->assertOk()->assertJsonPath('status', 'completed');
        $this->assertSame('34.875', $wallet->fresh()->balance);
        $this->assertSame(1, $wallet->transactions()->count());
        $this->getJson('/api/wallet', $this->headers($investor))->assertOk()
            ->assertJsonPath('balance', '34.875')->assertJsonPath('available_balance', '34.875')
            ->assertJsonPath('reserved_balance', '0.000')->assertJsonPath('pending_withdrawal_amount', '0.000');
        $this->getJson('/api/wallet/transactions', $this->headers($investor))->assertOk()
            ->assertJsonPath('data.0.amount', '15.125')->assertJsonPath('data.0.reference_id', $withdrawal->id);

        $large = $wallet->withdrawalRequests()->create(['amount' => '40.000']);
        $large->forceFill(['status' => 'approved'])->save();
        $this->postJson('/api/admin/withdrawals/'.$large->id.'/process', [], $this->headers($admin))->assertConflict();
        $this->assertSame('34.875', $wallet->fresh()->balance);

        $notifications = $this->getJson('/api/notifications', $this->headers($investor))->assertOk()
            ->assertJsonFragment(['event' => 'withdrawal_completed'])->json('data');
        $notification = collect($notifications)->firstWhere('data.event', 'withdrawal_completed')['id'];
        $this->patchJson('/api/notifications/'.$notification.'/read', [], $this->headers($other))->assertNotFound();
        $this->patchJson('/api/notifications/'.$notification.'/read', [], $this->headers($investor))->assertOk();
        $this->assertNotNull($investor->notifications()->findOrFail($notification)->read_at);
    }

    public function test_income_submissions_and_review_keep_proofs_private_and_do_not_distribute(): void
    {
        Storage::fake('local');
        $owner = $this->account('owner');
        $other = $this->account('owner');
        $admin = $this->account('admin');
        $investor = $this->account('investor');
        $rental = $owner->properties()->create($this->listingData());
        $resale = $owner->properties()->create($this->listingData(['investment_type' => 'resale']));
        foreach ([$rental, $resale] as $property) {
            $property->forceFill(['status' => 'open', 'verification_status' => 'approved'])->save();
        }

        $rentalUrl = '/api/owner/properties/'.$rental->id.'/revenues';
        $revenueData = ['amount' => '350.250', 'expenses' => '50.000', 'period_start' => '2025-04-01', 'period_end' => '2025-04-30'];
        $this->postJson($rentalUrl, $revenueData, $this->headers($other))->assertNotFound();
        $id = $this->postJson($rentalUrl, $revenueData, $this->headers($owner))
            ->assertCreated()->assertJsonPath('status', 'pending')->assertJsonMissingPath('proof_path')->json('id');
        $this->postJson($rentalUrl, $revenueData, $this->headers($owner))->assertConflict();
        $this->getJson($rentalUrl, $this->headers($owner))->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson('/api/admin/revenues', $this->headers($admin))->assertOk()->assertJsonPath('data.0.id', $id);
        $this->patchJson('/api/admin/revenues/'.$id.'/review', ['decision' => 'approved'], $this->headers($admin))->assertOk()
            ->assertJsonPath('status', 'approved')->assertJsonPath('reviewed_by', $admin->id);
        $this->patchJson('/api/admin/revenues/'.$id.'/review', ['decision' => 'rejected'], $this->headers($admin))->assertConflict();

        $saleUrl = '/api/owner/properties/'.$resale->id.'/sale';
        $salePayload = fn () => [
            'selling_price' => '58000.000', 'expenses' => '750.000', 'sold_at' => '2025-06-15',
            'proof' => UploadedFile::fake()->createWithContent('sale.pdf', '%PDF-1.7'),
        ];
        $saleId = $this->post($saleUrl, $salePayload(), $this->headers($owner))
            ->assertCreated()->assertJsonPath('status', 'pending')->assertJsonMissingPath('proof_path')->json('id');
        $this->post($saleUrl, $salePayload(), $this->headers($owner))->assertConflict();
        $this->getJson($saleUrl, $this->headers($owner))->assertOk()->assertJsonPath('id', $saleId);
        $this->getJson('/api/marketplace/'.$resale->id, $this->headers($investor))->assertNotFound();
        $this->getJson('/api/sales/'.$saleId.'/proof', $this->headers($investor))->assertNotFound();
        $this->getJson('/api/sales/'.$saleId.'/proof', $this->headers($admin))->assertOk();
        $this->getJson('/api/admin/sales', $this->headers($admin))->assertOk()->assertJsonMissingPath('data.0.proof_path');
        $this->patchJson('/api/admin/sales/'.$saleId.'/review', ['decision' => 'approved'], $this->headers($admin))->assertOk()
            ->assertJsonPath('status', 'approved');
        $this->assertDatabaseCount('profit_distributions', 0);
    }

    public function test_dashboards_and_investment_lists_are_scoped_to_database_records(): void
    {
        $owner = $this->account('owner');
        $investor = $this->account('investor');
        $admin = $this->account('admin');
        $property = $owner->properties()->create($this->listingData());
        $investment = new Investment;
        $investment->forceFill([
            'property_id' => $property->id, 'user_id' => $investor->id,
            'shares_count' => 20, 'share_price' => '500.000', 'total_amount' => '10000.000',
        ])->save();

        $this->getJson('/api/owner/dashboard', $this->headers($owner))->assertOk()
            ->assertJsonPath('properties_count', 1)->assertJsonPath('total_raised', '10000.000');
        $this->getJson('/api/investor/dashboard', $this->headers($investor))->assertOk()
            ->assertJsonPath('total_invested', '10000.000')->assertJsonPath('actual_earnings', '0.000');
        $this->getJson('/api/admin/dashboard', $this->headers($admin))->assertOk()
            ->assertJsonPath('investments_count', 1)->assertJsonPath('pending_property_verifications', 1);
        $this->getJson('/api/admin/dashboard', $this->headers($owner))->assertForbidden();
        $this->getJson('/api/portfolio', $this->headers($investor))->assertOk()
            ->assertJsonPath('data.0.property.title', $property->title);
        $this->getJson('/api/owner/properties/'.$property->id.'/investors', $this->headers($owner))->assertOk()
            ->assertJsonPath('data.0.user.id', $investor->id)->assertJsonMissingPath('data.0.user.email');
        $this->getJson('/api/admin/investments', $this->headers($admin))->assertOk()->assertJsonPath('data.0.id', $investment->id);
        $this->getJson('/api/admin/users', $this->headers($admin))->assertOk()->assertJsonMissingPath('data.0.password');
        $this->getJson('/api/admin/properties?verification_status=pending', $this->headers($admin))->assertOk()
            ->assertJsonPath('data.0.investors_count', 1);
        $this->getJson('/api/portfolio/'.$property->id, $this->headers($investor))->assertOk()
            ->assertJsonPath('shares_count', 20)->assertJsonPath('actual_earnings', '0.000');
        $this->getJson('/api/portfolio/'.$property->id, $this->headers($this->account('investor')))->assertNotFound();
    }

    public function test_investor_earnings_are_loaded_from_distributions(): void
    {
        $owner = $this->account('owner');
        $investor = $this->account('investor');
        $otherInvestor = $this->account('investor');
        $property = $owner->properties()->create($this->listingData());

        $wallet = new Wallet;
        $wallet->balance = '37.125';
        $investor->wallet()->save($wallet);
        $transaction = new Transaction;
        $transaction->forceFill(['type' => 'rental_income', 'amount' => '37.125', 'direction' => 'credit', 'status' => 'completed']);
        $wallet->transactions()->save($transaction);

        $revenue = $property->revenues()->create([
            'amount' => '371.250', 'expenses' => '0.000', 'period_start' => '2025-04-01', 'period_end' => '2025-04-30',
        ]);
        $distribution = new ProfitDistribution;
        $distribution->forceFill([
            'user_id' => $investor->id, 'property_id' => $property->id,
            'revenue_id' => $revenue->id, 'transaction_id' => $transaction->id,
            'shares_count' => 10, 'amount' => '37.125', 'distributed_at' => '2025-05-01 12:00:00',
        ])->save();

        $this->getJson('/api/investor/dashboard', $this->headers($investor))->assertOk()
            ->assertJsonPath('wallet_balance', '37.125')
            ->assertJsonPath('actual_earnings', '37.125')
            ->assertJsonPath('earnings_by_day.0.day', '2025-05-01')
            ->assertJsonPath('earnings_by_day.0.amount', '37.125');
        $this->getJson('/api/investor/dashboard', $this->headers($otherInvestor))->assertOk()
            ->assertJsonPath('actual_earnings', '0.000')->assertJsonCount(0, 'earnings_by_day');
    }

    public function test_coordinates_are_optional_paired_and_only_visible_for_eligible_listings(): void
    {
        $owner = $this->account('owner');
        $otherOwner = $this->account('owner');
        $investor = $this->account('investor');
        $create = '/api/owner/properties';
        $coordinates = ['latitude' => '31.9515694', 'longitude' => '35.9239625'];

        $id = $this->postJson($create, $this->listingData() + $coordinates, $this->headers($owner))
            ->assertCreated()->assertJsonPath('latitude', $coordinates['latitude'])
            ->assertJsonPath('longitude', $coordinates['longitude'])->json('id');
        $item = $create.'/'.$id;
        $this->getJson($item, $this->headers($owner))->assertOk()->assertJsonPath('longitude', $coordinates['longitude']);
        $this->getJson($item, $this->headers($otherOwner))->assertNotFound();
        $this->patchJson($item, $coordinates, $this->headers($otherOwner))->assertNotFound();
        $this->getJson('/api/marketplace/'.$id, $this->headers($investor))->assertNotFound();
        $this->getJson('/api/marketplace?city=Amman', $this->headers($investor))->assertJsonPath('total', 0);

        $this->patchJson($item, ['latitude' => 0], $this->headers($owner))->assertUnprocessable()->assertJsonValidationErrors('longitude');
        $this->patchJson($item, ['longitude' => null], $this->headers($owner))->assertUnprocessable();
        $this->patchJson($item, ['latitude' => 91, 'longitude' => -181], $this->headers($owner))
            ->assertUnprocessable()->assertJsonValidationErrors(['latitude', 'longitude']);
        $this->patchJson($item, ['address' => 'Updated manual address'], $this->headers($owner))
            ->assertOk()->assertJsonPath('latitude', $coordinates['latitude'])->assertJsonPath('address', 'Updated manual address');

        $property = Property::findOrFail($id);
        $property->forceFill(['status' => 'open', 'verification_status' => 'approved'])->save();
        $this->getJson('/api/marketplace?search=Garden&city=Amman&investment_type=rental', $this->headers($investor))
            ->assertOk()->assertJsonPath('data.0.latitude', $coordinates['latitude']);
        $this->getJson('/api/marketplace/'.$id, $this->headers($investor))
            ->assertOk()->assertJsonPath('longitude', $coordinates['longitude']);
        $this->getJson('/api/featured-properties')->assertOk()->assertJsonMissingPath('data.0.latitude');

        $this->patchJson($item, ['latitude' => 0, 'longitude' => 0], $this->headers($owner))
            ->assertOk()->assertJsonPath('latitude', '0.0000000')->assertJsonPath('verification_status', 'pending');
        $this->patchJson($item, ['latitude' => null, 'longitude' => null], $this->headers($owner))
            ->assertOk()->assertJsonPath('latitude', null)->assertJsonPath('longitude', null);
        $this->postJson($create, $this->listingData(['title' => 'Without a pin']), $this->headers($owner))
            ->assertCreated()->assertJsonPath('latitude', null)->assertJsonPath('longitude', null);
    }

    public function test_owner_address_search_filters_to_jordan_caches_and_handles_provider_outages(): void
    {
        Http::preventStrayRequests();
        $url = config('services.property_geocoder.url');
        Http::fake([$url.'*' => Http::sequence()->push(['features' => [
            ['geometry' => ['coordinates' => [35.93, 31.95]], 'properties' => ['name' => 'Rainbow Street', 'city' => 'Amman', 'countrycode' => 'JO']],
            ['geometry' => ['coordinates' => [35.1, 32]], 'properties' => ['name' => 'Other result', 'countrycode' => 'XX']],
        ]])->pushStatus(503)]);
        $owner = $this->account('owner');
        $investor = $this->account('investor');
        $route = '/api/owner/properties/geocode';

        $this->postJson($route, ['query' => 'Rainbow Street'], $this->headers($investor))->assertForbidden();
        $this->postJson($route, ['query' => 'x'], $this->headers($owner))->assertUnprocessable();
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->postJson($route, ['query' => 'Rainbow Street'], $this->headers($owner))
                ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.label', 'Rainbow Street, Amman')
                ->assertJsonPath('data.0.latitude', 31.95)->assertJsonPath('data.0.longitude', 35.93);
        }
        Http::assertSentCount(1);
        $this->travel(2)->seconds();
        $this->postJson($route, ['query' => 'No service'], $this->headers($owner))->assertServiceUnavailable();
    }

    private function account(string $role): User
    {
        $user = new User(['name' => ucfirst($role), 'email' => Str::uuid().'@example.test', 'password' => 'Test-pass-1234']);
        $user->forceFill(['role' => $role, 'status' => 'active'])->save();

        return $user;
    }

    private function headers(User $user): array
    {
        $this->app['auth']->forgetGuards();

        return ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    private function listingData(array $overrides = []): array
    {
        return array_replace([
            'title' => 'Garden View', 'description' => 'Apartment in Amman', 'property_type' => 'apartment',
            'investment_type' => 'rental', 'city' => 'Amman', 'address' => '123 Garden Street', 'area' => '90.50',
            'total_value' => '50000.000', 'total_shares' => 100, 'offered_shares' => 80,
            'share_price' => '500.000', 'expected_monthly_rent' => '350.000',
        ], $overrides);
    }
}
