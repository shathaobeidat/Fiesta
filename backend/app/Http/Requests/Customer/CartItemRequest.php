<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A service the customer wants to book. Only choices are accepted:
 * prices, fees and availability are always decided by the backend.
 */
class CartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'service_id' => [$creating ? 'required' : 'prohibited', 'integer'],
            // The event date, time, area and address are chosen at Checkout (approved 2026-12-04).
            // They are still accepted together, for lines that already have them.
            'event_date' => ['nullable', 'date_format:Y-m-d', 'required_with:start_time,delivery_area,event_address'],
            'start_time' => ['nullable', 'date_format:H:i', 'required_with:event_date'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'guest_count' => ['nullable', 'integer', 'min:1', 'max:500'],
            'options' => ['nullable', 'array', 'max:20'],
            'options.*' => ['string', 'max:60'],
            'choices' => ['nullable', 'array', 'max:20'],
            'choices.*' => ['nullable', 'string', 'max:60'],
            'delivery_area' => ['nullable', 'string', 'max:150', 'required_with:event_date'],
            'event_address' => ['nullable', 'string', 'max:500', 'required_with:event_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
