<?php

namespace Database\Seeders;

use App\Models\Property;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoPropertyCoordinatesSeeder extends Seeder
{
    // Approximate neighborhood pins for fictional listings.
    public const LOCATIONS = [
        'Jabal Amman Terrace Apartment' => ['31.9515000', '35.9290000'],
        'Irbid University Quarter Apartment' => ['32.5360000', '35.8500000'],
        'Aqaba Marina View Apartment' => ['29.4130000', '34.9750000'],
        'Abdoun Courtyard Villa' => ['31.9480000', '35.8910000'],
        'Madaba Olive Garden Villa' => ['31.7180000', '35.7820000'],
        'Zarqa Exchange Retail Unit' => ['32.0840000', '36.0930000'],
        'Al-Salt Heritage Walk Apartment' => ['32.0390000', '35.7270000'],
        'Dead Sea Hillside Retreat' => ['31.7730000', '35.6040000'],
        'Karak Market Street Shop' => ['31.1830000', '35.7050000'],
        'Jerash Cypress Garden Villa' => ['32.2900000', '35.8990000'],
    ];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo coordinates may only be seeded locally or in testing.');
        }

        $count = DB::transaction(function (): int {
            $count = 0;
            foreach (self::LOCATIONS as $title => [$latitude, $longitude]) {
                $count += Property::query()->where('title', $title)
                    ->whereHas('documents', fn ($query) => $query->where('file_path', 'like', 'hissa-demo-v1/%'))
                    ->whereNull('latitude')->whereNull('longitude')->toBase()
                    ->update(['latitude' => $latitude, 'longitude' => $longitude]);
            }

            return $count;
        });

        $this->command?->info("Demo property locations added: {$count}.");
    }
}
