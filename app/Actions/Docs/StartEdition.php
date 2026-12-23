<?php

namespace App\Actions\Docs;

use App\Models\Article;
use App\Models\ArticleEdition;
use App\Models\ArticleRevision;
use App\Models\HelpVersion;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Starts another edition of an article (an earlier version, a translation,
 * or both) as a private draft. Its first revision copies the text it starts
 * from, so the writer edits or translates in place. Asking twice returns the
 * edition that already exists.
 */
class StartEdition
{
    public function handle(User $actor, Workspace $workspace, Article $article, ?HelpVersion $version, ?string $locale, ?ArticleRevision $from = null): ArticleEdition
    {
        abort_if($version && (int) $version->workspace_id !== (int) $workspace->getKey(), 404);
        abort_if($version === null && $locale === null, 404);

        return DB::transaction(function () use ($actor, $workspace, $article, $version, $locale, $from) {
            Article::query()->whereKey($article->getKey())->lockForUpdate()->first();
            $key = ArticleEdition::key($version?->getKey(), $locale);

            $existing = ArticleEdition::query()->where('article_id', $article->getKey())->where('edition_key', $key)->first();
            if ($existing) {
                return $existing;
            }

            $edition = new ArticleEdition;
            $edition->forceFill([
                'workspace_id' => $workspace->getKey(),
                'article_id' => $article->getKey(),
                'version_id' => $version?->getKey(),
                'locale' => $locale,
                'edition_key' => $key,
            ])->save();

            $source = $from ?? $this->source($article, $version);
            $revision = self::copy($actor, $article, $edition, $source);
            $edition->forceFill(['draft_revision_id' => $revision->getKey()])->save();

            ActivityLogger::record($workspace, $actor, 'docs.edition.started', $article, ['name' => $source->title, 'edition' => $edition->label()]);

            return $edition;
        });
    }

    /** A new revision of the edition with the source's text, rendered as it was. */
    public static function copy(User $actor, Article $article, ArticleEdition $edition, ArticleRevision $source): ArticleRevision
    {
        return $article->revisions()->create([
            'edition_id' => $edition->getKey(),
            'author_id' => $actor->getKey(),
            'version' => (int) ArticleRevision::query()->where('article_id', $article->getKey())->max('version') + 1,
            'title' => $source->title,
            'meta_description' => $source->meta_description,
            'markdown' => $source->markdown,
            'safe_html' => $source->safe_html,
            'toc' => $source->toc,
            'search_text' => $source->search_text,
        ]);
    }

    /**
     * An earlier version starts from that version's main-language text when it
     * has one; anything else starts from the article's newest draft.
     */
    private function source(Article $article, ?HelpVersion $version): ArticleRevision
    {
        if ($version) {
            $base = ArticleEdition::query()->where('article_id', $article->getKey())
                ->where('edition_key', ArticleEdition::key($version->getKey(), null))->first();
            if ($base?->draftRevision) {
                return $base->draftRevision;
            }
        }

        return $article->draftRevision()->firstOrFail();
    }
}
