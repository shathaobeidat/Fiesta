<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The customer's choices for a whole package: one event date, time and place.
 * Adding to the bag (cart.packages.store) needs none of them since 2026-12-11: they are chosen at
 * Checkout. The schedule preview still needs all three. No prices or quantities are accepted.
 */
class PackageCartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'package_id' => [$this->routeIs('cart.packages.store') ? 'required' : 'prohibited', 'integer'],
            'event_date' => [$this->routeIs('cart.packages.store') ? 'nullable' : 'required', 'date_format:Y-m-d', 'required_with:event_time,delivery_area'],
            'event_time' => [$this->routeIs('cart.packages.store') ? 'nullable' : 'required', 'date_format:H:i', 'required_with:event_date'],
            'delivery_area' => [$this->routeIs('cart.packages.store') ? 'nullable' : 'required', 'string', 'max:150', 'required_with:event_date'],
            // The typed address was replaced by the map location chosen at Checkout (2026-12-05): optional here.
            'event_address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
