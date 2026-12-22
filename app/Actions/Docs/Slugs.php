<?php

namespace App\Actions\Docs;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class Slugs
{
    public static function from(string $value, string $fallback): string
    {
        return Str::slug(Str::limit($value, 80, '')) ?: $fallback;
    }

    /** The first free slug in the given scope: base, base-2, base-3… */
    public static function unique(Builder $scope, string $base, ?int $ignoreId = null): string
    {
        $slug = $base;
        $n = 2;
        while ((clone $scope)->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = Str::limit($base, 70, '').'-'.$n++;
        }

        return $slug;
    }
}
