<?php

namespace App\Services\Booking;

use App\Models\PackageItem;
use App\Models\Service;
use App\Support\Localized;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

/**
 * Calculates the price of one service booking on the server.
 * The frontend never sends prices: only the customer's choices.
 *
 * pricing_method → how many "units" of the base price are charged:
 *  fixed      → 1 unit (one booking of the service)
 *  package    → 1 unit (one package of the service)
 *  per_item   → quantity        (limited by the service rule min/max)
 *  duration   → quantity hours  (limited by the service rule min/max); photography is always hourly
 *  per_person → guest_count     (limited by the service rule min/max)
 *
 * total = base (unit price × units) + selected options + chosen options' extra prices + delivery fee
 * delivery fee = the area's fee (provider's delivery areas)
 *
 * Fixed and package services are never multiplied by a quantity (approved 2026-12-04).
 * Without a delivery area (a bag line before Checkout) the delivery fee is 0 until Checkout.
 */
class PricingService
{
    /**
     * @param  array{quantity?:int|null, guest_count?:int|null, options?:array|null, choices?:array|null, delivery_area?:string|null}  $choices
     */
    public function quote(Service $service, array $choices): array
    {
        $service->loadMissing('vendor');

        $units = $this->units($service, $choices);
        $unitFils = Money::toFils($service->price);
        $baseFils = $unitFils * $units;

        $options = $this->selectedOptions($service, $choices['options'] ?? []);
        $optionsFils = array_sum(array_map(fn ($o) => Money::toFils($o['price']), $options));

        $picked = $this->selectedChoices($service, (array) ($choices['choices'] ?? []));
        $choicesFils = array_sum(array_map(fn ($c) => Money::toFils($c['price']), $picked));

        // A bag line has no area until Checkout: delivery is added there.
        $hasArea = trim((string) ($choices['delivery_area'] ?? '')) !== '';
        $zone = $hasArea ? $this->deliveryZone($service, $choices['delivery_area']) : ['area' => null, 'area_ar' => null, 'fee' => 0];
        $deliveryFils = Money::toFils($zone['fee']);

        $subtotalFils = $baseFils + $optionsFils + $choicesFils;
        $discountFils = 0; // individual bookings have no discount; packages set this later
        $totalFils = $subtotalFils - $discountFils + $deliveryFils;

        return [
            'service_id' => $service->id,
            'pricing_method' => $service->pricing_method,
            'unit_price' => Money::format($unitFils),
            'units' => $units,
            'base_amount' => Money::format($baseFils),
            'options' => array_map(fn ($o) => [
                'key' => $o['key'],
                'name' => $o['name'],
                'name_ar' => $o['name_ar'] ?? null,
                'price' => Money::format(Money::toFils($o['price'])),
            ], $options),
            'options_amount' => Money::format($optionsFils),
            'choices' => $picked,
            'choices_amount' => Money::format($choicesFils),
            'subtotal' => Money::format($subtotalFils),
            'discount_amount' => Money::format($discountFils),
            'delivery_area' => $zone['area'],
            'delivery_area_ar' => $zone['area_ar'] ?? null,
            'delivery_fee' => Money::format($deliveryFils),
            'total' => Money::format($totalFils),
            'currency' => config('fiesta.currency'),
        ];
    }

    /**
     * Price of one service inside a package (approved 2026-12-04).
     *
     * The quantity and prices come from the package (set by Fiesta with the provider), never from
     * the customer. The original price must still equal the service's current price, so the
     * "original" shown to the customer is always real; otherwise the package cannot be booked.
     *
     * base     = original unit price × quantity (genuine price)
     * discount = (original − package unit price) × quantity
     * delivery = provider's fee for the area, charged once per provider in the package ($chargeDelivery)
     */
    public function quotePackageItem(PackageItem $item, ?string $deliveryArea, bool $chargeDelivery): array
    {
        $service = $item->service;
        $service->loadMissing('vendor');

        $originalFils = Money::toFils($item->original_price ?? $item->agreed_price);
        $agreedFils = Money::toFils($item->agreed_price);

        if (Money::toFils($service->price) !== $originalFils) {
            throw ValidationException::withMessages([
                'package' => __('The price of ":service" has changed, so this package cannot be booked until Fiesta updates it.', ['service' => Localized::name($service)]),
            ]);
        }

        $units = (int) $item->quantity;
        $baseFils = $originalFils * $units;
        $discountFils = max(0, ($originalFils - $agreedFils) * $units);
        // Without an area (a package in the bag before Checkout) only the prices are known; delivery comes at Checkout.
        $zone = trim((string) $deliveryArea) === ''
            ? ['area' => null, 'area_ar' => null, 'fee' => 0]
            : $this->deliveryZone($service, $deliveryArea); // the provider must serve the area, even if the fee is not charged here
        $deliveryFils = $chargeDelivery ? Money::toFils($zone['fee']) : 0;

        return [
            'service_id' => $service->id,
            'pricing_method' => $service->pricing_method,
            'unit_price' => Money::format($originalFils),
            'package_unit_price' => Money::format($agreedFils),
            'units' => $units,
            'base_amount' => Money::format($baseFils),
            'options' => [],
            'options_amount' => Money::format(0),
            'subtotal' => Money::format($baseFils),
            'discount_amount' => Money::format($discountFils),
            // Share of the discount carried by the provider (the rest is carried by Fiesta).
            'provider_discount_amount' => Money::format((int) round($discountFils * (float) $item->provider_discount_share / 100)),
            'delivery_area' => $zone['area'],
            'delivery_area_ar' => $zone['area_ar'] ?? null,
            'delivery_fee' => Money::format($deliveryFils),
            'total' => Money::format($baseFils - $discountFils + $deliveryFils),
            'currency' => config('fiesta.currency'),
        ];
    }

    /**
     * Fiesta's commission for one booking (approved 2026-12-04):
     * commission rate on the genuine price, minus Fiesta's own share of any package discount.
     * Example: 400 JOD, 60 JOD discount (provider carries 30), 12% → 48 − 30 = 18 JOD.
     * Without a discount this is simply rate × subtotal. Delivery fees are never commissioned.
     */
    public function commissionFils(int $subtotalFils, int $discountFils, int $providerDiscountFils, float $rate): int
    {
        $fiestaDiscountFils = $discountFils - $providerDiscountFils;

        return max(0, (int) round($subtotalFils * $rate / 100) - $fiestaDiscountFils);
    }

    private function units(Service $service, array $choices): int
    {

        [$field, $value, $label] = match ($service->pricing_method) {
            'per_item' => ['quantity', $choices['quantity'] ?? null, 'quantity'],
            'duration' => ['quantity', $choices['quantity'] ?? null, 'number of hours'],
            'per_person' => ['guest_count', $choices['guest_count'] ?? null, 'number of guests'],
            default => [null, 1, null], // fixed, package
        };

        if ($field === null) {
            return 1;
        }

        if ($value === null || (int) $value < 1) {
            throw ValidationException::withMessages([$field => __('The :label is required for this service.', ['label' => __($label)])]);
        }

        $value = (int) $value;

        if ($value < $service->min_quantity || $value > $service->max_quantity) {
            throw ValidationException::withMessages([
                $field => __('The :label must be between :min and :max.', ['label' => __($label), 'min' => $service->min_quantity, 'max' => $service->max_quantity]),
            ]);
        }

        return $value;
    }

    /**
     * The customer's selections in the provider's choice groups (size, flavour...).
     * Every required group needs a valid option; unknown groups/options are refused.
     * Each option may carry an extra price for the booking, set by the provider.
     *
     * @param  array<string,string>  $selected  group key => option key
     */
    public function selectedChoices(Service $service, array $selected): array
    {
        $groups = collect($service->choice_groups ?? [])->keyBy('key');
        $unknown = array_diff(array_keys($selected), $groups->keys()->all());
        if ($unknown !== []) {
            throw ValidationException::withMessages(['choices' => __('Unknown choice: :keys.', ['keys' => implode(', ', $unknown)])]);
        }

        $picked = [];
        foreach ($groups as $key => $group) {
            $optionKey = $selected[$key] ?? null;
            if ($optionKey === null || $optionKey === '') {
                if (! empty($group['required'])) {
                    throw ValidationException::withMessages(["choices.$key" => __('Please choose: :name.', ['name' => Localized::name($group)])]);
                }
                continue;
            }
            $option = collect($group['options'] ?? [])->firstWhere('key', $optionKey);
            if (! $option) {
                throw ValidationException::withMessages(["choices.$key" => __('This choice is not available for :name.', ['name' => Localized::name($group)])]);
            }
            $picked[] = [
                'group' => $key,
                'group_name' => $group['name'],
                'group_name_ar' => $group['name_ar'] ?? null,
                'key' => $option['key'],
                'name' => $option['name'],
                'name_ar' => $option['name_ar'] ?? null,
                'price' => Money::format(Money::toFils($option['price'] ?? 0)),
            ];
        }

        return $picked;
    }

    /** Only option keys the provider actually offers are accepted; prices come from the database. */
    private function selectedOptions(Service $service, array $keys): array
    {
        $available = collect($service->options ?? [])->keyBy('key');
        $keys = array_values(array_unique($keys));

        $unknown = array_values(array_diff($keys, $available->keys()->all()));
        if ($unknown !== []) {
            throw ValidationException::withMessages(['options' => __('Unknown option(s): :keys.', ['keys' => implode(', ', $unknown)])]);
        }

        return array_map(fn ($key) => $available[$key], $keys);
    }

    /** The provider must deliver to the chosen area; the fee is the provider's own price for that area. */
    private function deliveryZone(Service $service, ?string $area): array
    {
        if ($area === null || trim($area) === '') {
            throw ValidationException::withMessages(['delivery_area' => __('Please choose the event area.')]);
        }

        $zone = collect($service->vendor?->delivery_zones ?? [])
            ->first(fn ($z) => mb_strtolower(trim($z['area'])) === mb_strtolower(trim($area)));

        if (! $zone) {
            throw ValidationException::withMessages(['delivery_area' => __('This provider does not serve the selected area.')]);
        }

        return $zone;
    }
}
