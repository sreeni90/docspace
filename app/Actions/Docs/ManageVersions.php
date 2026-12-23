<?php

namespace App\Actions\Docs;

use App\Models\Article;
use App\Models\ArticleEdition;
use App\Models\ArticleRevision;
use App\Models\HelpVersion;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use App\Support\Docs\HelpCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Versions for the public version picker. The article's own pointers are
 * always the current version. Keeping the current guides as an earlier
 * version copies every published edition into that version, so its readers
 * keep the text they know while writers move on. An earlier version shows
 * only the guides it holds.
 */
class ManageVersions
{
    public const MAX_VERSIONS = 20;

    public function keepCurrentAs(User $actor, Workspace $workspace, string $label): HelpVersion
    {
        $label = trim($label);
        $slug = Str::slug(str_replace('.', '-', $label)) ?: 'version';

        return DB::transaction(function () use ($actor, $workspace, $label, $slug) {
            Workspace::query()->whereKey($workspace->getKey())->lockForUpdate()->first();
            if ($workspace->helpVersions()->count() >= self::MAX_VERSIONS) {
                throw ValidationException::withMessages(['label' => 'A help center can keep up to '.self::MAX_VERSIONS.' earlier versions. Delete one first.']);
            }
            if ($workspace->helpVersions()->where('slug', $slug)->exists() || strcasecmp($label, $workspace->currentVersionLabel()) === 0) {
                throw ValidationException::withMessages(['label' => 'This version already exists.']);
            }

            $version = new HelpVersion(['slug' => $slug, 'label' => $label, 'position' => (int) $workspace->helpVersions()->max('position') + 1]);
            $version->workspace_id = $workspace->getKey();
            $version->save();

            $copied = 0;
            $articles = Article::query()->where('workspace_id', $workspace->getKey())->where('state', Article::PUBLISHED)
                ->whereNotNull('published_revision_id')->with('publishedRevision')->orderBy('id');
            foreach ($articles->lazy(100) as $article) {
                $this->copyInto($actor, $workspace, $article, $version, null, $article->publishedRevision);
                $copied++;
                // Published translations of the current version come along too.
                $translations = ArticleEdition::query()->where('article_id', $article->getKey())
                    ->whereNull('version_id')->whereNotNull('locale')->whereNotNull('published_revision_id')->with('publishedRevision')->get();
                foreach ($translations as $translation) {
                    $this->copyInto($actor, $workspace, $article, $version, $translation->locale, $translation->publishedRevision);
                }
            }

            ActivityLogger::record($workspace, $actor, 'docs.version.created', $version, ['name' => $label, 'size' => $copied]);
            HelpCache::bump($workspace);

            return $version;
        });
    }

    public function rename(User $actor, Workspace $workspace, HelpVersion $version, string $label): void
    {
        abort_unless((int) $version->workspace_id === (int) $workspace->getKey(), 404);
        $label = trim($label);
        if (strcasecmp($label, $workspace->currentVersionLabel()) === 0
            || $workspace->helpVersions()->whereKeyNot($version->getKey())->where('label', $label)->exists()) {
            throw ValidationException::withMessages(['label' => 'Another version already has this name.']);
        }

        // The slug stays, so links to this version keep working.
        $version->forceFill(['label' => $label])->save();
        ActivityLogger::record($workspace, $actor, 'docs.version.renamed', $version, ['name' => $label]);
        HelpCache::bump($workspace);
    }

    /**
     * Deletes an earlier version with all its editions and their history.
     * Rows are removed in order rather than by cascade, because editions and
     * revisions point at each other.
     */
    public function delete(User $actor, Workspace $workspace, HelpVersion $version): void
    {
        abort_unless((int) $version->workspace_id === (int) $workspace->getKey(), 404);

        DB::transaction(function () use ($actor, $workspace, $version) {
            $editions = ArticleEdition::query()->where('version_id', $version->getKey());
            (clone $editions)->update(['draft_revision_id' => null, 'published_revision_id' => null]);
            ArticleRevision::query()->whereIn('edition_id', (clone $editions)->select('id'))->delete();
            DB::table('article_recoveries')->whereIn('edition_id', (clone $editions)->select('id'))->delete();
            (clone $editions)->delete();
            $label = $version->label;
            $version->delete();

            ActivityLogger::record($workspace, $actor, 'docs.version.deleted', null, ['name' => $label]);
            HelpCache::bump($workspace);
        });
    }

    public function setCurrentLabel(User $actor, Workspace $workspace, ?string $label): void
    {
        $label = $label !== null ? trim($label) : null;
        if ($label && $workspace->helpVersions()->where('label', $label)->exists()) {
            throw ValidationException::withMessages(['help_version_label' => 'An earlier version already has this name.']);
        }
        $workspace->forceFill(['help_version_label' => $label ?: null])->save();
    }

    /** A published edition in the version with the source's text. */
    private function copyInto(User $actor, Workspace $workspace, Article $article, HelpVersion $version, ?string $locale, ArticleRevision $source): void
    {
        $edition = new ArticleEdition;
        $edition->forceFill([
            'workspace_id' => $workspace->getKey(),
            'article_id' => $article->getKey(),
            'version_id' => $version->getKey(),
            'locale' => $locale,
            'edition_key' => ArticleEdition::key($version->getKey(), $locale),
        ])->save();
        $revision = StartEdition::copy($actor, $article, $edition, $source);
        $edition->forceFill(['draft_revision_id' => $revision->getKey(), 'published_revision_id' => $revision->getKey(), 'published_at' => now()])->save();
    }
}
