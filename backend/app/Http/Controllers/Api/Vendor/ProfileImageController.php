<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Media\ImageStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The business profile's images (2026-12-11): the logo and the portfolio, uploaded as files.
 * Always the signed-in provider's own profile (there is no id to point at someone else's).
 *  - logo:      providers/{id}/logo       (one; replacing deletes the old file)
 *  - portfolio: providers/{id}/portfolio  (up to 12; replace keeps the position)
 * Files are deleted only when nothing else uses them (ImageStore::deleteIfUnused).
 */
class ProfileImageController extends Controller
{
    public const MAX_PORTFOLIO = 12;

    /** POST /api/vendor/profile/logo (multipart: image) — add or replace. */
    public function storeLogo(Request $request): JsonResponse
    {
        $request->validate(['image' => ImageStore::rules()]);
        $user = $request->user()->refresh(); // the latest saved images
        $old = $user->business_logo;

        $user->forceFill(['business_logo' => ImageStore::store($request->file('image'), "providers/{$user->id}/logo")])->save();
        ImageStore::deleteIfUnused($old);

        return $this->images($user);
    }

    /** DELETE /api/vendor/profile/logo */
    public function destroyLogo(Request $request): JsonResponse
    {
        $user = $request->user()->refresh(); // the latest saved images
        $old = $user->business_logo;
        $user->forceFill(['business_logo' => null])->save();
        ImageStore::deleteIfUnused($old);

        return $this->images($user);
    }

    /** POST /api/vendor/profile/portfolio (multipart: images[]) — added at the end. */
    public function storePortfolio(Request $request): JsonResponse
    {
        $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:'.self::MAX_PORTFOLIO],
            'images.*' => ImageStore::rules(),
        ]);
        $user = $request->user()->refresh(); // the latest saved images
        $files = $request->file('images');

        $stored = [];
        try {
            DB::transaction(function () use ($user, $files, &$stored) {
                $locked = User::lockForUpdate()->findOrFail($user->id);
                $current = array_values($locked->portfolio ?? []);
                $room = self::MAX_PORTFOLIO - count($current);
                if (count($files) > $room) {
                    throw ValidationException::withMessages(['images' => __('A portfolio can have up to :n photos. You can add :left more.', ['n' => self::MAX_PORTFOLIO, 'left' => max(0, $room)])]);
                }
                foreach ($files as $file) {
                    $stored[] = ImageStore::store($file, "providers/{$user->id}/portfolio");
                }
                $locked->forceFill(['portfolio' => array_merge($current, $stored)])->save();
            });
        } catch (\Throwable $e) {
            foreach ($stored as $path) {
                ImageStore::disk()->delete($path); // nothing half-saved stays on disk
            }
            throw $e;
        }

        return $this->images($user->fresh(), 201);
    }

    /** POST /api/vendor/profile/portfolio/{index}/replace (multipart: image) */
    public function replacePortfolio(Request $request, int $index): JsonResponse
    {
        $request->validate(['image' => ImageStore::rules()]);
        $user = $request->user()->refresh(); // the latest saved images
        $list = array_values($user->portfolio ?? []);
        abort_unless(array_key_exists($index, $list), 404);

        $old = $list[$index];
        $list[$index] = ImageStore::store($request->file('image'), "providers/{$user->id}/portfolio");
        $user->forceFill(['portfolio' => $list])->save();
        ImageStore::deleteIfUnused($old);

        return $this->images($user);
    }

    /** DELETE /api/vendor/profile/portfolio/{index} */
    public function destroyPortfolio(Request $request, int $index): JsonResponse
    {
        $user = $request->user()->refresh(); // the latest saved images
        $list = array_values($user->portfolio ?? []);
        abort_unless(array_key_exists($index, $list), 404);

        $old = $list[$index];
        array_splice($list, $index, 1);
        $user->forceFill(['portfolio' => $list])->save();
        ImageStore::deleteIfUnused($old);

        return $this->images($user);
    }

    private function images(User $user, int $status = 200): JsonResponse
    {
        return response()->json(['data' => [
            'business_logo_url' => $user->business_logo_url,
            'portfolio' => $user->portfolio_urls,
        ]], $status);
    }
}
