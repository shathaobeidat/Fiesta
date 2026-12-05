<?php

namespace App\Http\Resources\Catalog;

use App\Support\Money;
use Illuminate\Http\Request;

/** Everything the Service Details page needs. */
class ServiceDetailResource extends ServiceCardResource
{
    /**
     * Specifications relevant to the service's category only (config/fiesta_services.php),
     * in the configured order, with labels and values in both languages.
     */
    private function specificationList(): array
    {
        $fields = config('fiesta_services.specifications.'.$this->category?->slug, []);
        $values = $this->specifications ?? [];

        $list = [];
        foreach ($fields as $key => $label) {
            $value = $values[$key] ?? null;
            if (! is_array($value) || trim((string) ($value['en'] ?? '')) === '') {
                continue; // not provided by the provider: not shown
            }
            $list[] = ['key' => $key, 'label' => $label['en'], 'label_ar' => $label['ar'], 'value' => $value['en'], 'value_ar' => $value['ar'] ?? null];
        }

        return $list;
    }

    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'description' => $this->description,
            'description_ar' => $this->description_ar,
            'images' => $this->images ?? [],
            'duration_minutes' => $this->duration_minutes,
            'options' => collect($this->options ?? [])->map(fn ($o) => [
                'key' => $o['key'],
                'name' => $o['name'],
                'name_ar' => $o['name_ar'] ?? null,
                'price' => Money::format(Money::toFils($o['price'])),
            ])->values(),
            'inclusions' => $this->inclusions ?? [],
            'specifications' => $this->specificationList(),
            // What the customer chooses before adding to the bag (size, flavour...). Price = extra for the booking.
            'choice_groups' => collect($this->choice_groups ?? [])->map(fn ($g) => [
                'key' => $g['key'],
                'name' => $g['name'],
                'name_ar' => $g['name_ar'] ?? null,
                'required' => (bool) ($g['required'] ?? false),
                'options' => collect($g['options'] ?? [])->map(fn ($o) => [
                    'key' => $o['key'],
                    'name' => $o['name'],
                    'name_ar' => $o['name_ar'] ?? null,
                    'price' => Money::format(Money::toFils($o['price'] ?? 0)),
                ])->values(),
            ])->values(),
            // Fixed and package prices are for the whole booking: never multiplied by a quantity.
            'quantity_based' => in_array($this->pricing_method, ['per_item', 'per_person', 'duration'], true),
            'booking_rules' => [
                'min_quantity' => $this->rule?->min_quantity,
                'max_quantity' => $this->rule?->max_quantity,
                'advance_notice_days' => $this->rule?->advance_notice_days,
            ],
            'event_types' => EventTypeResource::collection($this->whenLoaded('eventTypes')),
            'provider' => [
                'id' => $this->vendor->id,
                'name' => $this->vendor->business_name,
                'name_ar' => $this->vendor->business_name_ar,
                'description' => $this->vendor->business_description,
                'description_ar' => $this->vendor->business_description_ar,
                'city' => $this->vendor->business_city,
                'address' => $this->vendor->business_address,
                'logo_url' => $this->vendor->business_logo_url,
                'delivery_zones' => collect($this->vendor->delivery_zones ?? [])->map(fn ($z) => [
                    'area' => $z['area'],
                    'area_ar' => $z['area_ar'] ?? null,
                    'fee' => Money::format(Money::toFils($z['fee'])),
                ])->values(),
            ],
            // Only genuine reviews from completed bookings exist (enforced by the Review model).
            'reviews' => $this->whenLoaded('reviews', fn () => $this->reviews->map(fn ($r) => [
                'id' => $r->id,
                'rating' => $r->rating,
                'comment' => $r->comment,
                'customer' => $r->customer ? strtok($r->customer->name, ' ') : null,
                'created_at' => $r->created_at?->toDateString(),
            ])),
        ]);
    }
}
