<?php

namespace App\Support\Docs;

use App\Models\Workspace;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Public help pages are cached under the workspace's help_cache_version.
 * Any change to publication, archiving, placement or visibility bumps the
 * version, so every page, search result and sitemap entry expires together.
 */
class HelpCache
{
    public const TTL_SECONDS = 600;

    /** Cached per audience (and later per version and language), so private pages never reach visitors. */
    public static function remember(HelpContext $context, string $key, Closure $callback): mixed
    {
        return Cache::remember(self::key($context->workspace, $context->cacheSegment().':'.$key), self::TTL_SECONDS, $callback);
    }

    public static function key(Workspace $workspace, string $key): string
    {
        return 'docspace:'.$workspace->getKey().':v'.(int) $workspace->help_cache_version.':'.$key;
    }

    public static function bump(Workspace $workspace): void
    {
        Workspace::query()->whereKey($workspace->getKey())->increment('help_cache_version');
        $workspace->help_cache_version = (int) Workspace::query()->whereKey($workspace->getKey())->value('help_cache_version');
        $workspace->syncOriginalAttribute('help_cache_version');
    }
}
