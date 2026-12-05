<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Vendor account = user row with role "vendor" and its business profile fields. */
class VendorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'account_holder' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'business_name' => $this->business_name,
            'business_description' => $this->business_description,
            'business_address' => $this->business_address,
            'business_city' => $this->business_city,
            'business_logo_url' => $this->business_logo_url,
            'approval_status' => $this->vendor_approval_status,
            'is_active' => (bool) $this->is_active,
            'applied_at' => $this->created_at?->toIso8601String(),
            'services_count' => $this->whenCounted('services'),
        ];
    }
}
