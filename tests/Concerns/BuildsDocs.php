<?php

namespace Tests\Concerns;

use App\Actions\Docs\CreateArticle;
use App\Actions\Docs\PublishRevision;
use App\Actions\Docs\SaveCategory;
use App\Actions\Docs\SaveCollection;
use App\Actions\Docs\SaveDraft;
use App\Models\Article;
use App\Models\Category;
use App\Models\DocCollection;
use App\Models\User;
use App\Models\Workspace;

trait BuildsDocs
{
    protected function helpCenter(string $helpSlug = 'acme-help', array $attributes = []): Workspace
    {
        $workspace = Workspace::factory()->create($attributes);
        $workspace->forceFill(['help_slug' => $helpSlug, 'help_title' => 'Acme Help'])->save();

        return $workspace;
    }

    protected function collection(Workspace $workspace, string $title = 'Installation', string $visibility = 'public', int $position = 0): DocCollection
    {
        return app(SaveCollection::class)->handle($workspace->owner, $workspace, ['title' => $title, 'visibility' => $visibility, 'position' => $position]);
    }

    protected function category(Workspace $workspace, DocCollection $collection, string $title = 'Getting started', string $visibility = 'public', int $position = 0): Category
    {
        return app(SaveCategory::class)->handle($workspace->owner, $workspace, $collection, ['title' => $title, 'visibility' => $visibility, 'position' => $position]);
    }

    protected function draftArticle(Workspace $workspace, Category $category, string $title, string $markdown = '', ?User $author = null, ?string $description = null): Article
    {
        $author ??= $workspace->owner;
        $article = app(CreateArticle::class)->handle($author, $workspace, $category, $title);
        if ($markdown !== '' || $description !== null) {
            app(SaveDraft::class)->handle($author, $article, $article->latestVersion(), ['title' => $title, 'markdown' => $markdown, 'meta_description' => $description]);
        }

        return $article->refresh();
    }

    protected function publishedArticle(Workspace $workspace, Category $category, string $title, string $markdown, ?string $description = null): Article
    {
        $article = $this->draftArticle($workspace, $category, $title, $markdown, description: $description);

        return $this->publish($workspace, $article);
    }

    protected function publish(Workspace $workspace, Article $article): Article
    {
        app(PublishRevision::class)->handle($workspace->owner, $workspace->refresh(), $article, $article->draftRevision()->firstOrFail());

        return $article->refresh();
    }

    protected function editDraft(Article $article, string $title, string $markdown, ?User $author = null): Article
    {
        app(SaveDraft::class)->handle($author ?? $article->workspace->owner, $article, $article->latestVersion(), ['title' => $title, 'markdown' => $markdown]);

        return $article->refresh();
    }
}
