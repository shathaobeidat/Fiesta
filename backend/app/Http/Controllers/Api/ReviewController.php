<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Customer reviews (approved spec): only after the booking is Completed, one review per booking,
 * 1–5 stars, comment optional. The Review model checks the same rules again before saving.
 */
class ReviewController extends Controller
{
    /**
     * GET /api/me/services/{id}/review — can this customer review the service now?
     * Returns the delivered or cancelled, not-yet-reviewed booking to attach the review to (or null).
     */
    public function eligibility(Request $request, int $serviceId): JsonResponse
    {
        $order = $this->reviewableOrders($request)
            ->whereHas('item', fn ($q) => $q->where('service_id', $serviceId))
            ->latest('id')
            ->first();

        return response()->json(['data' => ['booking_id' => $order?->id]]);
    }

    /** POST /api/me/bookings/{id}/review { rating: 1-5, comment? } */
    public function store(Request $request, int $bookingId): JsonResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $order = Order::with('item')->where('customer_id', $request->user()->id)->findOrFail($bookingId);

        if (! in_array($order->status, Order::REVIEWABLE_STAGES, true)) {
            throw ValidationException::withMessages(['booking' => __('You can review a service once your booking is delivered or cancelled.')]);
        }
        if (! $order->item || Review::where('order_item_id', $order->item->id)->exists()) {
            throw ValidationException::withMessages(['booking' => __('You have already reviewed this booking.')]);
        }

        $comment = isset($data['comment']) ? trim(strip_tags($data['comment'])) : null;
        $review = Review::create([
            'order_item_id' => $order->item->id,
            'customer_id' => $request->user()->id,
            'service_id' => $order->item->service_id,
            'rating' => $data['rating'],
            'comment' => $comment !== '' ? $comment : null,
        ]);

        return response()->json([
            'message' => 'Thank you for your review.',
            'data' => [
                'id' => $review->id,
                'rating' => $review->rating,
                'comment' => $review->comment,
                'customer' => strtok((string) $request->user()->name, ' '),
                'created_at' => $review->created_at?->toDateString(),
            ],
        ], 201);
    }

    private function reviewableOrders(Request $request)
    {
        return Order::where('customer_id', $request->user()->id)
            ->whereIn('status', Order::REVIEWABLE_STAGES)
            ->whereHas('item', fn ($q) => $q->whereDoesntHave('review'));
    }
}
