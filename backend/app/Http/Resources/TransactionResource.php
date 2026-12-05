<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'amount' => (string) $this->amount,
            'status' => $this->status,
            'payment_method' => $this->payment_method,
            'reference' => $this->transaction_reference,
            'order' => $this->order ? [
                'id' => $this->order->id,
                'reference' => $this->order->order_reference,
                // One order = one booking; the admin opens it directly.
                'checkout_id' => $this->order->id,
                'customer' => $this->order->customer?->name,
                'service' => $this->order->item?->service_name_snapshot,
            ] : null,
            'vendor' => $this->vendor ? [
                'id' => $this->vendor->id,
                'business_name' => $this->vendor->business_name,
                'name' => $this->vendor->name,
            ] : null,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
