<?php

namespace App\Http\Controllers;

use App\Models\Property;
use App\Notifications\AccountNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PropertyReviewController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Property::query()->where('verification_status', 'pending')
            ->with(['owner:id,name', 'documents:id,property_id,document_type,created_at'])->oldest('id')->paginate(20));
    }

    public function update(Request $request, Property $property): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'admin_notes' => ['required_if:decision,rejected', 'nullable', 'string', 'max:3000'],
        ]);

        $listing = DB::transaction(function () use ($request, $property, $data): Property {
            $listing = Property::lockForUpdate()->findOrFail($property->id);
            abort_unless($listing->verification_status === 'pending', 409, 'This property has already been reviewed.');

            $approved = $data['decision'] === 'approved';
            abort_if($approved && ! $listing->documents()->exists(), 409, 'An ownership document is required for approval.');

            $listing->forceFill([
                'verification_status' => $data['decision'],
                'status' => $approved ? 'open' : 'draft',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'admin_notes' => $data['admin_notes'] ?? null,
            ])->save();

            $listing->owner->notify(new AccountNotification('property_'.$listing->verification_status, ['property_id' => $listing->id]));

            return $listing->unsetRelation('owner');
        });

        return response()->json($listing);
    }
}
