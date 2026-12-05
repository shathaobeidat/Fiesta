<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The customer's choices for a whole package: one event date, time and place.
 * No prices or quantities are accepted: they come from the package itself.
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
            'event_date' => ['required', 'date_format:Y-m-d'],
            'event_time' => ['required', 'date_format:H:i'],
            'delivery_area' => ['required', 'string', 'max:150'],
            'event_address' => [$this->routeIs('cart.packages.store') ? 'required' : 'nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
