<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Catalog\CategoryResource;
use App\Http\Resources\Catalog\EventTypeResource;
use App\Models\Category;
use App\Models\EventType;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Public lists used for navigation and filters. */
class CatalogController extends Controller
{
    /** GET /api/categories — active categories with the number of bookable services. */
    public function categories(): AnonymousResourceCollection
    {
        $categories = Category::where('is_active', true)
            ->withCount(['services' => fn ($q) => $q->bookable()])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return CategoryResource::collection($categories);
    }

    /**
     * GET /api/reviews/latest — for the home page. Only genuine reviews exist
     * (the Review model accepts them only from completed bookings), so nothing is invented.
     */
    public function latestReviews(): JsonResponse
    {
        $reviews = Review::with(['customer', 'service'])
            ->whereHas('service', fn ($q) => $q->bookable())
            ->latest()
            ->limit(6)
            ->get()
            ->map(fn (Review $r) => [
                'id' => $r->id,
                'rating' => $r->rating,
                'comment' => $r->comment,
                'customer' => $r->customer ? strtok($r->customer->name, ' ') : null,
                'service' => ['id' => $r->service_id, 'name' => $r->service?->name, 'name_ar' => $r->service?->name_ar],
                'created_at' => $r->created_at?->toDateString(),
            ]);

        return response()->json(['data' => $reviews]);
    }

    /** GET /api/event-types */
    public function eventTypes(): AnonymousResourceCollection
    {
        return EventTypeResource::collection(EventType::where('is_active', true)->orderBy('id')->get());
    }
}
