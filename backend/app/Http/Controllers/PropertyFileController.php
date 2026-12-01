<?php

namespace App\Http\Controllers;

use App\Models\Property;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PropertyFileController extends Controller
{
    public function uploadImage(Request $request, Property $property): JsonResponse
    {
        $this->authorizeOwner($request, $property);
        $data = $request->validate(['image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $disk = Storage::disk('local');
        $path = $data['image']->store('property-images', 'local');
        abort_unless($path, 500, 'The image could not be stored.');

        try {
            $image = DB::transaction(function () use ($property, $path) {
                $listing = $this->lockEditable($property);

                return $listing->images()->create([
                    'image_path' => $path,
                    'is_primary' => ! $listing->images()->exists(),
                ]);
            });
        } catch (Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }

        return response()->json($image->makeHidden('image_path'), 201);
    }

    public function primaryImage(Request $request, Property $property, int $image): JsonResponse
    {
        $this->authorizeOwner($request, $property);
        $selected = DB::transaction(function () use ($property, $image) {
            $listing = $this->lockEditable($property);
            $selected = $listing->images()->findOrFail($image);
            $listing->images()->whereKeyNot($selected->id)->where('is_primary', true)->update(['is_primary' => false]);
            $selected->is_primary = true;
            $selected->save();

            return $selected;
        });

        return response()->json($selected->makeHidden('image_path'));
    }

    public function removeImage(Request $request, Property $property, int $image): Response
    {
        $this->authorizeOwner($request, $property);
        $path = DB::transaction(function () use ($property, $image): string {
            $listing = $this->lockEditable($property);
            $selected = $listing->images()->findOrFail($image);
            $selected->delete();

            if ($selected->is_primary && $replacement = $listing->images()->oldest('id')->first()) {
                $replacement->update(['is_primary' => true]);
            }

            return $selected->image_path;
        });

        Storage::disk('local')->delete($path);

        return response()->noContent();
    }

    public function image(Request $request, Property $property, int $image): StreamedResponse
    {
        $user = $request->user();
        $canView = $user->role === 'admin' || $user->id === $property->owner_id
            || ($user->role === 'investor' && $property->verification_status === 'approved'
                && ($property->status === 'open' || $property->investments()->where('user_id', $user->id)->exists()));
        abort_unless($canView, 404);

        $path = $property->images()->findOrFail($image)->image_path;
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function uploadDocument(Request $request, Property $property): JsonResponse
    {
        $this->authorizeOwner($request, $property);
        $data = $request->validate([
            'document_type' => ['required', 'string', 'max:255'],
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);
        $disk = Storage::disk('local');
        $path = $data['document']->store('ownership-documents', 'local');
        abort_unless($path, 500, 'The document could not be stored.');

        try {
            $document = DB::transaction(function () use ($property, $data, $path) {
                $listing = $this->lockEditable($property);
                $this->requireReview($listing);

                return $listing->documents()->create(['document_type' => $data['document_type'], 'file_path' => $path]);
            });
        } catch (Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }

        return response()->json($document->makeHidden('file_path'), 201);
    }

    public function removeDocument(Request $request, Property $property, int $document): Response
    {
        $this->authorizeOwner($request, $property);
        $path = DB::transaction(function () use ($property, $document): string {
            $listing = $this->lockEditable($property);
            $selected = $listing->documents()->findOrFail($document);
            $selected->delete();
            $this->requireReview($listing);

            return $selected->file_path;
        });

        Storage::disk('local')->delete($path);

        return response()->noContent();
    }

    public function document(Request $request, Property $property, int $document): StreamedResponse
    {
        abort_unless($request->user()->role === 'admin' || $request->user()->id === $property->owner_id, 404);
        $path = $property->documents()->findOrFail($document)->file_path;
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->download($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function authorizeOwner(Request $request, Property $property): void
    {
        abort_unless($request->user()->id === $property->owner_id, 404);
    }

    private function lockEditable(Property $property): Property
    {
        $listing = Property::lockForUpdate()->findOrFail($property->id);
        abort_if($listing->investments()->exists(), 409, 'Files are locked once the property has investment history.');

        return $listing;
    }

    private function requireReview(Property $property): void
    {
        $property->forceFill([
            'status' => 'draft',
            'verification_status' => 'pending',
            'reviewed_by' => null,
            'reviewed_at' => null,
            'admin_notes' => null,
        ])->save();
    }
}
