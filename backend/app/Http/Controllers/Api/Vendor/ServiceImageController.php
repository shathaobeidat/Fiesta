<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\Media\ImageStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Photos of the provider's own services (2026-12-11).
 *  - services.images is a JSON list of stored paths; the first one is the primary photo.
 *  - Files go to the public disk under services/{service id}/ with a random unique name.
 *  - A photo is named by its path in the request ({ path }), never by its position, so two open
 *    tabs can't change the wrong photo. A path that isn't in this service's list is a 404.
 *  - Every change locks the service row, so two uploads at once can't overwrite each other.
 *  - Ownership comes from the signed-in provider: another provider's service is a 404.
 *  - Removing or replacing deletes the old file unless something else still uses it.
 */
class ServiceImageController extends Controller
{
    public const MAX_KB = ImageStore::MAX_KB;
    public const MIMES = ImageStore::MIMES;

    /** POST /api/vendor/services/{id}/images  (multipart: images[]) — added at the end. */
    public function store(Request $request, int $id): JsonResponse
    {
        $this->owned($request, $id);
        $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:'.ServiceController::MAX_IMAGES],
            'images.*' => ImageStore::rules(),
        ]);
        $files = $request->file('images');

        $stored = [];
        try {
            $service = DB::transaction(function () use ($id, $files, &$stored) {
                $service = Service::lockForUpdate()->findOrFail($id);
                $current = $service->imagePaths();
                $room = ServiceController::MAX_IMAGES - count($current);
                if (count($files) > $room) {
                    throw ValidationException::withMessages(['images' => __('A service can have up to :n photos. You can add :left more.', ['n' => ServiceController::MAX_IMAGES, 'left' => max(0, $room)])]);
                }
                foreach ($files as $file) {
                    $stored[] = ImageStore::store($file, 'services/'.$service->id);
                }
                $service->forceFill(['images' => array_merge($current, $stored)])->save();

                return $service;
            });
        } catch (\Throwable $e) {
            foreach ($stored as $path) {
                ImageStore::disk()->delete($path); // nothing half-saved stays on disk
            }
            throw $e;
        }

        return $this->list($service, 201);
    }

    /** POST /api/vendor/services/{id}/images/replace  (multipart: path, image) — keeps the place. */
    public function replace(Request $request, int $id): JsonResponse
    {
        $this->owned($request, $id);
        $request->validate(['path' => ['required', 'string', 'max:1000'], 'image' => ImageStore::rules()]);
        $old = $request->string('path')->toString();

        $new = null;
        try {
            $service = DB::transaction(function () use ($request, $id, $old, &$new) {
                $service = Service::lockForUpdate()->findOrFail($id);
                $list = $service->imagePaths();
                $index = array_search($old, $list, true);
                abort_if($index === false, 404);
                $new = ImageStore::store($request->file('image'), 'services/'.$service->id);
                $list[$index] = $new;
                $service->forceFill(['images' => $list])->save();

                return $service;
            });
        } catch (\Throwable $e) {
            if ($new) {
                ImageStore::disk()->delete($new);
            }
            throw $e;
        }
        ImageStore::deleteIfUnused($old);

        return $this->list($service);
    }

    /** PATCH /api/vendor/services/{id}/images/primary { path } — moves it to the front. */
    public function primary(Request $request, int $id): JsonResponse
    {
        $this->owned($request, $id);
        $path = $request->validate(['path' => ['required', 'string', 'max:1000']])['path'];

        $service = DB::transaction(function () use ($id, $path) {
            $service = Service::lockForUpdate()->findOrFail($id);
            $list = $service->imagePaths();
            abort_unless(in_array($path, $list, true), 404);
            $service->forceFill(['images' => array_values(array_merge([$path], array_diff($list, [$path])))])->save();

            return $service;
        });

        return $this->list($service);
    }

    /** DELETE /api/vendor/services/{id}/images { path } — the next photo becomes primary. */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->owned($request, $id);
        $path = $request->validate(['path' => ['required', 'string', 'max:1000']])['path'];

        $service = DB::transaction(function () use ($id, $path) {
            $service = Service::lockForUpdate()->findOrFail($id);
            $list = $service->imagePaths();
            abort_unless(in_array($path, $list, true), 404);
            $service->forceFill(['images' => array_values(array_diff($list, [$path]))])->save();

            return $service;
        });
        ImageStore::deleteIfUnused($path); // after the record no longer points to it

        return $this->list($service);
    }

    /** The photos as the editor reads them: path (the photo's name in requests), address, primary flag. */
    public static function present(Service $service): array
    {
        return array_map(fn (string $p, int $i) => ['path' => $p, 'url' => ImageStore::url($p), 'is_primary' => $i === 0],
            $service->imagePaths(), array_keys($service->imagePaths()));
    }

    private function owned(Request $request, int $id): void
    {
        abort_unless($request->user()->services()->whereKey($id)->exists(), 404);
    }

    private function list(Service $service, int $status = 200): JsonResponse
    {
        return response()->json(['data' => self::present($service)], $status);
    }
}
