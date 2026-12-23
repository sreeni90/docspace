<?php

namespace App\Actions\Docs;

use App\Models\DocCollection;
use App\Models\DocTranslation;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use App\Support\Docs\HelpCache;
use Illuminate\Support\Facades\DB;

/** Saves a collection's and its categories' names in the help center's other languages. An empty name removes it. */
class SaveLabelTranslations
{
    /**
     * @param  array<string, array{title?: ?string, description?: ?string}>  $collectionLabels  by locale
     * @param  array<int, array<string, ?string>>  $categoryLabels  category id => locale => title
     */
    public function handle(User $actor, Workspace $workspace, DocCollection $collection, array $collectionLabels, array $categoryLabels): void
    {
        $locales = array_slice($workspace->helpLocales(), 1);
        $categoryIds = $collection->categories()->pluck('id')->map(fn ($id) => (int) $id)->all();

        DB::transaction(function () use ($actor, $workspace, $collection, $collectionLabels, $categoryLabels, $locales, $categoryIds) {
            foreach ($locales as $locale) {
                $label = $collectionLabels[$locale] ?? [];
                $this->put($workspace, 'collection', $collection->id, $locale, $label['title'] ?? null, $label['description'] ?? null);
                foreach ($categoryIds as $id) {
                    $this->put($workspace, 'category', $id, $locale, $categoryLabels[$id][$locale] ?? null, null);
                }
            }

            ActivityLogger::record($workspace, $actor, 'docs.collection.translated', $collection, ['name' => $collection->title]);
            HelpCache::bump($workspace);
        });
    }

    private function put(Workspace $workspace, string $type, int $id, string $locale, ?string $title, ?string $description): void
    {
        $query = DocTranslation::query()->where('subject_type', $type)->where('subject_id', $id)->where('locale', $locale);
        $title = trim((string) $title);
        if ($title === '') {
            $query->delete();

            return;
        }

        $row = $query->first() ?? new DocTranslation;
        $row->forceFill([
            'workspace_id' => $workspace->getKey(),
            'subject_type' => $type,
            'subject_id' => $id,
            'locale' => $locale,
            'title' => $title,
            'description' => trim((string) $description) ?: null,
        ])->save();
    }
}
