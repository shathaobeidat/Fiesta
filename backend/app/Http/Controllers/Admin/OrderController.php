<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Read-only order monitoring. The list shows main checkouts (one row per payment);
 * the detail view breaks a checkout down into its vendor suborders and service lines.
 * There are no edit or cancel actions: paid orders cannot be changed.
 */
class OrderController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'payment_status' => ['nullable', 'in:'.implode(',', Order::PAYMENT_STATUSES)],
            'fulfillment_status' => ['nullable', 'in:'.implode(',', Order::FULFILLMENT_STAGES)],
        ] + $this->dateRangeRules());

        $query = Order::with(['customer', 'vendor', 'item']);

        if ($request->filled('search')) {
            $term = $this->likeTerm($request->query('search'));
            $query->where(function ($q) use ($term) {
                $q->where('order_reference', 'like', $term)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $term)->orWhere('email', 'like', $term))
                    ->orWhereHas('vendor', fn ($v) => $v->where('business_name', 'like', $term)->orWhere('name', 'like', $term))
                    ->orWhereHas('item', fn ($i) => $i->where('service_name_snapshot', 'like', $term));
            });
        }

        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->query('payment_status'));
        }

        // Overall fulfillment = least advanced vendor suborder. So "ready" means:
        // at least one suborder is ready and none is still at an earlier stage.
        if ($request->filled('fulfillment_status')) {
            $stage = $request->query('fulfillment_status');
            $query->where('payment_status', 'paid')->where('status', $stage);
        }

        $this->applyDateRange($query, $request, 'created_at');

        return OrderResource::collection(
            $query->latest()->paginate($this->perPage($request))->withQueryString()
        );
    }

    public function show(Order $order): JsonResponse
    {
        // One order = one booking. The drawer shows it as a checkout with a single provider part,
        // plus the other bookings paid in the same checkout (same checkout_group).
        $order->load(['customer', 'vendor', 'item.service.category', 'payments' => fn ($q) => $q->latest()]);
        $group = Order::with(['vendor', 'item.service.category'])
            ->where('checkout_group', $order->checkout_group)
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => [
                'order' => new OrderResource($order),
                'customer' => [
                    'id' => $order->customer?->id,
                    'name' => $order->customer?->name,
                    'email' => $order->customer?->email,
                    'phone' => $order->customer?->phone,
                ],
                'payments' => $order->payments->map(fn ($t) => [
                    'id' => $t->id,
                    'amount' => (string) $t->amount,
                    'status' => $t->status,
                    'method' => $t->payment_method,
                    'reference' => $t->transaction_reference,
                    'paid_at' => $t->paid_at?->toIso8601String(),
                ]),
                'suborders' => $group->where('id', $order->id)->map(fn (Order $booking) => [
                    'id' => $booking->id,
                    'reference' => $booking->order_reference,
                    'vendor' => [
                        'id' => $booking->vendor?->id,
                        'business_name' => $booking->vendor?->business_name,
                        'name' => $booking->vendor?->name,
                    ],
                    'total_amount' => (string) $booking->total_amount,
                    'status' => $booking->status,
                    'items' => $booking->item ? [[
                        'id' => $booking->item->id,
                        'service_name' => $booking->item->service_name_snapshot,
                        'category' => $booking->item->service?->category?->name,
                        'quantity' => $booking->item->quantity,
                        'pricing_method' => $booking->item->pricing_method_snapshot, // duration = quantity is hours
                        'event_date' => $booking->item->event_date?->toDateString(),
                        'unit_price' => (string) $booking->item->unit_price_snapshot,
                        'total_price' => (string) $booking->total_amount,
                        'status' => $booking->status,
                    ]] : [],
                ])->values(),
                'event' => [
                    'area' => $order->delivery_area,
                    'address' => $order->event_address,
                    'end_time' => $order->event_end_time ? substr((string) $order->event_end_time, 0, 5) : null,
                    'map_url' => $order->location_lat !== null ? sprintf('https://www.google.com/maps/search/?api=1&query=%s,%s', (float) $order->location_lat, (float) $order->location_lng) : null,
                ],
                'same_checkout' => $group->where('id', '!=', $order->id)->map(fn (Order $other) => [
                    'id' => $other->id,
                    'reference' => $other->order_reference,
                    'service_name' => $other->item?->service_name_snapshot,
                    'vendor' => $other->vendor?->business_name ?? $other->vendor?->name,
                    'total_amount' => (string) $other->total_amount,
                ])->values(),
            ],
        ]);
    }
}
