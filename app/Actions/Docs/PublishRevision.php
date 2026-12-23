<?php

namespace App\Actions\Docs;

use App\Models\Article;
use App\Models\ArticleEdition;
use App\Models\ArticleRevision;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use App\Support\Docs\HelpCache;
use App\Support\Docs\MarkdownRenderer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Re-renders the chosen revision with the current safe renderer, checks it,
 * then switches the published pointer of the edition it belongs to (the
 * article itself, an earlier version or a translation). The public page,
 * search and table of contents all read from that one revision.
 */
class PublishRevision
{
    public function __construct(private MarkdownRenderer $renderer) {}

    public function handle(User $actor, Workspace $workspace, Article $article, ArticleRevision $revision): Article
    {
        abort_unless((int) $revision->article_id === (int) $article->getKey(), 404);

        if (trim($revision->title) === '' || trim($revision->markdown) === '') {
            throw ValidationException::withMessages(['revision' => 'Add a title and some text before publishing.']);
        }
        if ($article->isArchived()) {
            throw ValidationException::withMessages(['revision' => 'Restore the article before publishing it.']);
        }

        return DB::transaction(function () use ($actor, $workspace, $article, $revision) {
            $rendered = $this->renderer->render($revision->markdown);
            $revision->forceFill([
                'safe_html' => $rendered->html,
                'toc' => $rendered->toc,
                'search_text' => $rendered->text,
            ])->save();

            $edition = $revision->edition_id ? ArticleEdition::query()->whereKey($revision->edition_id)->firstOrFail() : null;
            if ($edition) {
                $edition->forceFill(['published_revision_id' => $revision->getKey(), 'published_at' => now()])->save();
            } else {
                $article->forceFill([
                    'state' => Article::PUBLISHED,
                    'published_revision_id' => $revision->getKey(),
                    'published_at' => now(),
                    'archived_at' => null,
                ])->save();
            }

            ActivityLogger::record($workspace, $actor, 'docs.article.published', $article, array_filter(['name' => $revision->title, 'kind' => 'v'.$revision->version, 'edition' => $edition?->label()]));
            HelpCache::bump($workspace);

            return $article;
        });
    }

    /** Takes one edition off the help center; its drafts stay. */
    public function unpublishEdition(User $actor, Workspace $workspace, Article $article, ArticleEdition $edition): void
    {
        abort_unless((int) $edition->article_id === (int) $article->getKey(), 404);

        DB::transaction(function () use ($actor, $workspace, $article, $edition) {
            $edition->forceFill(['published_revision_id' => null, 'published_at' => null])->save();
            ActivityLogger::record($workspace, $actor, 'docs.edition.unpublished', $article, ['name' => $edition->draftRevision?->title, 'edition' => $edition->label()]);
            HelpCache::bump($workspace);
        });
    }

    /** Archiving takes the article, in every edition, off every public page; restoring returns it as a draft. */
    public function archive(User $actor, Workspace $workspace, Article $article, bool $archived): void
    {
        DB::transaction(function () use ($actor, $workspace, $article, $archived) {
            $article->forceFill($archived
                ? ['state' => Article::ARCHIVED, 'archived_at' => now()]
                : ['state' => Article::DRAFT, 'archived_at' => null, 'published_revision_id' => null])->save();

            ActivityLogger::record($workspace, $actor, $archived ? 'docs.article.archived' : 'docs.article.restored', $article, ['name' => $article->draftRevision?->title]);
            HelpCache::bump($workspace);
        });
    }
}
