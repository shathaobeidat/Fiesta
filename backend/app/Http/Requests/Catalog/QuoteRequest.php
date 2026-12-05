<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

/** The customer's choices only. Prices are never accepted from the client. */
class QuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'quantity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'guest_count' => ['nullable', 'integer', 'min:1', 'max:500'],
            'options' => ['nullable', 'array', 'max:20'],
            'options.*' => ['string', 'max:60'],
            // Choices such as size or flavour: {"flavor": "vanilla"}.
            'choices' => ['nullable', 'array', 'max:20'],
            'choices.*' => ['nullable', 'string', 'max:60'],
            // Known only at Checkout; without it the quote has no delivery fee yet.
            'delivery_area' => ['nullable', 'string', 'max:150'],
        ];
    }
}
