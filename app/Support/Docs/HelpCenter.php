<?php

namespace App\Support\Docs;

use App\Models\Article;
use App\Models\ArticleEdition;
use App\Models\ArticleRevision;
use App\Models\Category;
use App\Models\DocCollection;
use App\Models\DocTranslation;
use App\Models\SearchMiss;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Read model for the help center. Every query goes through
 * Article::visibleIn() for the reader's context and the published revision
 * pointer, so drafts, archived collections and (for visitors) private
 * collections and categories never reach the page.
 */
class HelpCenter
{
    public const PER_PAGE = 10;

    public static function site(string $site): Workspace
    {
        return Workspace::query()->where('help_slug', $site)->whereNotNull('help_slug')->firstOrFail();
    }

    /**
     * The revision each visible article shows in this context, as article id
     * => revision id. In the current version that is the article's published
     * revision. An earlier version shows only the articles it holds, each with
     * its published edition for that version. In another language a published
     * translation of that text replaces it; without one the reader gets the
     * main language, with a note.
     *
     * @return array<int, int>
     */
    public function revisions(HelpContext $context): array
    {
        return HelpCache::remember($context, 'revisions', function () use ($context) {
            $editions = fn (?string $locale) => ArticleEdition::query()
                ->whereIn('article_id', $this->visible($context)->select('articles.id'))
                ->where('version_id', $context->version?->getKey())
                ->where('locale', $locale)
                ->whereNotNull('published_revision_id')
                ->pluck('published_revision_id', 'article_id')
                ->map(fn ($id) => (int) $id)->all();

            $map = $context->isCurrentVersion()
                ? $this->visible($context)->pluck('articles.published_revision_id', 'articles.id')->map(fn ($id) => (int) $id)->all()
                : $editions(null);

            if ($context->translation() !== null) {
                // array_replace keeps the keys (article ids) and lets the translation win.
                $map = array_replace($map, array_intersect_key($editions($context->translation()), $map));
            }

            return $map;
        });
    }

    /**
     * Translated collection and category names for the reader's language, as
     * "collection:1" => [title, description].
     *
     * @return array<string, array{title: string, description: ?string}>
     */
    private function labels(HelpContext $context): array
    {
        if ($context->translation() === null) {
            return [];
        }

        return DocTranslation::query()->where('workspace_id', $context->workspace->getKey())->where('locale', $context->translation())
            ->get()->mapWithKeys(fn (DocTranslation $t) => [$t->subject_type.':'.$t->subject_id => ['title' => $t->title, 'description' => $t->description]])
            ->all();
    }

    /** Collections with their visible categories and article titles, for the home page and navigation. */
    public function tree(HelpContext $context): array
    {
        $workspace = $context->workspace;

        return HelpCache::remember($context, 'tree', function () use ($context, $workspace) {
            $labels = $this->labels($context);
            $articles = $this->shown($context)
                ->orderBy('articles.position')->orderBy('articles.id')
                ->get(['articles.id', 'articles.slug', 'articles.category_id', 'pub.title as title'])
                ->groupBy('category_id');

            return $workspace->docCollections()->visibleTo($context->team)->ordered()
                ->with(['categories' => fn ($q) => $q->when(! $context->team, fn ($q) => $q->where('visibility', 'public'))])
                ->get()
                ->map(fn (DocCollection $c) => [
                    'slug' => $c->slug,
                    'title' => $labels['collection:'.$c->id]['title'] ?? $c->title,
                    'description' => isset($labels['collection:'.$c->id]) ? $labels['collection:'.$c->id]['description'] : $c->description,
                    'private' => $c->isPrivate(),
                    'categories' => $c->categories->map(fn (Category $cat) => [
                        'slug' => $cat->slug,
                        'title' => $labels['category:'.$cat->id]['title'] ?? $cat->title,
                        'private' => $c->isPrivate() || $cat->visibility === 'private',
                        'articles' => ($articles[$cat->id] ?? collect())->map(fn ($a) => ['slug' => $a->slug, 'title' => $a->title])->values()->all(),
                    ])->filter(fn ($cat) => $cat['articles'] !== [])->values()->all(),
                ])
                ->filter(fn ($c) => $c['categories'] !== [])
                ->values()
                ->all();
        });
    }

    /** Everything the reader page shows, taken from the one revision this context shows. */
    public function page(HelpContext $context, string $slug): ?array
    {
        return HelpCache::remember($context, 'article:'.$slug, function () use ($context, $slug) {
            $article = $this->visible($context)->where('articles.slug', $slug)->with(['category.collection'])->first();
            $revisionId = $article ? ($this->revisions($context)[$article->id] ?? null) : null;
            if (! $revisionId) {
                return null;
            }

            /** @var ArticleRevision $revision */
            $revision = ArticleRevision::query()->findOrFail($revisionId);
            $siblings = $this->shown($context)
                ->where('articles.category_id', $article->category_id)
                ->orderBy('articles.position')->orderBy('articles.id')
                ->get(['articles.id', 'articles.slug', 'pub.title as title'])
                ->values();
            $index = $siblings->search(fn ($s) => (int) $s->id === (int) $article->id);
            $neighbour = fn ($s) => $s ? ['slug' => $s->slug, 'title' => $s->title] : null;
            $edition = $revision->edition_id ? ArticleEdition::query()->find($revision->edition_id) : null;
            $labels = $this->labels($context);
            $collection = $article->category->collection;
            // The language of the text shown: the reader's, or the main one when no translation is published.
            $contentLocale = $edition?->locale ?? $context->workspace->helpLocale();

            return [
                'article_id' => $article->id,
                'revision_id' => $revision->id,
                'slug' => $article->slug,
                'title' => $revision->title,
                'description' => $revision->meta_description,
                'html' => $revision->safe_html,
                'toc' => $revision->toc,
                'updated' => ($edition?->published_at ?? $article->published_at)?->toIso8601String(),
                'private' => $article->category->isPrivate(),
                // Earlier versions that also hold this guide, for the version picker.
                'versions' => ArticleEdition::query()->where('article_id', $article->id)->whereNotNull('version_id')
                    ->whereNull('locale')->whereNotNull('published_revision_id')->pluck('version_id')->map(fn ($id) => (int) $id)->all(),
                'locale' => $contentLocale,
                'translated' => $contentLocale === $context->locale,
                // Languages with this guide in the current version, for hreflang links.
                'languages' => $context->isCurrentVersion() ? [$context->workspace->helpLocale(), ...ArticleEdition::query()
                    ->where('article_id', $article->id)->whereNull('version_id')->whereNotNull('locale')->whereNotNull('published_revision_id')
                    ->whereIn('locale', $context->workspace->helpLocales())->orderBy('locale')->pluck('locale')->all()] : [],
                'collection' => ['slug' => $collection->slug, 'title' => $labels['collection:'.$collection->id]['title'] ?? $collection->title],
                'category' => ['slug' => $article->category->slug, 'title' => $labels['category:'.$article->category->id]['title'] ?? $article->category->title],
                'previous' => $index === false ? null : $neighbour($siblings->get($index - 1)),
                'next' => $index === false ? null : $neighbour($siblings->get($index + 1)),
            ];
        });
    }

    /**
     * Matches published titles first, then published body text, of the
     * revisions this context shows. Drafts are never joined, so their words
     * cannot appear in results or snippets.
     */
    public function search(HelpContext $context, string $term, int $page = 1): LengthAwarePaginator
    {
        $like = SearchQuery::like($term);

        $query = $this->shown($context)
            ->where(fn (Builder $q) => $q
                ->whereRaw("pub.title LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("pub.search_text LIKE ? ESCAPE '!'", [$like]))
            ->select(['articles.id', 'articles.slug', 'pub.title as title', 'pub.search_text as text', 'pub.meta_description as description'])
            ->selectRaw("CASE WHEN pub.title LIKE ? ESCAPE '!' THEN 0 ELSE 1 END as title_rank", [$like])
            ->orderBy('title_rank')->orderBy('pub.title')->orderBy('articles.id');

        $results = $query->paginate(self::PER_PAGE, ['*'], 'page', $page);
        $results->getCollection()->transform(fn ($row) => [
            'slug' => $row->slug,
            'title' => $row->title,
            'snippet' => SearchQuery::snippet((string) $row->text, $term),
            'title_match' => (int) $row->title_rank === 0,
        ]);

        return $results;
    }

    /** Counts a no-result query after masking personal details. */
    public function recordMiss(Workspace $workspace, string $term): void
    {
        $masked = SearchQuery::sanitizeForReview($term);
        if (mb_strlen($masked) < 3) {
            return;
        }

        $now = now();
        SearchMiss::query()->upsert([[
            'workspace_id' => $workspace->getKey(),
            'day_utc' => now('UTC')->toDateString(),
            'query_hash' => hash('sha256', $masked),
            'query' => $masked,
            'count' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['workspace_id', 'day_utc', 'query_hash'], ['count' => DB::raw('count + 1'), 'updated_at' => $now]);
    }

    /**
     * Public articles of the current version only, whoever asks: the sitemap
     * is for search engines. Each published translation has its own entry.
     *
     * @return list<array{slug: string, updated: ?string, lang: ?string}>
     */
    public function sitemap(Workspace $workspace): array
    {
        $context = HelpContext::visitor($workspace);

        return HelpCache::remember($context, 'sitemap', function () use ($context, $workspace) {
            $entries = $this->shown($context)->orderBy('articles.id')->get(['articles.slug', 'articles.published_at'])
                ->map(fn (Article $a) => ['slug' => $a->slug, 'updated' => $a->published_at?->toAtomString(), 'lang' => null])
                ->all();

            $translations = ArticleEdition::query()->join('articles', 'articles.id', '=', 'article_editions.article_id')
                ->whereIn('article_editions.article_id', $this->visible($context)->select('articles.id'))
                ->whereNull('article_editions.version_id')->whereNotNull('article_editions.published_revision_id')
                ->whereIn('article_editions.locale', array_slice($workspace->helpLocales(), 1))
                ->orderBy('articles.id')->orderBy('article_editions.locale')
                ->get(['articles.slug', 'article_editions.locale', 'article_editions.published_at']);
            foreach ($translations as $t) {
                $entries[] = ['slug' => $t->slug, 'updated' => $t->published_at?->toAtomString(), 'lang' => $t->locale];
            }

            return $entries;
        });
    }

    public function visibleArticle(HelpContext $context, string $slug): ?Article
    {
        $article = $this->visible($context)->where('articles.slug', $slug)->first(['articles.*']);

        return $article && isset($this->revisions($context)[$article->id]) ? $article : null;
    }

    /** Visible articles joined to the revision this context shows, as "pub". */
    private function shown(HelpContext $context): Builder
    {
        return $this->visible($context)
            ->join('article_revisions as pub', 'pub.article_id', '=', 'articles.id')
            ->whereIn('pub.id', array_values($this->revisions($context)));
    }

    private function visible(HelpContext $context): Builder
    {
        return Article::query()->visibleIn($context->workspace, $context->team);
    }
}
