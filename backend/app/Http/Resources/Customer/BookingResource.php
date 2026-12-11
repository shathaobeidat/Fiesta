<?php

namespace App\Http\Resources\Customer;

use App\Models\Order;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One service booking as the customer sees it (My Purchases). Commission is internal and never shown. */
class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $item = $this->item;
        $money = fn ($v) => Money::format(Money::toFils($v));
        $refund = $this->payment_status === 'refunded' || $this->status === Order::STATUS_CANCELLED
            ? $this->transactions()->where('type', 'refund')->latest('id')->first()
            : null;

        return [
            'id' => $this->id,
            'reference' => $this->order_reference,
            'checkout_group' => $this->checkout_group,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'service' => $item ? [
                'id' => $item->service_id,
                'name' => $item->service_name_snapshot,
                'name_ar' => $item->service?->name_ar,
                'image' => $item->service?->image_urls[0] ?? null,
                'pricing_method' => $item->pricing_method_snapshot,
            ] : null,
            // Set when this booking came from a package (its bookings share the checkout group and package id).
            'package' => $item?->package_id ? [
                'id' => $item->package_id,
                'name' => $item->package?->name,
                'name_ar' => $item->package?->name_ar,
                'image_url' => $item->package?->image_url,
            ] : null,
            'provider' => $this->whenLoaded('vendor', fn () => [
                'id' => $this->vendor->id,
                'name' => $this->vendor->business_name,
                'name_ar' => $this->vendor->business_name_ar,
                'phone' => $this->isPaid() ? $this->vendor->phone : null,
            ]),
            'event_date' => $item?->event_date?->toDateString(),
            'start_time' => $item ? substr((string) $item->start_time, 0, 5) : null,
            'end_time' => $item ? substr((string) $item->end_time, 0, 5) : null,
            'quantity' => $item?->quantity,
            'guest_count' => $item?->guest_count,
            'options' => $item?->options_snapshot ?? [],
            'event_address' => $this->event_address,
            'event_end_time' => $this->event_end_time ? substr((string) $this->event_end_time, 0, 5) : null,
            'location' => $this->location_lat !== null ? [
                'lat' => (float) $this->location_lat,
                'lng' => (float) $this->location_lng,
                'map_url' => sprintf('https://www.google.com/maps?q=%s,%s', $this->location_lat, $this->location_lng),
            ] : null,
            'delivery_area' => $this->delivery_area,
            'notes' => $this->notes,
            'price' => [
                'unit_price' => $item ? $money($item->unit_price_snapshot) : null,
                'base_amount' => $item ? $money($item->total_price_snapshot) : null,
                'subtotal' => $money($this->subtotal),
                'original_amount' => $money($this->subtotal),
                'discount' => $money($this->discount_amount),
                'delivery_fee' => $money($this->delivery_fee),
                'total' => $money($this->total_amount),
                'currency' => config('fiesta.currency'),
            ],
            'paid_at' => $this->paid_at?->toIso8601String(),
            // Set when the booking was cancelled (by the provider, or because its time was taken before the payment completed).
            'cancellation' => $this->status === Order::STATUS_CANCELLED ? [
                'at' => $this->cancelled_at?->toIso8601String(),
                'reason' => $this->cancellation_reason,
            ] : null,
            // Set when the money was returned: the slot was taken before the payment completed, or the booking was cancelled.
            'refund' => $refund ? [
                'amount' => $money($refund->amount),
                'status' => $refund->status === 'paid' ? 'refunded' : 'processing',
                'reason' => $refund->failure_reason,
            ] : null,
            'timeline' => $this->timeline(),
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn ($p) => [
                'status' => $p->status,
                'amount' => $money($p->amount),
                'at' => $p->paid_at?->toIso8601String(),
            ])->values()),
            'can_review' => in_array($this->status, Order::REVIEWABLE_STAGES, true) && $item && ! $item->review()->exists(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
