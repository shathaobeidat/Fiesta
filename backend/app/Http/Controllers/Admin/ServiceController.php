<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin Services page (2026-12-05): read-only monitoring of every provider's services.
 * Providers own their services; the admin controls visibility through the provider account
 * (approve / disable) and the category (activate / deactivate), which this list reflects.
 */
class ServiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'],
            'vendor_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,inactive,bookable'],
        ]);

        $query = Service::query()
            ->with(['vendor:id,name,business_name,is_active,vendor_approval_status', 'category:id,name,is_active'])
            ->withCount(['orderItems as bookings_count', 'reviews'])
            ->withAvg('reviews', 'rating');

        if ($request->filled('search')) {
            $term = $this->likeTerm($request->query('search'));
            $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('name_ar', 'like', $term)
                ->orWhereHas('vendor', fn ($v) => $v->where('business_name', 'like', $term)));
        }
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->query('category_id'));
        }
        if ($request->filled('vendor_id')) {
            $query->where('vendor_id', $request->query('vendor_id'));
        }
        match ($request->query('status')) {
            'active' => $query->where('is_active', true),
            'inactive' => $query->where('is_active', false),
            'bookable' => $query->bookable(),
            default => null,
        };

        $page = $query->latest()->paginate($this->perPage($request))->withQueryString();
        $bookable = Service::bookable()->whereIn('id', $page->pluck('id'))->pluck('id')->flip();

        return response()->json([
            'data' => $page->getCollection()->map(fn (Service $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'name_ar' => $s->name_ar,
                'image' => $s->images[0] ?? null,
                'price' => (string) $s->price,
                'pricing_method' => $s->pricing_method,
                'pricing_unit' => $s->pricing_unit,
                'is_active' => (bool) $s->is_active,
                // Customers can book it: service, category and provider are all active (and the provider approved).
                'is_bookable' => $bookable->has($s->id),
                'category' => $s->category ? ['id' => $s->category->id, 'name' => $s->category->name, 'is_active' => (bool) $s->category->is_active] : null,
                'vendor' => $s->vendor ? ['id' => $s->vendor->id, 'name' => $s->vendor->business_name ?: $s->vendor->name] : null,
                'bookings_count' => $s->bookings_count,
                'reviews_count' => $s->reviews_count,
                'rating' => $s->reviews_avg_rating !== null ? round((float) $s->reviews_avg_rating, 1) : null,
                'created_at' => $s->created_at?->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ],
        ]);
    }
}
