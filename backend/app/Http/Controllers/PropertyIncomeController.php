<?php

namespace App\Http\Controllers;

use App\Models\Property;
use App\Models\PropertyRevenue;
use App\Models\PropertySale;
use App\Models\ShareTrade;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PropertyIncomeController extends Controller
{
    private const MONEY = ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999999.999'];

    public function revenues(Request $request, Property $property): JsonResponse
    {
        $this->authorizeOwner($request, $property);
        $records = $property->revenues()->latest('id')->paginate(20);
        $records->through(fn (PropertyRevenue $revenue) => $revenue->makeHidden('proof_path'));

        return response()->json($records);
    }

    public function storeRevenue(Request $request, Property $property): JsonResponse
    {
        $this->authorizeOwner($request, $property);
        $data = $request->validate([
            'amount' => self::MONEY,
            'expenses' => self::MONEY,
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start', 'before_or_equal:today'],
            'proof' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);
        $proof = $data['proof'] ?? null;
        unset($data['proof']);
        $record = $this->withProof($proof, function (?string $path) use ($property, $data): PropertyRevenue {
            $listing = Property::lockForUpdate()->findOrFail($property->id);
            $this->authorizeIncome($listing, 'rental');
            $alreadyReported = $listing->revenues()->where('period_start', '<=', $data['period_end'])
                ->where('period_end', '>=', $data['period_start'])->where('status', '!=', 'rejected')->exists();
            abort_if($alreadyReported, 409, 'The rental period overlaps an existing revenue report.');

            return $listing->revenues()->create([...$data, 'proof_path' => $path])->refresh();
        });

        return response()->json($record->makeHidden('proof_path'), 201);
    }

    public function sale(Request $request, Property $property): JsonResponse
    {
        $this->authorizeOwner($request, $property);

        return response()->json($property->sale()->firstOrFail()->makeHidden('proof_path'));
    }

    public function storeSale(Request $request, Property $property): JsonResponse
    {
        $this->authorizeOwner($request, $property);
        $data = $request->validate([
            'selling_price' => [...self::MONEY, 'gt:0'],
            'expenses' => self::MONEY,
            'sold_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'proof' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);
        $proof = $data['proof'];
        unset($data['proof']);
        $record = $this->withProof($proof, function (?string $path) use ($property, $data): PropertySale {
            $listing = Property::lockForUpdate()->findOrFail($property->id);
            $this->authorizeIncome($listing, 'resale');
            abort_if($listing->sale()->exists(), 409, 'A final sale record already exists for this property.');
            abort_if($listing->investments()->where('status', '!=', 'cancelled')->whereDate('created_at', '>', $data['sold_at'])->exists()
                || ShareTrade::where('property_id', $listing->id)->whereDate('settled_at', '>', $data['sold_at'])->exists(),
                409, 'This sale date is earlier than a recorded purchase or transfer.');

            return $listing->sale()->create([...$data, 'proof_path' => $path])->refresh();
        });

        return response()->json($record->makeHidden('proof_path'), 201);
    }

    public function adminRevenues(Request $request): JsonResponse
    {
        $records = PropertyRevenue::query()->where('status', $this->reviewStatus($request))
            ->with('property:id,title,owner_id')->oldest('id')->paginate(20)->withQueryString();
        $records->through(fn (PropertyRevenue $revenue) => $revenue->makeHidden('proof_path'));

        return response()->json($records);
    }

    public function adminSales(Request $request): JsonResponse
    {
        $records = PropertySale::query()->where('status', $this->reviewStatus($request))
            ->with('property:id,title,owner_id')->oldest('id')->paginate(20)->withQueryString();
        $records->through(fn (PropertySale $sale) => $sale->makeHidden('proof_path'));

        return response()->json($records);
    }

    public function reviewRevenue(Request $request, PropertyRevenue $revenue): JsonResponse
    {
        return $this->review($request, $revenue);
    }

    public function reviewSale(Request $request, PropertySale $sale): JsonResponse
    {
        return $this->review($request, $sale);
    }

    public function revenueProof(Request $request, PropertyRevenue $revenue): StreamedResponse
    {
        return $this->proof($request, $revenue);
    }

    public function saleProof(Request $request, PropertySale $sale): StreamedResponse
    {
        return $this->proof($request, $sale);
    }

    private function authorizeOwner(Request $request, Property $property): void
    {
        abort_unless($request->user()->id === $property->owner_id, 404);
    }

    private function authorizeIncome(Property $property, string $type): void
    {
        abort_unless($property->verification_status === 'approved' && $property->investment_type === $type, 409, 'This property is not eligible for this submission.');
    }

    private function withProof(?UploadedFile $file, callable $save): Model
    {
        $path = $file?->store('income-proofs', 'local');
        abort_if($path === false, 500, 'The proof could not be stored.');

        try {
            return DB::transaction(fn () => $save($path));
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }

    private function reviewStatus(Request $request): string
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'distributed'])]]);

        return $data['status'] ?? 'pending';
    }

    private function review(Request $request, PropertyRevenue|PropertySale $record): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])]]);

        $record = DB::transaction(function () use ($request, $record, $data) {
            $locked = $record->newQuery()->lockForUpdate()->findOrFail($record->id);
            abort_unless($locked->status === 'pending', 409, 'This record has already been reviewed.');

            // Review records the decision without moving any funds.
            $locked->forceFill(['status' => $data['decision'], 'reviewed_by' => $request->user()->id])->save();

            return $locked;
        });

        return response()->json($record->makeHidden('proof_path'));
    }

    private function proof(Request $request, PropertyRevenue|PropertySale $record): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->role === 'admin' || $record->property->owner_id === $user->id, 404);
        $disk = Storage::disk('local');
        abort_unless($record->proof_path && $disk->exists($record->proof_path), 404);

        return $disk->download($record->proof_path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
