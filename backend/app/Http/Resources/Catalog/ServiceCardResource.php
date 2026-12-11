<?php

namespace App\Http\Resources\Catalog;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Http\Resources\Json\JsonResource;

/** A service as shown on cards and in lists. */
class ServiceCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $rating = $this->reviews_avg_rating;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_ar' => $this->name_ar,
            // Short description for cards.
            'excerpt' => $this->description ? Str::limit($this->description, 110) : null,
            'excerpt_ar' => $this->description_ar ? Str::limit($this->description_ar, 110) : null,
            'price' => Money::format(Money::toFils($this->price)),
            'currency' => config('fiesta.currency'),
            'pricing_method' => $this->pricing_method,
            // Booked by the hour (photography): the price is per hour and the quantity is hours.
            'hourly' => $this->isHourly(),
            'image' => $this->image_urls[0] ?? null, // the primary photo
            'rating' => $rating !== null ? round((float) $rating, 1) : null,
            'reviews_count' => (int) ($this->reviews_count ?? 0),
            'category' => $this->whenLoaded('category', fn () => [
                'slug' => $this->category->slug,
                'name' => $this->category->name,
                'name_ar' => $this->category->name_ar,
            ]),
            'provider' => $this->whenLoaded('vendor', fn () => [
                'id' => $this->vendor->id,
                'name' => $this->vendor->business_name,
                'name_ar' => $this->vendor->business_name_ar,
                'city' => $this->vendor->business_city,
            ]),
        ];
    }
}
