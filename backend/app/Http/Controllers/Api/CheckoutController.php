<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Customer\BookingResource;
use App\Models\CheckoutAttempt;
use App\Models\Order;
use App\Services\Booking\CheckoutService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutController extends Controller
{
    public function __construct(private readonly CheckoutService $checkout) {}

    /**
     * POST /api/checkout — opens a Stripe page for the bag (optional cart_item_ids to pay for some lines).
     * No booking is created and the bag is unchanged until the payment succeeds.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cart_item_ids' => ['nullable', 'array', 'max:50'],
            'cart_item_ids.*' => ['integer'],
        ]);

        $event = $request->has('event') ? $this->event($request) : null;
        $result = $this->checkout->start($request->user(), $data['cart_item_ids'] ?? null, $event, $this->location($request));

        return response()->json([
            'data' => [
                'checkout_group' => $result['checkout_group'],
                'payment_url' => $result['url'],
                // What will be booked once paid (prices and times), for the confirmation screen.
                'lines' => array_map(fn ($b) => [
                    'reference' => $b['reference'], 'service' => $b['service_name'], 'event_date' => $b['event_date'],
                    'start_time' => $b['start_time'], 'end_time' => $b['end_time'], 'total' => $b['total'],
                ], $result['bookings']),
            ],
        ], 201);
    }

    /**
     * GET /api/checkout/{group}?session_id=cs_test_...
     * Called by the React app when Stripe sends the customer back: checks Stripe directly
     * (so it works even before the webhook arrives) and returns the bookings once paid.
     */
    public function show(Request $request, string $group): JsonResponse
    {
        $data = $request->validate(['session_id' => ['nullable', 'string', 'max:255']]);

        $this->checkout->reconcile($request->user(), $group, $data['session_id'] ?? null);

        $attempt = CheckoutAttempt::where('customer_id', $request->user()->id)->where('checkout_group', $group)->first();
        abort_unless($attempt, 404);

        $orders = Order::with(['item.service', 'vendor', 'payments'])
            ->where('customer_id', $request->user()->id)
            ->where('checkout_group', $group)
            ->get();

        return response()->json([
            'data' => [
                'checkout_group' => $group,
                'paid' => $attempt->status === CheckoutAttempt::STATUS_PAID,
                'bookings' => BookingResource::collection($orders),
            ],
        ]);
    }

    /**
     * POST /api/checkout/preview { event, cart_item_ids? }
     * The Checkout page: each bag line with its time and price for this event, or why it can't be booked.
     */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cart_item_ids' => ['nullable', 'array', 'max:50'],
            'cart_item_ids.*' => ['integer'],
        ]);

        return response()->json(['data' => $this->checkout->preview($request->user(), $this->event($request), $data['cart_item_ids'] ?? null)]);
    }

    /** The one event (date, time, area, address) chosen at Checkout for the bag's services. */
    private function event(Request $request): array
    {
        $today = CarbonImmutable::now(config('fiesta.timezone'))->toDateString();

        return $request->validate([
            'event' => ['required', 'array'],
            'event.event_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today],
            'event.event_time' => ['required', 'date_format:H:i'],
            'event.event_end_time' => ['nullable', 'date_format:H:i', 'after:event.event_time'], // optional
            'event.delivery_area' => ['required', 'string', 'max:150'],
            // Optional: a map location will replace the typed address later (decided 2026-12-04).
            'event.event_address' => ['nullable', 'string', 'max:500'],
        ], ['event.event_end_time.after' => __('The end time must be after the start time.')])['event'];
    }

    /**
     * The event location pinned at Checkout (2026-12-05), required for every booking so the provider can find it.
     * Limited to Jordan, where Fiesta works.
     *
     * @return array{lat: float, lng: float}
     */
    private function location(Request $request): array
    {
        $data = $request->validate([
            'location' => ['required', 'array'],
            'location.lat' => ['required', 'numeric', 'between:29,33.5'],
            'location.lng' => ['required', 'numeric', 'between:34.8,39.5'],
        ], [
            'location.required' => __('Please add the location of your event.'),
            'location.lat.between' => __('This location is outside Jordan. Please pin the place of your event.'),
            'location.lng.between' => __('This location is outside Jordan. Please pin the place of your event.'),
        ]);

        return ['lat' => round((float) $data['location']['lat'], 7), 'lng' => round((float) $data['location']['lng'], 7)];
    }
}
