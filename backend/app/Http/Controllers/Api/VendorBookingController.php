<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Services\Booking\CancellationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Vendor dashboard (2026-12-05, minimal version): the provider sees their paid bookings,
 * moves each one forward one stage at a time (Preparing → Ready → In progress → Completed)
 * and can cancel one that has not started (the customer always gets a full refund).
 * Unpaid bookings are never shown: they reserve nothing and may never be paid.
 */
class VendorBookingController extends Controller
{
    /** The next stage for each stage; a booking only moves forward, one step at a time. */
    private const NEXT = [
        Order::STATUS_CONFIRMED => Order::STATUS_PREPARING,
        Order::STATUS_PREPARING => Order::STATUS_READY,
        Order::STATUS_READY => Order::STATUS_IN_PROGRESS,
        Order::STATUS_IN_PROGRESS => Order::STATUS_COMPLETED,
    ];

    /** GET /api/vendor/bookings?view=active|completed|cancelled */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['view' => ['nullable', 'in:active,completed,cancelled']]);
        $view = $data['view'] ?? 'active';
        $vendor = $request->user();

        $base = Order::where('vendor_id', $vendor->id)->where(fn ($q) => $q->where('payment_status', 'paid')->orWhere('status', Order::STATUS_CANCELLED));
        $statuses = [
            'active' => [Order::STATUS_CONFIRMED, Order::STATUS_PREPARING, Order::STATUS_READY, Order::STATUS_IN_PROGRESS],
            'completed' => [Order::STATUS_COMPLETED],
            'cancelled' => [Order::STATUS_CANCELLED],
        ];

        $bookings = (clone $base)->whereIn('status', $statuses[$view])
            ->with(['item', 'customer'])
            ->get()
            ->sortBy(fn (Order $o) => $o->item?->event_date?->toDateString().' '.$o->item?->start_time, SORT_STRING, $view !== 'active')
            ->values();

        return response()->json([
            'data' => $bookings->map(fn (Order $o) => $this->present($o)),
            'meta' => [
                'counts' => collect($statuses)->map(fn ($s) => (clone $base)->whereIn('status', $s)->count()),
                'earnings' => [
                    'pending' => $this->earnings($vendor->id, 'pending'),
                    'available' => $this->earnings($vendor->id, 'available'),
                ],
            ],
        ]);
    }

    /** PATCH /api/vendor/bookings/{id}/status { status } — the next stage only. */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:'.implode(',', self::NEXT)]]);

        $order = DB::transaction(function () use ($request, $id, $data) {
            $order = Order::with('item')->where('vendor_id', $request->user()->id)->lockForUpdate()->findOrFail($id);

            if ($order->payment_status !== 'paid' || (self::NEXT[$order->status] ?? null) !== $data['status']) {
                throw ValidationException::withMessages(['status' => __('This booking cannot move to that stage now.')]);
            }
            // The service starts and ends on the event day, never earlier.
            $today = CarbonImmutable::now(config('fiesta.timezone'))->toDateString();
            if (in_array($data['status'], [Order::STATUS_IN_PROGRESS, Order::STATUS_COMPLETED], true) && $order->item->event_date->toDateString() > $today) {
                throw ValidationException::withMessages(['status' => __('This can only be done on the day of the event.')]);
            }

            $order->forceFill(['status' => $data['status'], Order::STAGE_TIMESTAMPS[$data['status']] => now()])->save();

            // Completed: the provider's earning and Fiesta's commission become available (same as the automatic completion).
            if ($data['status'] === Order::STATUS_COMPLETED) {
                $order->transactions()
                    ->whereIn('type', [FinancialTransaction::TYPE_PLATFORM_COMMISSION, FinancialTransaction::TYPE_VENDOR_EARNING])
                    ->where('status', 'pending')
                    ->update(['status' => 'available', 'updated_at' => now()]);
            }

            return $order;
        });

        return response()->json(['data' => $this->present($order->load(['item', 'customer']))]);
    }

    /** POST /api/vendor/bookings/{id}/cancel { reason } — full refund to the customer. */
    public function cancel(Request $request, int $id, CancellationService $cancellations): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $order = Order::where('vendor_id', $request->user()->id)->findOrFail($id);

        $order = $cancellations->cancel($order, $request->user(), $data['reason']);

        return response()->json(['data' => $this->present($order->load(['item', 'customer']))]);
    }

    private function present(Order $o): array
    {
        $item = $o->item;
        $time = fn ($t) => $t ? substr((string) $t, 0, 5) : null;
        $earning = FinancialTransaction::where('order_id', $o->id)->where('type', FinancialTransaction::TYPE_VENDOR_EARNING)->value('amount');

        return [
            'id' => $o->id,
            'reference' => $o->order_reference,
            'status' => $o->status,
            'next_status' => $o->payment_status === 'paid' ? (self::NEXT[$o->status] ?? null) : null,
            'can_cancel' => $o->payment_status === 'paid' && in_array($o->status, Order::CANCELLABLE_STAGES, true),
            'service' => $item?->service_name_snapshot,
            'options' => collect($item?->options_snapshot ?? [])->pluck('name')->filter()->values(),
            'quantity' => $item?->quantity,
            'guest_count' => $item?->guest_count,
            'event_date' => $item?->event_date?->toDateString(),
            'start_time' => $time($item?->start_time),
            'end_time' => $time($item?->end_time),
            'event_end_time' => $time($o->event_end_time),
            'delivery_area' => $o->delivery_area,
            'event_address' => $o->event_address,
            'map_url' => $o->location_lat !== null ? sprintf('https://www.google.com/maps/search/?api=1&query=%s,%s', (float) $o->location_lat, (float) $o->location_lng) : null,
            'notes' => $o->notes,
            // The customer's contact is shared with the provider only for a paid booking.
            'customer' => ['name' => $o->customer?->name, 'phone' => $o->payment_status === 'paid' ? $o->customer?->phone : null],
            'total' => (string) $o->total_amount,
            'earning' => $earning !== null ? (string) $earning : null,
            'cancellation_reason' => $o->cancellation_reason,
        ];
    }

    private function earnings(int $vendorId, string $status): string
    {
        return number_format((float) FinancialTransaction::where('vendor_id', $vendorId)
            ->where('type', FinancialTransaction::TYPE_VENDOR_EARNING)->where('status', $status)->sum('amount'), 3, '.', '');
    }
}
