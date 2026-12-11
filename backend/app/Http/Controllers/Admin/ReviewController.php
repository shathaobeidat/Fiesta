<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewResource;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Review moderation. "Hide" is a soft delete: the review disappears from the
 * marketplace but the record (and its link to the purchase) is preserved and
 * can be restored.
 */
class ReviewController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'visibility' => ['nullable', 'in:visible,hidden,all'],
        ] + $this->dateRangeRules());

        $query = Review::query()->with(['customer', 'service.vendor', 'orderItem.order']);

        match ($request->query('visibility', 'visible')) {
            'hidden' => $query->onlyTrashed(),
            'all' => $query->withTrashed(),
            default => null,
        };

        if ($request->filled('search')) {
            $term = $this->likeTerm($request->query('search'));
            $query->where(function ($q) use ($term) {
                $q->whereHas('customer', fn ($c) => $c->where('name', 'like', $term))
                    ->orWhereHas('service', fn ($s) => $s->where('name', 'like', $term));
            });
        }

        if ($request->filled('rating')) {
            $query->where('rating', $request->integer('rating'));
        }

        $this->applyDateRange($query, $request, 'created_at');

        return ReviewResource::collection(
            $query->latest()->paginate($this->perPage($request))->withQueryString()
        );
    }

    /** GET /api/admin/reviews/{id} — one review (hidden ones included) for its full page. */
    public function show(int $id): ReviewResource
    {
        return new ReviewResource(Review::withTrashed()->with(['customer', 'service.vendor', 'orderItem.order'])->findOrFail($id));
    }

    public function destroy(Review $review): JsonResponse
    {
        $review->delete();

        return response()->json(['message' => 'Review hidden. It is kept in the records and can be restored.']);
    }

    public function restore(Review $review): JsonResponse
    {
        abort_unless($review->trashed(), 422, 'This review is already visible.');

        $review->restore();

        return response()->json([
            'message' => 'Review restored.',
            'data' => new ReviewResource($review->load(['customer', 'service.vendor', 'orderItem.order'])),
        ]);
    }
}
