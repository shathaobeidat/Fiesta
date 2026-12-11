<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * GET / PATCH /api/vendor/profile — the provider's public business profile.
 *
 * Only business fields can be written here (an allowlist). Account approval, role, active
 * status, commission, payouts and booking limits stay with their own workflows. The logo and
 * portfolio are uploaded files, managed by ProfileImageController (links are not accepted).
 *
 * The same fields feed the public provider page (GET /api/providers/{id}), the service page
 * and the AI Planner's provider drawer.
 */
class ProfileController extends Controller
{
    private const FIELDS = [
        'business_name', 'business_name_ar', 'business_description', 'business_description_ar',
        'business_city', 'business_address', 'delivery_zones',
    ];

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present($request->user())]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'business_name' => ['sometimes', 'required', 'string', 'max:255'],
            'business_name_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'business_description' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'business_description_ar' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'business_city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'business_address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'delivery_zones' => ['sometimes', 'array', 'max:40'],
            'delivery_zones.*.area' => ['required', 'string', 'max:100'],
            'delivery_zones.*.area_ar' => ['nullable', 'string', 'max:100'],
            'delivery_zones.*.fee' => ['required', 'numeric', 'min:0', 'max:500', 'decimal:0,3'],
        ]);

        if (isset($data['delivery_zones'])) {
            $zones = collect($data['delivery_zones'])->map(fn ($z) => [
                'area' => trim($z['area']),
                'area_ar' => trim((string) ($z['area_ar'] ?? '')) ?: null,
                'fee' => round((float) $z['fee'], 3),
            ]);
            // Customers choose an area by its name, so each name appears once.
            if ($zones->pluck('area')->map(fn ($a) => mb_strtolower($a))->duplicates()->isNotEmpty()) {
                throw ValidationException::withMessages(['delivery_zones' => __('Each delivery area can be listed only once.')]);
            }
            $data['delivery_zones'] = $zones->values()->all();
        }

        $user = $request->user();
        $user->fill(array_intersect_key($data, array_flip(self::FIELDS)))->save();

        return response()->json(['data' => $this->present($user->fresh())]);
    }

    private function present(User $user): array
    {
        $user->loadAvg('providerReviews', 'rating')->loadCount('providerReviews');
        // Published reviews only (hidden ones are soft-deleted by the moderation workflow).
        $reviews = Review::query()
            ->whereHas('service', fn ($q) => $q->where('vendor_id', $user->id))
            ->with(['customer:id,name', 'service:id,name,name_ar'])
            ->latest()->limit(10)->get();

        return [
            'business_name' => $user->business_name,
            'business_name_ar' => $user->business_name_ar,
            'business_description' => $user->business_description,
            'business_description_ar' => $user->business_description_ar,
            'business_logo_url' => $user->business_logo_url,
            'portfolio' => $user->portfolio_urls,
            'business_city' => $user->business_city,
            'business_address' => $user->business_address,
            'delivery_zones' => array_values($user->delivery_zones ?? []),
            // Read-only account facts shown for context.
            'account' => ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone],
            'public' => ['id' => $user->id, 'listed' => $user->is_active && $user->vendor_approval_status === 'approved'],
            'rating' => $user->provider_reviews_avg_rating !== null ? round((float) $user->provider_reviews_avg_rating, 1) : null,
            'reviews_count' => (int) $user->provider_reviews_count,
            'reviews' => $reviews->map(fn (Review $r) => [
                'id' => $r->id,
                'rating' => $r->rating,
                'comment' => $r->comment,
                'customer' => strtok((string) $r->customer?->name, ' ') ?: null,
                'service' => $r->service ? ['id' => $r->service->id, 'name' => $r->service->name, 'name_ar' => $r->service->name_ar] : null,
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values(),
        ];
    }
}
