<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Catalog\PackageResource;
use App\Http\Resources\Catalog\ServiceCardResource;
use App\Http\Resources\Catalog\VendorCardResource;
use App\Models\Favorite;
use App\Models\Package;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A customer's saved services, packages and providers. */
class FavoriteController extends Controller
{
    /** GET /api/me/favorites — full cards plus the ids (used to fill the hearts). */
    public function index(Request $request): JsonResponse
    {
        $favorites = $request->user()->favorites()->get();
        $serviceIds = $favorites->pluck('service_id')->filter()->values();
        $packageIds = $favorites->pluck('package_id')->filter()->values();
        $vendorIds = $favorites->pluck('vendor_id')->filter()->values();

        $services = Service::bookable()->whereIn('id', $serviceIds)
            ->with(['category', 'vendor'])->withAvg('reviews', 'rating')->withCount('reviews')->get();

        $packages = Package::curated()->whereIn('id', $packageIds)
            ->with(['eventType', 'items.service' => fn ($q) => $q->with(['category', 'vendor'])])->get();

        $vendors = User::publicVendors()->whereIn('id', $vendorIds)
            ->withCount(['services as bookable_services_count' => fn ($q) => $q->bookable()])
            ->withAvg('providerReviews', 'rating')
            ->get();

        return response()->json([
            'data' => [
                'services' => ServiceCardResource::collection($services),
                'packages' => PackageResource::collection($packages),
                'vendors' => VendorCardResource::collection($vendors),
            ],
            'meta' => ['service_ids' => $serviceIds, 'package_ids' => $packageIds, 'vendor_ids' => $vendorIds],
        ]);
    }

    /** POST /api/me/favorites/toggle { type: service|package|vendor, id } */
    public function toggle(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:service,package,vendor'],
            'id' => ['required', 'integer'],
        ]);

        $column = $data['type'].'_id';
        $exists = match ($data['type']) {
            'service' => Service::bookable()->whereKey($data['id'])->exists(),
            'package' => Package::curated()->whereKey($data['id'])->exists(),
            'vendor' => User::publicVendors()->whereKey($data['id'])->exists(),
        };
        abort_unless($exists, 404);

        $user = $request->user();
        $favorite = Favorite::withTrashed()->where('user_id', $user->id)->where($column, $data['id'])->first();

        if ($favorite && ! $favorite->trashed()) {
            $favorite->forceDelete();
            $favorited = false;
        } else {
            $favorite?->forceDelete();
            Favorite::create(['user_id' => $user->id, $column => $data['id']]);
            $favorited = true;
        }

        return response()->json(['data' => ['favorited' => $favorited, 'count' => $user->favorites()->count()]]);
    }
}
