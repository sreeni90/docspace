<?php

namespace App\Support\Docs;

use App\Models\HelpVersion;
use App\Models\User;
use App\Models\Workspace;

/**
 * Who is reading a help center, in which version and language. Visitors see public
 * collections only; signed-in members and readers of the workspace ("team")
 * also see private ones. Cached pages are kept apart per audience, version
 * and language, so a private page is never served from the visitors' cache.
 */
final class HelpContext
{
    public function __construct(
        public readonly Workspace $workspace,
        public readonly bool $team = false,
        public readonly ?HelpVersion $version = null,
        ?string $locale = null,
    ) {
        $this->locale = $locale ?? $workspace->helpLocale();
    }

    /** The reader's language: the main one unless they picked another. */
    public readonly string $locale;

    /**
     * @param  string|null  $versionSlug  an earlier version's slug; null or empty is the current version
     * @param  string|null  $locale  one of the help center's languages; null or empty is the main language
     */
    public static function for(Workspace $workspace, ?User $user, ?string $versionSlug = null, ?string $locale = null): self
    {
        $version = null;
        if ($versionSlug !== null && $versionSlug !== '') {
            $version = $workspace->helpVersions()->where('slug', $versionSlug)->first();
            abort_unless($version, 404);
        }
        if ($locale !== null && $locale !== '') {
            abort_unless(in_array($locale, $workspace->helpLocales(), true), 404);
        }

        return new self($workspace, $workspace->canReadPrivateHelp($user), $version, $locale ?: null);
    }

    public static function visitor(Workspace $workspace, ?string $locale = null): self
    {
        return new self($workspace, false, null, $locale);
    }

    /** The language whose translations apply, or null when reading the main language. */
    public function translation(): ?string
    {
        return $this->locale === $this->workspace->helpLocale() ? null : $this->locale;
    }

    public function languageName(?string $locale = null): string
    {
        $locale ??= $this->locale;

        return config('docspace.locales.'.$locale, $locale);
    }

    /** The interface language: the reader's language when DocSpace ships strings for it. */
    public function uiLocale(): string
    {
        return in_array($this->locale, config('docspace.ui_locales'), true) ? $this->locale : 'en';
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
        return ($this->team ? 'team' : 'public').':v'.($this->version?->getKey() ?? 0).':'.$this->locale;
    }

    /** Query parameters that keep this context on help center links. */
    public function query(): array
    {
        return array_filter(['v' => $this->version?->slug, 'lang' => $this->translation()]);
    }

    /** A help center URL in this context: route('help.article', …) plus ?v=… when needed. */
    public function route(string $name, array $parameters = []): string
    {
        return route('help.'.$name, ['site' => $this->workspace->help_slug] + $parameters + $this->query());
    }
}
