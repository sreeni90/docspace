<?php

namespace App\Support\Docs;

use App\Models\HelpVersion;
use App\Models\User;
use App\Models\Workspace;

/**
 * Who is reading a help center, and which version. Visitors see public
 * collections only; signed-in members and readers of the workspace ("team")
 * also see private ones. Cached pages are kept apart per audience and
 * version, so a private page is never served from the visitors' cache.
 */
final class HelpContext
{
    public function __construct(
        public readonly Workspace $workspace,
        public readonly bool $team = false,
        public readonly ?HelpVersion $version = null,
    ) {}

    /** @param string|null $versionSlug an earlier version's slug; null or empty is the current version */
    public static function for(Workspace $workspace, ?User $user, ?string $versionSlug = null): self
    {
        $version = null;
        if ($versionSlug !== null && $versionSlug !== '') {
            $version = $workspace->helpVersions()->where('slug', $versionSlug)->first();
            abort_unless($version, 404);
        }

        return new self($workspace, $workspace->canReadPrivateHelp($user), $version);
    }

    public static function visitor(Workspace $workspace): self
    {
        return new self($workspace, false);
    }

    public function withVersion(?HelpVersion $version): self
    {
        return new self($this->workspace, $this->team, $version);
    }

    public function isCurrentVersion(): bool
    {
        return $this->version === null;
    }

    public function versionLabel(): string
    {
        return $this->version?->label ?? $this->workspace->currentVersionLabel();
    }

    /** Part of every cache key for this audience and version. */
    public function cacheSegment(): string
    {
        return ($this->team ? 'team' : 'public').':v'.($this->version?->getKey() ?? 0);
    }

    /** Query parameters that keep this context on help center links. */
    public function query(): array
    {
        return array_filter(['v' => $this->version?->slug]);
    }

    /** A help center URL in this context: route('help.article', …) plus ?v=… when needed. */
    public function route(string $name, array $parameters = []): string
    {
        return route('help.'.$name, ['site' => $this->workspace->help_slug] + $parameters + $this->query());
    }
}
