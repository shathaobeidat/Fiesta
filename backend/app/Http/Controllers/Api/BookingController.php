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
    /** GET /api/me/bookings?filter=upcoming|completed|awaiting_payment */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate(['filter' => ['nullable', 'in:all,upcoming,completed,awaiting_payment']]);

        $orders = Order::with(['item.service', 'vendor'])
            ->where('customer_id', $request->user()->id)
            ->when(($data['filter'] ?? 'all') === 'upcoming', fn ($q) => $q->whereIn('status', ['confirmed', 'preparing', 'ready', 'in_progress']))
            ->when(($data['filter'] ?? 'all') === 'completed', fn ($q) => $q->where('status', 'completed'))
            ->when(($data['filter'] ?? 'all') === 'awaiting_payment', fn ($q) => $q
                ->whereIn('status', ['pending_payment', 'expired'])
                ->whereIn('payment_status', ['pending', 'failed']))
            ->latest()
            ->paginate(10);

        return BookingResource::collection($orders);
    }

    /** GET /api/me/bookings/{id} */
    public function show(Request $request, int $id): BookingResource
    {
        $order = Order::with(['item.service', 'vendor', 'paymentAttempts'])
            ->where('customer_id', $request->user()->id)
            ->findOrFail($id);

        return new BookingResource($order);
    }
}
