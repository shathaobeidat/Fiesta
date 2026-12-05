<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

abstract class Controller
{
    /** Page size requested by the client, kept within sensible bounds. */
    protected function perPage(Request $request, int $default = 15): int
    {
        return max(5, min(100, (int) $request->query('per_page', $default)));
    }

    /**
     * Applies optional ?date_from=YYYY-MM-DD&date_to=YYYY-MM-DD filters to a column
     * (both ends inclusive, whole days).
     */
    protected function applyDateRange(Builder $query, Request $request, string $column): Builder
    {
        if ($request->filled('date_from')) {
            $query->where($column, '>=', Carbon::parse($request->query('date_from'))->startOfDay());
        }
        if ($request->filled('date_to')) {
            $query->where($column, '<=', Carbon::parse($request->query('date_to'))->endOfDay());
        }

        return $query;
    }

    /** Shared validation for list filters with a date range. */
    protected function dateRangeRules(): array
    {
        return [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ];
    }

    /** Escapes % and _ so user search text is matched literally in LIKE queries. */
    protected function likeTerm(string $value): string
    {
        return '%'.addcslashes(trim($value), '%_\\').'%';
    }
}
