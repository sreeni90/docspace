<?php

namespace App\Support\Docs;

use App\Models\User;
use App\Models\Workspace;

/**
 * Who is reading a help center. Visitors see public collections only;
 * signed-in members and readers of the workspace ("team") also see private
 * ones. Cached pages are kept apart per audience, so a private page is never
 * served from the visitors' cache.
 */
final class HelpContext
{
    public function __construct(
        public readonly Workspace $workspace,
        public readonly bool $team = false,
    ) {}

    public static function for(Workspace $workspace, ?User $user): self
    {
        return new self($workspace, $workspace->canReadPrivateHelp($user));
    }

    public static function visitor(Workspace $workspace): self
    {
        return new self($workspace, false);
    }

    /** Part of every cache key for this audience. */
    public function cacheSegment(): string
    {
        return $this->team ? 'team' : 'public';
    }

    /** Extra query parameters that keep this context on help center links. */
    public function query(): array
    {
        return [];
    }
}
