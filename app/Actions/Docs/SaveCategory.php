<?php

namespace App\Actions\Docs;

use App\Models\Category;
use App\Models\DocCollection;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use App\Support\Docs\HelpCache;
use Illuminate\Support\Facades\DB;

class SaveCategory
{
    /** @param array{title: string, slug?: ?string, position?: ?int, visibility: string} $data */
    public function handle(User $actor, Workspace $workspace, DocCollection $collection, array $data, ?Category $category = null): Category
    {
        return DB::transaction(function () use ($actor, $workspace, $collection, $data, $category) {
            $category ??= new Category;
            $base = Slugs::from($data['slug'] ?? '' ?: $data['title'], 'category');

            $category->fill([
                'title' => $data['title'],
                'slug' => Slugs::unique(Category::query()->where('collection_id', $collection->getKey()), $base, $category->getKey()),
                'position' => (int) ($data['position'] ?? 0),
                'visibility' => $data['visibility'],
            ]);
            $category->workspace_id = $workspace->getKey();
            $category->collection_id = $collection->getKey();
            $event = $category->exists ? 'docs.category.updated' : 'docs.category.created';
            $category->save();

            ActivityLogger::record($workspace, $actor, $event, $category, ['name' => $category->title]);
            HelpCache::bump($workspace);

            return $category;
        });
    }
}
