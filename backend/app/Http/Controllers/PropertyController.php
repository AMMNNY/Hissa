<?php

namespace App\Http\Controllers;

use App\Models\Investment;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PropertyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $listings = $this->withFunding($request->user()->properties()->getQuery())->latest('id')->paginate(20);
        $listings->through(fn (Property $property) => $this->funding($property));

        return response()->json($listings);
    }

    public function show(Request $request, Property $property): JsonResponse
    {
        $this->authorizeOwner($request, $property);

        return response()->json($this->listing($property));
    }

    public function store(Request $request): JsonResponse
    {
        $listing = new Property($this->validateListing($request));
        $this->validateShares($listing);
        $listing->status = 'draft';
        $listing->verification_status = 'pending';
        $request->user()->properties()->save($listing);

        return response()->json($this->listing($listing), 201);
    }

    public function update(Request $request, Property $property): JsonResponse
    {
        $this->authorizeOwner($request, $property);
        $fields = $this->validateListing($request, true);

        $property = DB::transaction(function () use ($property, $fields): Property {
            $listing = Property::lockForUpdate()->findOrFail($property->id);
            abort_if($listing->investments()->exists(), 409, 'A property with investment history cannot be edited.');

            $listing->fill($fields);
            $this->validateShares($listing);

            if ($listing->isDirty()) {
                // Listing changes must be reviewed again before investors can buy.
                $listing->forceFill([
                    'status' => 'draft',
                    'verification_status' => 'pending',
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'admin_notes' => null,
                ])->save();
            }

            return $listing;
        });

        return response()->json($this->listing($property));
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'verification_status' => ['nullable', Rule::in(['pending', 'approved', 'rejected'])],
            'status' => ['nullable', Rule::in(['draft', 'open', 'funded', 'closed'])],
        ]);

        $query = $this->withFunding(Property::query())->with('owner:id,name');
        foreach ($filters as $field => $value) {
            if ($value !== null) {
                $query->where($field, $value);
            }
        }

        $listings = $query->latest('id')->paginate(20)->withQueryString();
        $listings->through(fn (Property $property) => $this->funding($property));

        return response()->json($listings);
    }

    public function marketplace(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:255'],
            'investment_type' => ['nullable', Rule::in(['rental', 'resale'])],
            'min_value' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999999.999'],
            'max_value' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999999.999'],
            'sort' => ['nullable', Rule::in(['newest', 'price_asc', 'price_desc', 'yield_desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        if (isset($filters['min_value'], $filters['max_value']) && bccomp((string) $filters['min_value'], (string) $filters['max_value'], 3) > 0) {
            throw ValidationException::withMessages(['max_value' => 'The maximum value must be at least the minimum value.']);
        }

        $query = $this->withFunding($this->marketplaceQuery())->with('images:id,property_id,is_primary');
        if (! empty($filters['search'])) {
            $pattern = '%'.addcslashes($filters['search'], '\\%_').'%';
            $query->where(function (Builder $query) use ($pattern): void {
                $query->whereLike('title', $pattern)->orWhereLike('description', $pattern)->orWhereLike('city', $pattern);
            });
        }
        foreach (['city', 'investment_type'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['min_value'])) {
            $query->where('total_value', '>=', $filters['min_value']);
        }
        if (isset($filters['max_value'])) {
            $query->where('total_value', '<=', $filters['max_value']);
        }
        match ($filters['sort'] ?? 'newest') {
            'price_asc' => $query->orderBy('total_value'),
            'price_desc' => $query->orderByDesc('total_value'),
            'yield_desc' => $query->orderByRaw("CASE WHEN investment_type = 'rental' AND total_value > 0 THEN expected_monthly_rent / total_value END DESC"),
            default => $query,
        };

        $listings = $query->latest('id')->paginate($filters['per_page'] ?? 20)->withQueryString();
        $listings->through(fn (Property $property) => $this->marketplaceListing($property));

        return response()->json($listings);
    }

    public function marketplaceShow(string $property): JsonResponse
    {
        $listing = $this->withFunding($this->marketplaceQuery())
            ->with('images:id,property_id,is_primary')->findOrFail($property);

        return response()->json($this->marketplaceListing($listing));
    }

    public function featured(): JsonResponse
    {
        $listings = $this->withFunding($this->marketplaceQuery())
            ->with(['images' => fn ($query) => $query->where('is_primary', true)->select('id', 'property_id', 'is_primary')])
            ->latest('id')->limit(3)->get()
            ->map(fn (Property $property) => Arr::only($this->marketplaceListing($property), [
                'id', 'title', 'city', 'investment_type', 'share_price', 'estimated_returns',
                'available_shares', 'funding_percent', 'images',
            ]));

        return response()->json(['data' => $listings]);
    }

    public function featuredImage(string $property, string $image): StreamedResponse
    {
        $listing = $this->marketplaceQuery()->findOrFail($property);
        $path = $listing->images()->where('is_primary', true)->findOrFail($image)->image_path;
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function marketplaceQuery(): Builder
    {
        return Property::query()->where('verification_status', 'approved')->where('status', 'open')
            ->whereDoesntHave('sale', fn (Builder $query) => $query->where('status', '!=', 'rejected'));
    }

    private function withFunding(Builder $query): Builder
    {
        return $query->withSum([
            'investments as purchased_shares' => fn (Builder $query) => $query->where('status', '!=', 'cancelled'),
        ], 'shares_count')->addSelect([
            'investors_count' => Investment::query()->selectRaw('COUNT(DISTINCT user_id)')
                ->whereColumn('property_id', 'properties.id')->where('status', '!=', 'cancelled'),
        ]);
    }

    private function listing(Property $property): array
    {
        $listing = $this->withFunding(Property::query())
            ->with(['images:id,property_id,is_primary', 'documents:id,property_id,document_type,created_at'])
            ->findOrFail($property->id);

        return $this->funding($listing);
    }

    private function marketplaceListing(Property $property): array
    {
        // These fields describe projections. Actual payouts come from the distributions table.
        $listing = $this->funding($property->makeHidden(['admin_notes', 'reviewed_by', 'reviewed_at', 'owner_id']));
        $listing['estimated_returns'] = $property->investment_type === 'rental'
            ? [
                'expected_monthly_rent' => $property->expected_monthly_rent,
                'estimated_gross_annual_yield_percent' => $property->expected_monthly_rent !== null && bccomp($property->total_value, '0', 3) > 0
                    ? bcdiv(bcmul($property->expected_monthly_rent, '1200', 3), $property->total_value, 2)
                    : null,
            ]
            : ['target_selling_price' => $property->target_selling_price, 'expected_exit_date' => $listing['expected_exit_date']];

        return $listing;
    }

    private function funding(Property $property): array
    {
        $purchased = (int) $property->purchased_shares;

        return array_replace($property->toArray(), [
            'purchased_shares' => $purchased,
            'available_shares' => max(0, $property->offered_shares - $purchased),
            'funding_percent' => bcdiv((string) ($purchased * 100), (string) $property->offered_shares, 2),
        ]);
    }

    private function authorizeOwner(Request $request, Property $property): void
    {
        abort_unless($request->user()->id === $property->owner_id, 404);
    }

    private function validateShares(Property $property): void
    {
        if ($property->offered_shares > $property->total_shares) {
            throw ValidationException::withMessages(['offered_shares' => 'Offered shares cannot exceed total shares.']);
        }
    }

    private function validateListing(Request $request, bool $partial = false): array
    {
        $required = $partial ? ['sometimes', 'required'] : ['required'];
        $money = ['numeric', 'decimal:0,3', 'min:0', 'max:999999999999.999'];
        $positiveMoney = [...$money, 'gt:0'];
        $shares = ['integer', 'min:1', 'max:4294967295'];

        $fields = $request->validate([
            'title' => [...$required, 'string', 'max:255'],
            'description' => [...$required, 'string', 'max:10000'],
            'property_type' => [...$required, Rule::in(['apartment', 'villa', 'commercial', 'land'])],
            'investment_type' => [...$required, Rule::in(['rental', 'resale'])],
            'city' => [...$required, 'string', 'max:255'],
            'address' => [...$required, 'string', 'max:255'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'decimal:0,7', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'decimal:0,7', 'between:-180,180'],
            'area' => [...$required, 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'bathrooms' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'total_value' => [...$required, ...$positiveMoney],
            'total_shares' => [...$required, ...$shares],
            'offered_shares' => [...$required, ...$shares],
            'share_price' => [...$required, ...$positiveMoney],
            'expected_monthly_rent' => ['nullable', ...$money],
            'occupancy_status' => ['nullable', Rule::in(['rented', 'vacant'])],
            'target_selling_price' => ['nullable', ...$money],
            'expected_exit_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        // On updates, omit both fields to keep the pin or send both as null to remove it.
        if (array_key_exists('latitude', $fields) !== array_key_exists('longitude', $fields)) {
            throw ValidationException::withMessages(['latitude' => 'Send latitude and longitude together.']);
        }

        return $fields;
    }
}
