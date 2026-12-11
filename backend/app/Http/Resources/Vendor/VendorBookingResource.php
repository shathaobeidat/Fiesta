<?php

namespace App\Http\Resources\Vendor;

use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One booking as its provider sees it (list, detail and overview share this shape).
 * Expects the order with item, customer, vendorEarning and refunds loaded (no query per row).
 *
 * Next action: bookings move forward one stage at a time (Prepare → Ready → Delivered).
 * "Mark as delivered" is allowed only on or after the event day (Amman time); next_action.available
 * says whether the server would accept it now, and available_from when it would.
 *
 * @mixin Order
 */
class VendorBookingResource extends JsonResource
{
    /** The next stage for each stage. */
    public const NEXT = [
        Order::STATUS_ACTIVE => Order::STATUS_PREPARE,
        Order::STATUS_PREPARE => Order::STATUS_READY,
        Order::STATUS_READY => Order::STATUS_DELIVERED,
    ];

    /** Stages that can only be reached on or after the event day. */
    public const EVENT_DAY_STAGES = [Order::STATUS_DELIVERED];

    private bool $detail = false;

    public function detailed(): static
    {
        $this->detail = true;

        return $this;
    }

    /** The next stage and whether it can be chosen now. */
    public static function nextAction(Order $order): ?array
    {
        $next = $order->payment_status === 'paid' ? (self::NEXT[$order->status] ?? null) : null;
        if ($next === null) {
            return null;
        }
        $eventDate = $order->item?->event_date?->toDateString();
        $needsEventDay = in_array($next, self::EVENT_DAY_STAGES, true);
        $today = CarbonImmutable::now(config('fiesta.timezone'))->toDateString();
        $available = ! $needsEventDay || ($eventDate !== null && $eventDate <= $today);

        return [
            'status' => $next,
            'available' => $available,
            'available_from' => $needsEventDay ? $eventDate : null,
            'reason' => $available ? null : 'event_day',
        ];
    }

    public function toArray(Request $request): array
    {
        /** @var Order $o */
        $o = $this->resource;
        $item = $o->item;
        $time = fn ($t) => $t ? substr((string) $t, 0, 5) : null;
        $next = self::nextAction($o);
        $refund = $o->relationLoaded('refunds') ? $o->refunds->sortByDesc('id')->first() : null;

        $data = [
            'id' => $o->id,
            'reference' => $o->order_reference,
            'status' => $o->status,
            'payment_status' => $o->payment_status,
            // Kept for existing callers; next_action adds whether it can be done now.
            'next_status' => $next['status'] ?? null,
            'next_action' => $next,
            'can_cancel' => $o->payment_status === 'paid' && in_array($o->status, Order::CANCELLABLE_STAGES, true),
            'service' => $item?->service_name_snapshot,
            'service_id' => $item?->service_id,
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
            // The customer's contact is shared with the provider only while the booking is paid.
            'customer' => ['name' => $o->customer?->name, 'phone' => $o->payment_status === 'paid' ? $o->customer?->phone : null],
            'total' => (string) $o->total_amount,
            'earning' => $o->vendorEarning ? (string) $o->vendorEarning->amount : null,
            'earning_status' => $o->vendorEarning?->status,
            'cancellation_reason' => $o->cancellation_reason,
            // After a cancellation: "pending" until Stripe confirms the refund, then "refunded".
            'refund_status' => $refund ? ($refund->status === 'paid' ? 'refunded' : $refund->status) : null,
        ];

        if ($this->detail) {
            $data += [
                'pricing_method' => $item?->pricing_method_snapshot,
                'unit_price' => $item ? (string) $item->unit_price_snapshot : null,
                'service_total' => $item ? (string) $item->total_price_snapshot : null,
                'option_lines' => collect($item?->options_snapshot ?? [])->map(fn ($opt) => [
                    'name' => $opt['name'] ?? null,
                    'name_ar' => $opt['name_ar'] ?? null,
                    'price' => isset($opt['price']) ? number_format((float) $opt['price'], 3, '.', '') : null,
                ])->values(),
                'delivery_fee' => (string) $o->delivery_fee,
                'paid_at' => $o->paid_at?->toIso8601String(),
                'cancelled_at' => $o->cancelled_at?->toIso8601String(),
                'timeline' => $o->timeline(),
            ];
        }

        return $data;
    }
}
