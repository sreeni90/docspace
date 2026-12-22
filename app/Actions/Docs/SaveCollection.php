<?php

namespace App\Actions\Docs;

use App\Models\DocCollection;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use App\Support\Docs\HelpCache;
use Illuminate\Support\Facades\DB;

class SaveCollection
{
    /** @param array{title: string, slug?: ?string, description?: ?string, position?: ?int, visibility: string} $data */
    public function handle(User $actor, Workspace $workspace, array $data, ?DocCollection $collection = null): DocCollection
    {
        return DB::transaction(function () use ($actor, $workspace, $data, $collection) {
            $collection ??= new DocCollection;
            $base = Slugs::from($data['slug'] ?? '' ?: $data['title'], 'collection');

            $collection->fill([
                'title' => $data['title'],
                'slug' => Slugs::unique($workspace->docCollections()->getQuery(), $base, $collection->getKey()),
                'description' => $data['description'] ?? null,
                'position' => (int) ($data['position'] ?? 0),
                'visibility' => $data['visibility'],
            ]);
            $collection->workspace_id = $workspace->getKey();
            $event = $collection->exists ? 'docs.collection.updated' : 'docs.collection.created';
            $collection->save();

            ActivityLogger::record($workspace, $actor, $event, $collection, ['name' => $collection->title]);
            HelpCache::bump($workspace);

            return $collection;
        });
    }

    /** Archiving removes every article in the collection from public pages, search and the sitemap. */
    public function archive(User $actor, Workspace $workspace, DocCollection $collection, bool $archived): void
    {
        DB::transaction(function () use ($actor, $workspace, $collection, $archived) {
            $collection->forceFill(['archived_at' => $archived ? now() : null])->save();
            ActivityLogger::record($workspace, $actor, $archived ? 'docs.collection.archived' : 'docs.collection.restored', $collection, ['name' => $collection->title]);
            HelpCache::bump($workspace);
        });
    }
}
