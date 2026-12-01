<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

class PropertyGeocodeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'query' => ['required', 'string', 'min:3', 'max:200'],
            'language' => ['nullable', Rule::in(['en', 'ar'])],
        ]);
        $query = $fields['query'];
        $language = $fields['language'] ?? 'en';
        $url = config('services.property_geocoder.url');
        $key = 'property-geocode:'.hash('sha256', $url.'|'.$language.'|'.mb_strtolower($query));

        try {
            $results = Cache::remember($key, now()->addDay(), function () use ($url, $query, $language): array {
                abort_unless(Cache::add('property-geocoder:request', true, 1), 429, 'Address search is busy. Try again shortly.');

                $features = RateLimiter::attempt('property-geocoder:shared', 20, function () use ($url, $query, $language) {
                    $parameters = ['q' => $query, 'limit' => 5, 'bbox' => '34.88,29.15,39.31,33.38'];
                    // Photon uses local place names by default, including Arabic in Jordan.
                    if ($language === 'en') {
                        $parameters['lang'] = 'en';
                    }

                    return Http::acceptJson()
                        ->withUserAgent('Hissa/1.0 (property location search)')
                        ->connectTimeout(3)->timeout(6)->get($url, $parameters)->throw()->json('features');
                }, 60);

                abort_if($features === false, 429, 'Address search is busy. Try again shortly.');
                abort_unless(is_array($features), 503, 'Address search is temporarily unavailable.');
                $results = [];
                foreach ($features as $feature) {
                    $place = $feature['properties'] ?? [];
                    [$longitude, $latitude] = array_pad($feature['geometry']['coordinates'] ?? [], 2, null);
                    if (($place['countrycode'] ?? '') !== 'JO' || ! is_numeric($latitude) || ! is_numeric($longitude)) {
                        continue;
                    }

                    $label = implode(', ', array_unique(array_filter([
                        $place['name'] ?? null, $place['street'] ?? null, $place['city'] ?? null, $place['state'] ?? null,
                    ])));
                    if ($label !== '') {
                        $results[] = ['label' => $label, 'latitude' => $latitude, 'longitude' => $longitude];
                    }
                }

                return $results;
            });
        } catch (ConnectionException|RequestException) {
            abort(503, 'Address search is temporarily unavailable.');
        }

        return response()->json(['data' => $results]);
    }
}
