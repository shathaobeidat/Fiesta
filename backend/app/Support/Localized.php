<?php

namespace App\Support;

/**
 * Picks the Arabic version of a name when the request is in Arabic and one exists
 * (models with name / name_ar columns, or arrays like choice groups with name / name_ar).
 */
final class Localized
{
    public static function name(mixed $source, string $attribute = 'name'): string
    {
        if ($source === null) {
            return '';
        }
        $get = fn (string $key) => is_array($source) ? ($source[$key] ?? null) : ($source->{$key} ?? null);
        $arabic = $get($attribute.'_ar');

        return app()->getLocale() === 'ar' && filled($arabic) ? (string) $arabic : (string) $get($attribute);
    }
}
