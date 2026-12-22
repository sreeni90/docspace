<?php

namespace App\Actions\Docs;

use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use App\Support\Docs\HelpCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves an article between categories and sets its position. The public URL
 * uses only the workspace-wide slug, so a move never breaks a link. The slug
 * itself can change only before the article is first published.
 */
class PlaceArticle
{
    public function handle(User $actor, Workspace $workspace, Article $article, Category $category, int $position, ?string $slug = null): Article
    {
        return DB::transaction(function () use ($actor, $workspace, $article, $category, $position, $slug) {
            if ($slug !== null && $slug !== $article->slug) {
                if ($article->published_at !== null) {
                    throw ValidationException::withMessages(['slug' => 'The address of a published article cannot change, so existing links keep working.']);
                }
                $normalized = Slugs::from($slug, 'article');
                if ($workspace->articles()->where('slug', $normalized)->whereKeyNot($article->getKey())->exists()) {
                    throw ValidationException::withMessages(['slug' => 'Another article already uses this address.']);
                }
                $article->slug = $normalized;
            }

            $moved = (int) $article->category_id !== (int) $category->getKey();
            $article->category_id = $category->getKey();
            $article->position = $position;
            $article->save();

            ActivityLogger::record($workspace, $actor, $moved ? 'docs.article.moved' : 'docs.article.placed', $article, ['name' => $category->title]);
            HelpCache::bump($workspace);

            return $article;
        });
    }
}
