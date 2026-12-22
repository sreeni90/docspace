<?php

namespace App\Actions\Docs;

use App\Models\Article;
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
 */
class SaveDraft
{
    public function __construct(private MarkdownRenderer $renderer) {}

    /** @param array{title: string, meta_description?: ?string, markdown?: ?string} $data */
    public function handle(User $actor, Article $article, int $baseVersion, array $data): ArticleRevision
    {
        $rendered = $this->renderer->render((string) ($data['markdown'] ?? ''));

        try {
            $result = DB::transaction(function () use ($actor, $article, $baseVersion, $data, $rendered) {
                Article::query()->whereKey($article->getKey())->lockForUpdate()->first();
                $current = (int) ArticleRevision::query()->where('article_id', $article->getKey())->max('version');

                if ($current !== $baseVersion) {
                    return $current;
                }

                $revision = $article->revisions()->create([
                    'author_id' => $actor->getKey(),
                    'version' => $current + 1,
                    'title' => $data['title'],
                    'meta_description' => $data['meta_description'] ?? null,
                    'markdown' => (string) ($data['markdown'] ?? ''),
                    'safe_html' => $rendered->html,
                    'toc' => $rendered->toc,
                    'search_text' => $rendered->text,
                ]);
                $article->forceFill(['draft_revision_id' => $revision->getKey()])->save();

                return $revision;
            });
        } catch (UniqueConstraintViolationException) {
            $result = (int) ArticleRevision::query()->where('article_id', $article->getKey())->max('version');
        }

        if (is_int($result)) {
            throw new StaleDraft($this->keep($actor, $article, $baseVersion, $data), $result);
        }

        return $result;
    }

    private function keep(User $actor, Article $article, int $baseVersion, array $data): ArticleRecovery
    {
        return ArticleRecovery::query()->create([
            'article_id' => $article->getKey(),
            'author_id' => $actor->getKey(),
            'base_version' => $baseVersion,
            'title' => $data['title'],
            'meta_description' => $data['meta_description'] ?? null,
            'markdown' => (string) ($data['markdown'] ?? ''),
        ]);
    }
}
