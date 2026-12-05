<?php

namespace App\Http\Resources\Catalog;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A provider as customers see it in lists (e.g. Favorites).
 * Public business information only: no email, phone, limits or money.
 */
class VendorCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->business_name,
            'name_ar' => $this->business_name_ar,
            'description' => $this->business_description,
            'description_ar' => $this->business_description_ar,
            'logo' => $this->business_logo_url,
            'city' => $this->business_city,
            'services_count' => (int) ($this->bookable_services_count ?? 0),
            'rating' => $this->provider_reviews_avg_rating !== null ? round((float) $this->provider_reviews_avg_rating, 1) : null,
        ];
    }
}
