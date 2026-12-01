<?php

namespace Database\Seeders;

use App\Http\Controllers\DistributionController;
use App\Http\Controllers\InvestmentController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\PropertyIncomeController;
use App\Http\Controllers\PropertyReviewController;
use App\Http\Controllers\WalletController;
use App\Models\Property;
use App\Models\PropertyRevenue;
use App\Models\PropertySale;
use App\Models\User;
use App\Models\WithdrawalRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class DemoSeeder extends Seeder
{
    private const FOLDER = 'hissa-demo-v1';

    private const OWNERS = [
        ['Lina Al-Khatib', 'lina.alkhatib@hissa-demo.test'],
        ['Omar Al-Majali', 'omar.almajali@hissa-demo.test'],
        ['Rana Al-Zoubi', 'rana.alzoubi@hissa-demo.test'],
    ];

    private const INVESTORS = [
        ['Yousef Haddad', 'yousef.haddad@hissa-demo.test'],
        ['Mariam Al-Najjar', 'mariam.alnajjar@hissa-demo.test'],
        ['Tariq Al-Rawashdeh', 'tariq.alrawashdeh@hissa-demo.test'],
        ['Dana Abu Rumman', 'dana.aburumman@hissa-demo.test'],
        ['Sami Al-Kilani', 'sami.alkilani@hissa-demo.test'],
    ];

    private CarbonImmutable $today;

    /** @var list<string> */
    private array $createdFiles = [];

    private array $operations = [];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('DemoSeeder is only available in local and testing environments.');
        }

        $password = config('demo.password');
        if (! is_string($password) || strlen($password) < 12) {
            throw new RuntimeException('Set a local DEMO_PASSWORD of at least 12 characters before seeding.');
        }

        $this->today = CarbonImmutable::now();
        $this->createdFiles = [];
        $this->operations = [];
        $listings = $this->listings();
        $lock = 'hissa-demo-v1:'.substr(hash('sha256', DB::connection()->getDatabaseName()), 0, 24);
        if ((int) DB::selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$lock])->acquired !== 1) {
            throw new RuntimeException('Another demo seed is in progress.');
        }

        try {
            DB::transaction(function () use ($listings): void {
                $completed = $this->checkForExistingDemo($listings);
                if ($completed) {
                    $this->command?->info('The Hissa demo dataset is already present. Existing records were left intact.');

                    return;
                }

                $this->checkImages($listings);
                $admin = $this->at(9, 1, fn () => $this->admin());
                $owners = $this->at(9, 2, fn () => $this->createAccounts(self::OWNERS, 'owner'));
                $investors = $this->at(9, 3, fn () => $this->createAccounts(self::INVESTORS, 'investor'));
                $properties = $this->createListings($listings, $owners, $admin);

                $this->fundWallets($owners, $investors);
                $this->buyShares($properties, $investors);
                $this->recordIncome($properties, $owners, $admin);
                $this->recordWithdrawals($owners, $investors, $admin);

                // Insert ledger records in event order so recent activity sorts correctly.
                usort($this->operations, fn (array $first, array $second) => ($second[0] <=> $first[0]) ?: ($first[1] <=> $second[1]));
                foreach ($this->operations as [$monthsAgo, $day, $action]) {
                    $this->at($monthsAgo, $day, $action);
                }

                // Older alerts have been read. Recent activity remains available in the inbox.
                foreach ([...$owners, ...$investors] as $account) {
                    $account->notifications()->where('created_at', '<', $this->today->startOfMonth()->subMonths(2))
                        ->update(['read_at' => $this->today]);
                }

                $this->command?->info('Hissa demonstration records created.');
            });
        } catch (Throwable $exception) {
            if ($this->createdFiles !== []) {
                Storage::disk('local')->delete($this->createdFiles);
            }
            throw $exception;
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private function checkForExistingDemo(array $listings): bool
    {
        $accounts = [...self::OWNERS, ...self::INVESTORS];
        $emails = array_column($accounts, 1);
        $existing = User::whereIn('email', $emails)->get()->keyBy('email');
        $firstInvestor = $existing->get(self::INVESTORS[0][1]);
        $completed = $firstInvestor?->wallet?->transactions()
            ->where('type', 'deposit')->where('request_key', $this->key('investor-deposit-0'))->exists();

        if ($completed) {
            foreach ($accounts as $index => [, $email]) {
                $account = $existing->get($email);
                $role = $index < count(self::OWNERS) ? 'owner' : 'investor';
                if (! $account || $account->role !== $role || ! $account->wallet) {
                    throw new RuntimeException("The existing demo dataset has an account conflict for $email.");
                }
            }

            return true;
        }

        if ($existing->isNotEmpty()) {
            throw new RuntimeException('Demo account email conflict: '.$existing->keys()->implode(', '));
        }

        $titles = Property::whereIn('title', array_column($listings, 'title'))->pluck('title');
        if ($titles->isNotEmpty()) {
            throw new RuntimeException('Demo property title conflict: '.$titles->implode(', '));
        }

        return false;
    }

    private function admin(): User
    {
        $email = strtolower((string) config('admin.email'));
        $password = config('admin.password');
        if ($email === '' || ! is_string($password) || $password === '') {
            throw new RuntimeException('Configure ADMIN_NAME, ADMIN_EMAIL, and ADMIN_PASSWORD for the existing AdminSeeder.');
        }

        $existing = User::where('email', $email)->first();
        if ($existing && ($existing->role !== 'admin' || $existing->status !== 'active' || ! Hash::check($password, $existing->password))) {
            throw new RuntimeException("Admin configuration conflicts with existing account $email.");
        }

        $this->call(AdminSeeder::class);
        $admin = User::where('email', $email)->firstOrFail();

        return $admin;
    }

    private function createAccounts(array $fixtures, string $role): array
    {
        return array_map(function (array $fixture) use ($role): User {
            [$name, $email] = $fixture;
            $user = new User(['name' => $name, 'email' => $email, 'password' => config('demo.password')]);
            $user->forceFill(['role' => $role, 'status' => 'active'])->save();
            // The database gives a new wallet a zero balance.
            $user->wallet()->create();

            return $user;
        }, $fixtures);
    }

    private function createListings(array $listings, array $owners, User $admin): array
    {
        $controller = app(PropertyController::class);
        $review = app(PropertyReviewController::class);
        $properties = [];

        foreach ($listings as $key => $listing) {
            $owner = $owners[$listing['owner']];
            $decision = $listing['decision'];
            unset($listing['owner'], $listing['decision']);
            $properties[$key] = $this->at($decision === 'approved' ? 9 : 1, 4, function () use ($key, $listing, $controller, $owner): Property {
                $property = Property::findOrFail($controller->store($this->request($owner, $listing))->getData(true)['id']);

                foreach (['exterior', 'interior'] as $view) {
                    $path = self::FOLDER.'/'.$key.'-'.$view.'.jpg';
                    $this->putFile($path, file_get_contents($this->asset($key, $view)));
                    $property->images()->create(['image_path' => $path, 'is_primary' => $view === 'exterior']);
                }

                $path = self::FOLDER.'/'.$key.'-ownership.pdf';
                $this->putFile($path, $this->pdf('Simulated ownership record', [
                    $property->title, $property->city.', Jordan', 'Prepared for the Hissa graduation project.',
                    'This fictional listing has no legal or financial effect.',
                ]));
                $property->documents()->create(['document_type' => 'Fictional ownership record (demo)', 'file_path' => $path]);

                return $property;
            });

            if ($decision !== 'pending') {
                $this->at($decision === 'approved' ? 8 : 1, 6, function () use ($admin, $decision, $key, $properties, $review): void {
                    $notes = $decision === 'rejected' ? 'Demo review: provide a clearer fictional ownership record.' : null;
                    $review->update($this->request($admin, ['decision' => $decision, 'admin_notes' => $notes]), $properties[$key]);
                });
            }
        }

        return $properties;
    }

    private function fundWallets(array $owners, array $investors): void
    {
        $wallet = app(WalletController::class);
        $this->schedule(8, 10, function () use ($owners, $investors, $wallet): void {
            foreach (['12000.000', '9000.000', '11000.000'] as $index => $amount) {
                $wallet->deposit($this->request($owners[$index], ['amount' => $amount], 'owner-deposit-'.$index));
            }
            foreach (['42000.000', '50000.000', '42000.000', '68000.000', '41000.000'] as $index => $amount) {
                $wallet->deposit($this->request($investors[$index], ['amount' => $amount], 'investor-deposit-'.$index));
            }
        });
        $this->schedule(4, 22, fn () => $wallet->deposit($this->request($investors[4], ['amount' => '2750.000'], 'investor-top-up')));
    }

    private function buyShares(array $properties, array $investors): void
    {
        // Each purchase goes through the real wallet check, transfer, and funding update.
        $purchases = [
            // Property, investor index, shares, months ago, day.
            ['amman-terrace', 0, 80, 7, 16], ['amman-terrace', 1, 110, 6, 14], ['amman-terrace', 4, 50, 4, 11],
            ['irbid-university', 0, 90, 7, 19], ['irbid-university', 2, 130, 6, 12],
            ['irbid-university', 3, 175, 5, 9], ['irbid-university', 4, 105, 4, 15],
            ['aqaba-marina', 1, 65, 5, 21], ['aqaba-marina', 3, 90, 4, 13],
            ['abdoun-courtyard', 2, 30, 4, 20], ['abdoun-courtyard', 4, 25, 2, 7],
            ['madaba-olive', 0, 50, 7, 18], ['madaba-olive', 1, 75, 6, 7], ['madaba-olive', 3, 125, 5, 22],
            ['zarqa-exchange', 2, 90, 5, 20], ['zarqa-exchange', 4, 70, 4, 25],
            ['jerash-garden', 0, 20, 3, 17], ['jerash-garden', 3, 35, 2, 8],
        ];

        $controller = app(InvestmentController::class);
        foreach ($purchases as [$key, $investor, $shares, $monthsAgo, $day]) {
            $this->schedule($monthsAgo, $day, fn () => $controller->purchase(
                $this->request($investors[$investor], ['shares_count' => $shares], "purchase-$key-$investor"),
                $properties[$key],
            ));
        }
    }

    private function recordIncome(array $properties, array $owners, User $admin): void
    {
        $income = app(PropertyIncomeController::class);
        $payout = app(DistributionController::class);
        $rents = [
            'amman-terrace' => [['distributed', 6, '620.000', '55.850'], ['distributed', 5, '620.000', '62.400'],
                ['distributed', 4, '630.000', '45.990'], ['distributed', 3, '630.000', '58.000'],
                ['approved', 2, '630.000', '51.250'], ['pending', 1, '630.000', '64.500']],
            'irbid-university' => [['distributed', 5, '435.000', '40.000'], ['distributed', 4, '435.000', '26.735'],
                ['distributed', 3, '445.000', '35.000'], ['approved', 2, '445.000', '29.475'], ['pending', 1, '445.000', '44.000']],
            'aqaba-marina' => [['distributed', 4, '845.000', '110.000'], ['distributed', 3, '820.000', '88.775'],
                ['pending', 1, '785.000', '79.000']],
            'zarqa-exchange' => [['distributed', 4, '680.000', '75.000'], ['distributed', 3, '680.000', '48.500'],
                ['approved', 1, '680.000', '61.250']],
            'jerash-garden' => [['distributed', 2, '740.000', '72.105'], ['pending', 1, '745.000', '69.000']],
        ];

        foreach ($rents as $key => $periods) {
            $property = $properties[$key];
            $owner = $property->owner;
            foreach ($periods as [$status, $monthsAgo, $amount, $expenses]) {
                $period = $this->today->startOfMonth()->subMonths($monthsAgo);
                $fields = [
                    'amount' => $amount, 'expenses' => $expenses, 'period_start' => $period->toDateString(),
                    'period_end' => $period->endOfMonth()->toDateString(),
                ];
                $day = match ($status) {
                    'distributed' => 8, 'approved' => 5, default => 2
                };
                $this->schedule($monthsAgo - 1, $day, function () use ($monthsAgo, $income, $owner, $property, $fields, $status, $admin, $payout): void {
                    $revenue = $this->at($monthsAgo - 1, 2, fn () => PropertyRevenue::findOrFail(
                        $income->storeRevenue($this->request($owner, $fields), $property)->getData(true)['id'],
                    ));
                    if ($status !== 'pending') {
                        $this->at($monthsAgo - 1, 5, fn () => $income->reviewRevenue(
                            $this->request($admin, ['decision' => 'approved']), $revenue,
                        ));
                    }
                    if ($status === 'distributed') {
                        $this->at($monthsAgo - 1, 8, fn () => $payout->revenue($revenue));
                    }
                });
            }
        }

        $this->schedule(2, 18, function () use ($properties, $owners, $admin, $income, $payout): void {
            $property = $properties['madaba-olive'];
            $soldAt = $this->today->startOfMonth()->subMonths(2)->addDays(11)->toDateString();
            $proof = self::FOLDER.'/madaba-olive-sale-proof-fixture.pdf';
            $this->putFile($proof, $this->pdf('Simulated sale record', [
                $property->title, 'Fictional sale date: '.$soldAt, 'Fictional sale price: JOD 212,750.000',
                'Simulation only. This document has no legal effect.',
            ]));
            // The existing submission workflow validates and stores the proof.
            $file = new UploadedFile(Storage::disk('local')->path($proof), 'fictional-madaba-sale.pdf', 'application/pdf', null, true);
            $sale = $this->at(2, 14, fn () => PropertySale::findOrFail($income->storeSale(
                $this->request($owners[1], ['selling_price' => '212750.000', 'expenses' => '2375.475', 'sold_at' => $soldAt], files: ['proof' => $file]),
                $property,
            )->getData(true)['id']));
            $this->createdFiles[] = $sale->proof_path;
            Storage::disk('local')->delete($proof);
            $this->at(2, 16, fn () => $income->reviewSale($this->request($admin, ['decision' => 'approved']), $sale));
            $this->at(2, 18, fn () => $payout->sale($sale));
        });
    }

    private function recordWithdrawals(array $owners, array $investors, User $admin): void
    {
        $wallet = app(WalletController::class);
        $requests = [
            [$investors[0], '650.000', 'completed', 3], [$owners[2], '1250.000', 'completed', 2],
            [$investors[1], '825.000', 'pending', 0], [$investors[2], '1100.000', 'approved', 0],
            [$investors[3], '500.000', 'rejected', 1], [$investors[4], '475.000', 'pending', 0],
            [$owners[0], '1200.000', 'pending', 0],
        ];

        foreach ($requests as $index => [$account, $amount, $status, $monthsAgo]) {
            $day = match ($status) {
                'completed' => 14, 'pending' => 10, default => 12
            };
            $this->schedule($monthsAgo, $day, function () use ($monthsAgo, $wallet, $account, $amount, $index, $admin, $status): void {
                $withdrawal = $this->at($monthsAgo, 10, fn () => WithdrawalRequest::findOrFail($wallet->requestWithdrawal(
                    $this->request($account, ['amount' => $amount], 'withdrawal-'.$index),
                )->getData(true)['id']));
                if ($status !== 'pending') {
                    $decision = $status === 'rejected' ? 'rejected' : 'approved';
                    $notes = $decision === 'rejected' ? 'Demo request returned for confirmation.' : null;
                    $this->at($monthsAgo, 12, fn () => $wallet->review(
                        $this->request($admin, ['decision' => $decision, 'admin_notes' => $notes]), $withdrawal,
                    ));
                }
                if ($status === 'completed') {
                    $this->at($monthsAgo, 14, fn () => $wallet->process($withdrawal));
                }
            });
        }
    }

    private function request(User $user, array $data = [], ?string $operation = null, array $files = []): Request
    {
        $request = Request::create('/demo-seed', 'POST', $data, [], $files);
        $request->setUserResolver(fn () => $user);
        if ($operation !== null) {
            $request->headers->set('Idempotency-Key', $this->key($operation));
        }

        return $request;
    }

    private function key(string $operation): string
    {
        $hash = hash('sha256', self::FOLDER.'/'.$operation);

        return substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-4'.substr($hash, 13, 3).'-8'.substr($hash, 17, 3).'-'.substr($hash, 20, 12);
    }

    private function schedule(int $monthsAgo, int $day, callable $action): void
    {
        $this->operations[] = [$monthsAgo, $day, $action];
    }

    private function at(int $monthsAgo, int $day, callable $action): mixed
    {
        $date = $this->today->startOfMonth()->subMonths($monthsAgo)->addDays($day - 1)->setTime(11, 0);

        return CarbonImmutable::withTestNow($date->min($this->today), $action);
    }

    private function asset(string $key, string $view): string
    {
        return database_path('seeders/demo-assets/'.$key.'-'.$view.'.jpg');
    }

    private function checkImages(array $listings): void
    {
        foreach (array_keys($listings) as $key) {
            foreach (['exterior', 'interior'] as $view) {
                $asset = $this->asset($key, $view);
                if (! is_file($asset) || (@getimagesize($asset)[2] ?? null) !== IMAGETYPE_JPEG) {
                    throw new RuntimeException("A demo image is missing or invalid: $asset");
                }
            }
        }
    }

    private function putFile(string $path, string $contents): void
    {
        $disk = Storage::disk('local');
        if ($disk->exists($path)) {
            throw new RuntimeException("Demo file already exists without a completed seed: $path");
        }
        $this->createdFiles[] = $path;
        if (! $disk->put($path, $contents)) {
            throw new RuntimeException("Could not write demo file: $path");
        }
    }

    private function pdf(string $title, array $lines): string
    {
        $escape = fn (string $text) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $stream = 'BT /F1 27 Tf 55 735 Td (FICTIONAL - DEMO USE ONLY) Tj /F1 14 Tf 0 -35 Td ('.$escape($title).') Tj';
        foreach ($lines as $line) {
            $stream .= ' 0 -26 Td ('.$escape($line).') Tj';
        }
        $stream .= " ET\n";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = "0000000000 65535 f \n";
        foreach ($objects as $index => $object) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);

        return $pdf."xref\n0 6\n".$offsets."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }

    private function listings(): array
    {
        // Types, prices, and rents are illustrative values for fictional Jordanian listings.
        $rows = [
            'amman-terrace' => [0, 'approved', 'Jabal Amman Terrace Apartment', 'Amman', 'Jabal Amman, near Rainbow Street',
                'apartment', 'rental', 'A limestone apartment with a shaded terrace, cross-ventilation, and walkable access to neighborhood shops.', 128, 3, 2, 118000, 650, 620],
            'irbid-university' => [1, 'approved', 'Irbid University Quarter Apartment', 'Irbid', 'University Quarter, off University Street',
                'apartment', 'rental', 'A furnished two-bedroom apartment with a small balcony in an area popular with university staff and graduate students.', 90, 2, 1, 82000, 500, 435],
            'aqaba-marina' => [2, 'approved', 'Aqaba Marina View Apartment', 'Aqaba', 'South Beach, marina district',
                'apartment', 'rental', 'A well-ventilated coastal apartment with a deep balcony, covered parking, and views toward the marina.', 115, 2, 2, 146000, 550, 820],
            'abdoun-courtyard' => [0, 'approved', 'Abdoun Courtyard Villa', 'Amman', 'Abdoun, west residential district',
                'villa', 'resale', 'A four-bedroom stone villa built around a sheltered courtyard, with scope for a targeted kitchen and garden refresh.', 290, 4, 4, 320000, 400, 365000],
            'madaba-olive' => [1, 'approved', 'Madaba Olive Garden Villa', 'Madaba', 'West Madaba, olive orchard district',
                'villa', 'resale', 'A detached villa with mature olive trees, a tiled patio, and off-street parking in a quiet residential street.', 220, 3, 3, 185000, 500, 214000],
            'zarqa-exchange' => [2, 'approved', 'Zarqa Exchange Retail Unit', 'Zarqa', 'New Zarqa, commercial corridor',
                'commercial', 'rental', 'A street-facing retail unit with a wide frontage, upgraded electrical service, and a separate storage room.', 110, null, 1, 95000, 600, 680],
            'salt-heritage' => [0, 'pending', 'Al-Salt Heritage Walk Apartment', 'Al-Salt', 'Historic center, near Hammam Street',
                'apartment', 'rental', 'A restored yellow-stone apartment with arched windows set near the historic shopping streets of Al-Salt.', 100, 2, 2, 89000, 550, 445],
            'dead-sea-retreat' => [1, 'rejected', 'Dead Sea Hillside Retreat', 'Sweimeh', 'Sweimeh hillside, Balqa Governorate',
                'villa', 'resale', 'A low-density hillside villa with shaded outdoor areas, dry landscaping, and a view toward the Dead Sea.', 245, 4, 3, 240000, 500, 276000],
            'karak-market' => [2, 'pending', 'Karak Market Street Shop', 'Karak', 'Central Karak, market district',
                'commercial', 'resale', 'A compact corner retail shop with level access from the market street and room for a simple refurbishment.', 80, null, 1, 73000, 600, 86000],
            'jerash-garden' => [0, 'approved', 'Jerash Cypress Garden Villa', 'Jerash', 'Northern Jerash, garden district',
                'villa', 'rental', 'A family villa with a covered entry, utility room, and a private garden bordered by cypress trees.', 205, 3, 3, 165000, 500, 745],
        ];

        $listings = [];
        foreach ($rows as $key => [$owner, $decision, $title, $city, $address, $propertyType, $investmentType, $description, $area, $bedrooms, $bathrooms, $value, $offered, $estimate]) {
            $listing = [
                'owner' => $owner, 'decision' => $decision, 'title' => $title, 'description' => $description,
                'property_type' => $propertyType, 'investment_type' => $investmentType, 'city' => $city,
                'latitude' => DemoPropertyCoordinatesSeeder::LOCATIONS[$title][0],
                'longitude' => DemoPropertyCoordinatesSeeder::LOCATIONS[$title][1],
                'address' => $address, 'area' => $area, 'bedrooms' => $bedrooms, 'bathrooms' => $bathrooms,
                'total_value' => (string) $value, 'total_shares' => 1000, 'offered_shares' => $offered,
                'share_price' => bcdiv((string) $value, '1000', 3),
            ];
            if ($investmentType === 'rental') {
                $listing['expected_monthly_rent'] = (string) $estimate;
                $listing['occupancy_status'] = $decision === 'approved' ? 'rented' : 'vacant';
            } else {
                $listing['target_selling_price'] = (string) $estimate;
                $listing['expected_exit_date'] = $this->today->startOfMonth()->addMonths(5)->toDateString();
            }
            $listings[$key] = $listing;
        }

        return $listings;
    }
}
