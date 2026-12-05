<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

class ServiceIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:170', 'exists:categories,slug'],
            'event_type' => ['nullable', 'string', 'max:170', 'exists:event_types,slug'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'gte:min_price'],
            'sort' => ['nullable', 'in:recommended,price_asc,price_desc,rating,newest'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
            // Services page (approved 2026-12-04): every matching service at once, no "Load more".
            'all' => ['nullable', 'boolean'],
        ];
    }
}
