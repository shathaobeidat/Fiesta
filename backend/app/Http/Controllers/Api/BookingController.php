<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Customer\BookingResource;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** My Purchases: a customer only ever sees their own bookings. */
class BookingController extends Controller
{
    /**
     * GET /api/me/bookings?filter=upcoming|completed|cancelled (lifecycle approved 2026-12-11)
     *
     * Every booking here is paid; unpaid lines stay in the bag.
     *  upcoming  → still to happen: active (Upcoming), prepare (Preparing), ready (soonest event first)
     *  completed → delivered (latest event first)
     *  cancelled → cancelled, with their refund (latest event first)
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate(['filter' => ['nullable', 'in:upcoming,completed,cancelled']]);
        $filter = $data['filter'] ?? 'upcoming';
        $upcoming = $filter === 'upcoming';
        $statuses = ['upcoming' => Order::CANCELLABLE_STAGES, 'completed' => [Order::STATUS_DELIVERED], 'cancelled' => [Order::STATUS_CANCELLED]][$filter];

        $orders = Order::with(['item.service', 'vendor'])
            ->where('orders.customer_id', $request->user()->id)
            ->whereIn('orders.status', $statuses)
            ->join('order_items', fn ($j) => $j->on('order_items.order_id', '=', 'orders.id')->whereNull('order_items.deleted_at'))
            ->select('orders.*')
            ->orderBy('order_items.event_date', $upcoming ? 'asc' : 'desc')
            ->orderBy('order_items.start_time', $upcoming ? 'asc' : 'desc')
            ->orderBy('orders.id', $upcoming ? 'asc' : 'desc')
            ->paginate(10);

        return BookingResource::collection($orders);
    }

    /** GET /api/me/bookings/{id} */
    public function show(Request $request, int $id): BookingResource
    {
        $order = Order::with(['item.service', 'vendor', 'payments'])
            ->where('customer_id', $request->user()->id)
            ->findOrFail($id);

        return new BookingResource($order);
    }
}
