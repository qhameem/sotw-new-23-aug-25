<?php

namespace App\Services\Seo;

use Illuminate\Support\Str;

final class SearchTerm
{
    public static function normalize(string $query, ?string $agent = null): ?string
    {
        $term = Str::lower(Str::squish($query));
        if (str_starts_with($term, '"') && str_ends_with($term, '"')) {
            $term = trim(substr($term, 1, -1));
        }
        if (preg_match('/bot\b|crawler|spider|headless|curl\/|python-requests/i', $agent ?? '')
            || ! preg_match('~^[\pL\pN][\pL\pN .+#&\x27_-]{1,99}$~uD', $term)
            || ! preg_match('/\pL/u', $term)
            || preg_match('/\d{7}|(.)\1{5}|\b(password|secret|token|api key)\b/i', $term)) {
            return null;
        }

        return $term;
    }

    public static function productKey(string $value): string
    {
        return preg_replace('/[^\pL\pN]+/u', '', Str::lower($value));
    }
}
