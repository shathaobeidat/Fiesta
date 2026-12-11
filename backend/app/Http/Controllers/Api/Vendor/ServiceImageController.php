<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\ServiceImage;
use App\Services\Media\ImageStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Photos of the provider's own services.
 *  - Files go to the public disk under services/{service id}/ with a random unique name
 *    (never the uploaded name), so they can't clash or overwrite each other.
 *  - JPG, PNG or WebP, up to 5 MB each, at most ServiceController::MAX_IMAGES per service.
 *  - Ownership comes from the signed-in provider: another provider's service or photo is a 404.
 *  - Removing a photo deletes its file; if it was the primary photo, the next one becomes primary.
 */
class ServiceImageController extends Controller
{
    public const MAX_KB = ImageStore::MAX_KB;
    public const MIMES = ImageStore::MIMES;

    /** POST /api/vendor/services/{id}/images  (multipart: images[]) */
    public function store(Request $request, int $id): JsonResponse
    {
        $service = $this->owned($request, $id);
        $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:'.ServiceController::MAX_IMAGES],
            'images.*' => ImageStore::rules(),
        ]);

        $files = $request->file('images');
        $room = ServiceController::MAX_IMAGES - $service->serviceImages()->count();
        if (count($files) > $room) {
            throw ValidationException::withMessages(['images' => __('A service can have up to :n photos. You can add :left more.', ['n' => ServiceController::MAX_IMAGES, 'left' => max(0, $room)])]);
        }

        $stored = [];
        try {
            DB::transaction(function () use ($service, $files, &$stored) {
                $hasPrimary = $service->serviceImages()->where('is_primary', true)->exists();
                $order = (int) $service->serviceImages()->max('sort_order');
                foreach ($files as $i => $file) {
                    $path = $this->put($service, $file);
                    $stored[] = $path;
                    $service->serviceImages()->create([
                        'path' => $path,
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                        'mime_type' => $file->getMimeType(),
                        'size' => $file->getSize(),
                        'is_primary' => ! $hasPrimary && $i === 0,
                        'sort_order' => $order + $i + 1,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            foreach ($stored as $path) {
                ImageStore::disk()->delete($path); // nothing half-saved stays on disk
            }
            throw $e;
        }

        return $this->list($service, 201);
    }

    /** POST /api/vendor/services/{id}/images/{imageId}/replace  (multipart: image) — keeps the place and primary flag. */
    public function replace(Request $request, int $id, int $imageId): JsonResponse
    {
        $service = $this->owned($request, $id);
        $image = $this->image($service, $imageId);
        $request->validate(['image' => ImageStore::rules()]);

        $file = $request->file('image');
        $old = $image->isStoredFile() ? $image->path : null;
        $path = $this->put($service, $file);
        $image->update([
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
        ]);
        ImageStore::deleteIfUnused($old);

        return $this->list($service);
    }

    /** PATCH /api/vendor/services/{id}/images/{imageId}/primary */
    public function primary(Request $request, int $id, int $imageId): JsonResponse
    {
        $service = $this->owned($request, $id);
        $image = $this->image($service, $imageId);
        DB::transaction(function () use ($service, $image) {
            $service->serviceImages()->whereKeyNot($image->id)->update(['is_primary' => false]);
            $image->update(['is_primary' => true]);
        });

        return $this->list($service);
    }

    /** DELETE /api/vendor/services/{id}/images/{imageId} */
    public function destroy(Request $request, int $id, int $imageId): JsonResponse
    {
        $service = $this->owned($request, $id);
        $image = $this->image($service, $imageId);
        $wasPrimary = $image->is_primary;

        DB::transaction(function () use ($service, $image, $wasPrimary) {
            $image->delete();
            if ($wasPrimary) {
                $service->serviceImages()->orderBy('sort_order')->orderBy('id')->first()?->update(['is_primary' => true]);
            }
        });
        $image->deleteFile(); // after the row is gone, so a failed delete never leaves a broken row

        return $this->list($service);
    }

    private function owned(Request $request, int $id): Service
    {
        return $request->user()->services()->findOrFail($id);
    }

    private function image(Service $service, int $imageId): ServiceImage
    {
        return $service->serviceImages()->whereKey($imageId)->firstOrFail();
    }

    /** Stores the file under a random name (hashName) with the extension from its real type. */
    private function put(Service $service, UploadedFile $file): string
    {
        return ImageStore::store($file, 'services/'.$service->id);
    }

    private function list(Service $service, int $status = 200): JsonResponse
    {
        $images = $service->serviceImages()->get();

        return response()->json(['data' => $images->map(fn (ServiceImage $img) => [
            'id' => $img->id, 'url' => $img->url(), 'is_primary' => (bool) $img->is_primary,
        ])->values()], $status);
    }
}
