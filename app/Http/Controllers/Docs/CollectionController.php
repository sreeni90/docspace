<?php

namespace App\Http\Controllers\Docs;

use App\Actions\Docs\SaveCategory;
use App\Actions\Docs\SaveCollection;
use App\Actions\Docs\SaveLabelTranslations;
use App\Http\Controllers\Controller;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Managers organize navigation: collections, categories, positions and visibility. */
class CollectionController extends Controller
{
    private function rules(bool $collection): array
    {
        return array_filter([
            'title' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:80'],
            'description' => $collection ? ['nullable', 'string', 'max:300'] : null,
            'position' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'visibility' => ['required', 'in:public,private'],
        ]);
    }

    public function store(Request $request, CurrentWorkspace $current, SaveCollection $save): RedirectResponse
    {
        $this->authorize('docs.library', $current->workspace);
        $this->inBag('newCollection', fn () => $save->handle($request->user(), $current->workspace, $request->validate($this->rules(true))));

        return $this->back($current, 'Collection created.');
    }

    public function update(Request $request, CurrentWorkspace $current, SaveCollection $save, string $collection): RedirectResponse
    {
        $record = $current->workspace->docCollections()->whereKey($collection)->firstOrFail();
        $this->authorize('docs.library', $current->workspace);
        $this->inBag('collection'.$record->id, fn () => $save->handle($request->user(), $current->workspace, $request->validate($this->rules(true)), $record));

        return $this->back($current, 'Collection saved.');
    }

    public function archive(Request $request, CurrentWorkspace $current, SaveCollection $save, string $collection): RedirectResponse
    {
        $record = $current->workspace->docCollections()->whereKey($collection)->firstOrFail();
        $this->authorize('docs.library', $current->workspace);
        $archived = $request->validate(['archived' => ['required', 'boolean']])['archived'];
        $save->archive($request->user(), $current->workspace, $record, (bool) $archived);

        return $this->back($current, $archived ? 'Collection archived. Its articles are no longer public.' : 'Collection restored.');
    }

    public function storeCategory(Request $request, CurrentWorkspace $current, SaveCategory $save, string $collection): RedirectResponse
    {
        $record = $current->workspace->docCollections()->whereKey($collection)->firstOrFail();
        $this->authorize('docs.library', $current->workspace);
        $this->inBag('newCategory'.$record->id, fn () => $save->handle($request->user(), $current->workspace, $record, $request->validate($this->rules(false))));

        return $this->back($current, 'Category created.');
    }

    public function updateCategory(Request $request, CurrentWorkspace $current, SaveCategory $save, string $category): RedirectResponse
    {
        $record = $current->workspace->categories()->whereKey($category)->with('collection')->firstOrFail();
        $this->authorize('docs.library', $current->workspace);
        $this->inBag('category'.$record->id, fn () => $save->handle($request->user(), $current->workspace, $record->collection, $request->validate($this->rules(false)), $record));

        return $this->back($current, 'Category saved.');
    }

    /** Names of the collection and its categories in the help center's other languages. */
    public function translations(Request $request, CurrentWorkspace $current, SaveLabelTranslations $save, string $collection): RedirectResponse
    {
        $record = $current->workspace->docCollections()->whereKey($collection)->firstOrFail();
        $this->authorize('docs.library', $current->workspace);
        $data = $this->inBag('translations'.$record->id, fn () => $request->validate([
            'collection' => ['nullable', 'array'],
            'collection.*.title' => ['nullable', 'string', 'max:120'],
            'collection.*.description' => ['nullable', 'string', 'max:300'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['array'],
            'categories.*.*' => ['nullable', 'string', 'max:120'],
        ]));

        $save->handle($request->user(), $current->workspace, $record, $data['collection'] ?? [], $data['categories'] ?? []);

        return $this->back($current, 'Translated names saved.');
    }

    /**
     * The library page holds many small forms with the same field names. Each
     * keeps its errors in its own bag, so a message shows only in the form
     * that was sent.
     */
    private function inBag(string $bag, callable $work): mixed
    {
        try {
            return $work();
        } catch (ValidationException $e) {
            throw $e->errorBag($bag);
        }
    }

    private function back(CurrentWorkspace $current, string $status): RedirectResponse
    {
        return redirect()->route('docs.library', $current->workspace->slug)->with('status', $status)->setStatusCode(303);
    }
}
