<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One booking (one service from one provider) as shown in the admin order lists.
 * The admin UI's "vendor count" is therefore always 1.
 */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->order_reference,
            'customer' => $this->whenLoaded('customer', fn () => [
                'id' => $this->customer?->id,
                'name' => $this->customer?->name,
                'email' => $this->customer?->email,
            ]),
            'total_amount' => (string) $this->total_amount,
            'order_status' => $this->status,
            'payment_status' => $this->payment_status,
            'fulfillment_status' => $this->payment_status === 'paid' && in_array($this->status, \App\Models\Order::FULFILLMENT_STAGES, true) ? $this->status : null,
            'vendor_count' => 1,
            'vendor' => $this->whenLoaded('vendor', fn () => $this->vendor?->business_name ?? $this->vendor?->name),
            'service_name' => $this->whenLoaded('item', fn () => $this->item?->service_name_snapshot),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
