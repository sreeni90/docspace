<?php

namespace App\Actions\Docs;

use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use App\Support\Docs\MarkdownRenderer;
use Illuminate\Support\Facades\DB;

/** Starts a private draft. Nothing is public until a manager publishes a revision. */
class CreateArticle
{
    public function __construct(private MarkdownRenderer $renderer) {}

    public function handle(User $actor, Workspace $workspace, Category $category, string $title): Article
    {
        return DB::transaction(function () use ($actor, $workspace, $category, $title) {
            $article = new Article;
            $article->workspace_id = $workspace->getKey();
            $article->category_id = $category->getKey();
            $article->slug = Slugs::unique($workspace->articles()->getQuery(), Slugs::from($title, 'article'));
            $article->position = (int) Article::query()->where('category_id', $category->getKey())->max('position') + 1;
            $article->state = Article::DRAFT;
            $article->created_by = $actor->getKey();
            $article->save();

            $rendered = $this->renderer->render('');
            $revision = $article->revisions()->create([
                'author_id' => $actor->getKey(),
                'version' => 1,
                'title' => $title,
                'meta_description' => null,
                'markdown' => '',
                'safe_html' => $rendered->html,
                'toc' => $rendered->toc,
                'search_text' => $rendered->text,
            ]);
            $article->forceFill(['draft_revision_id' => $revision->getKey()])->save();

            ActivityLogger::record($workspace, $actor, 'docs.article.created', $article, ['name' => $title]);

            return $article;
        });
    }
}
