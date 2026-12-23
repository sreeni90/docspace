<?php

namespace App\Actions\Docs;

use App\Models\Article;
use App\Models\ArticleEdition;
use App\Models\ArticleRecovery;
use App\Models\ArticleRevision;
use App\Models\User;
use App\Support\Docs\MarkdownRenderer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Saves a new private revision with an optimistic version check. The editor
 * sends the version it loaded; if someone saved since, the text is kept as a
 * recovery copy and StaleDraft is thrown (409). The article row is locked and
 * (article_id, version) is unique, so two simultaneous saves cannot both win.
 * Each edition (an earlier version or a translation) has its own draft and
 * its own check; version numbers count across the whole article.
 */
class SaveDraft
{
    public function __construct(private MarkdownRenderer $renderer) {}

    /** @param array{title: string, meta_description?: ?string, markdown?: ?string} $data */
    public function handle(User $actor, Article $article, int $baseVersion, array $data, ?ArticleEdition $edition = null): ArticleRevision
    {
        abort_if($edition && (int) $edition->article_id !== (int) $article->getKey(), 404);
        $rendered = $this->renderer->render((string) ($data['markdown'] ?? ''));

        try {
            $result = DB::transaction(function () use ($actor, $article, $baseVersion, $data, $rendered, $edition) {
                Article::query()->whereKey($article->getKey())->lockForUpdate()->first();
                $current = $article->latestVersion($edition);

                if ($current !== $baseVersion) {
                    return $current;
                }

                $revision = $article->revisions()->create([
                    'edition_id' => $edition?->getKey(),
                    'author_id' => $actor->getKey(),
                    'version' => (int) ArticleRevision::query()->where('article_id', $article->getKey())->max('version') + 1,
                    'title' => $data['title'],
                    'meta_description' => $data['meta_description'] ?? null,
                    'markdown' => (string) ($data['markdown'] ?? ''),
                    'safe_html' => $rendered->html,
                    'toc' => $rendered->toc,
                    'search_text' => $rendered->text,
                ]);
                ($edition ?? $article)->forceFill(['draft_revision_id' => $revision->getKey()])->save();

                return $revision;
            });
        } catch (UniqueConstraintViolationException) {
            $result = $article->latestVersion($edition);
        }

        if (is_int($result)) {
            throw new StaleDraft($this->keep($actor, $article, $baseVersion, $data, $edition), $result);
        }

        return $result;
    }

    private function keep(User $actor, Article $article, int $baseVersion, array $data, ?ArticleEdition $edition): ArticleRecovery
    {
        return ArticleRecovery::query()->create([
            'article_id' => $article->getKey(),
            'edition_id' => $edition?->getKey(),
            'author_id' => $actor->getKey(),
            'base_version' => $baseVersion,
            'title' => $data['title'],
            'meta_description' => $data['meta_description'] ?? null,
            'markdown' => (string) ($data['markdown'] ?? ''),
        ]);
    }
}
