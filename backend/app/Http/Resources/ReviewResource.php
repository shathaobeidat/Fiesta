<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rating' => (int) $this->rating,
            'comment' => $this->comment,
            'customer' => [
                'id' => $this->customer?->id,
                'name' => $this->customer?->name,
            ],
            'service' => [
                'id' => $this->service?->id,
                'name' => $this->service?->name ?? $this->orderItem?->service_name_snapshot,
                'vendor' => $this->service?->vendor?->business_name,
            ],
            'order_reference' => $this->orderItem?->order?->order_reference,
            'is_hidden' => $this->trashed(),
            'hidden_at' => $this->deleted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
