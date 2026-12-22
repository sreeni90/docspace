<?php

namespace App\Support\Docs;

use Illuminate\Support\Str;

class SearchQuery
{
    public const MAX_LENGTH = 100;

    /**
     * Escape LIKE wildcards so a visitor's % or _ matches only itself. Queries
     * use ESCAPE '!', which behaves the same on MySQL, MariaDB and SQLite.
     */
    public static function like(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }

    public static function normalize(?string $query): string
    {
        $query = preg_replace('/\s+/u', ' ', (string) $query) ?? '';

        return trim(Str::limit(trim($query), self::MAX_LENGTH, ''));
    }

    /**
     * Mask personal details before a no-result query is stored: email
     * addresses, long numbers (phones, orders, cards) and token-like strings.
     */
    public static function sanitizeForReview(string $query): string
    {
        $query = Str::lower(self::normalize($query));
        $query = preg_replace('/[^\s@]+@[^\s@]+/u', '[email]', $query) ?? '';
        $query = preg_replace('/(?:\+?\d[\d\s().-]{2,}\d|\d{3,})/u', '[number]', $query) ?? '';
        $query = preg_replace('/\b(?=[a-z0-9_-]*\d)[a-z0-9_-]{16,}\b/u', '[token]', $query) ?? '';
        $query = preg_replace('#https?://\S+#u', '[link]', $query) ?? '';

        return trim(Str::limit($query, self::MAX_LENGTH, ''));
    }

    /** A plain-text window around the first match, at most $width characters. */
    public static function snippet(string $text, string $term, int $width = 180): string
    {
        $position = mb_stripos($text, $term);
        if ($position === false) {
            return Str::limit($text, $width);
        }

        $start = max(0, $position - intdiv($width, 3));
        $snippet = mb_substr($text, $start, $width);

        return ($start > 0 ? '…' : '').trim($snippet).($start + $width < mb_strlen($text) ? '…' : '');
    }
}
