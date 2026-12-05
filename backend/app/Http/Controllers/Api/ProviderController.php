<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Catalog\ServiceCardResource;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * A provider's public profile (used from the AI Planner and service pages):
 * business information, location, rating, latest genuine reviews, portfolio and services.
 * Never exposes email, phone, booking limits or money.
 */
class ProviderController extends Controller
{
    /** GET /api/providers/{id} */
    public function show(int $id): JsonResponse
    {
        $provider = User::publicVendors()
            ->withAvg('providerReviews', 'rating')
            ->withCount('providerReviews')
            ->findOrFail($id);

        $services = Service::bookable()->where('vendor_id', $provider->id)
            ->with(['category', 'vendor'])->withAvg('reviews', 'rating')->withCount('reviews')
            ->orderBy('id')->get();

        $reviews = Review::query()
            ->whereHas('service', fn ($q) => $q->where('vendor_id', $provider->id))
            ->with(['customer:id,name', 'service:id,name,name_ar'])
            ->latest()
            ->limit(6)
            ->get();

        return response()->json(['data' => [
            'id' => $provider->id,
            'name' => $provider->business_name,
            'name_ar' => $provider->business_name_ar,
            'description' => $provider->business_description,
            'description_ar' => $provider->business_description_ar,
            'logo' => $provider->business_logo_url,
            'city' => $provider->business_city,
            'address' => $provider->business_address,
            'areas' => array_map(fn ($z) => ['area' => $z['area'], 'area_ar' => $z['area_ar'] ?? null], $provider->delivery_zones ?? []),
            'rating' => $provider->provider_reviews_avg_rating !== null ? round((float) $provider->provider_reviews_avg_rating, 1) : null,
            'reviews_count' => (int) $provider->provider_reviews_count,
            'portfolio' => array_values($provider->portfolio ?? []),
            'reviews' => $reviews->map(fn (Review $r) => [
                'id' => $r->id,
                'rating' => $r->rating,
                'comment' => $r->comment,
                // First name only: reviews are public.
                'customer' => strtok((string) $r->customer?->name, ' ') ?: null,
                'service' => $r->service ? ['id' => $r->service->id, 'name' => $r->service->name, 'name_ar' => $r->service->name_ar] : null,
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values(),
            'services' => ServiceCardResource::collection($services)->resolve(),
        ]]);
    }
}
