<?php

namespace App\Http\Controllers\Docs;

use App\Actions\Docs\CreateArticle;
use App\Actions\Docs\PlaceArticle;
use App\Actions\Docs\PublishRevision;
use App\Actions\Docs\SaveDraft;
use App\Actions\Docs\StaleDraft;
use App\Actions\Docs\StartEdition;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\ArticleEdition;
use App\Models\ArticleRecovery;
use App\Support\CurrentWorkspace;
use App\Support\Docs\MarkdownRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class ArticleController extends Controller
{
    public function store(Request $request, CurrentWorkspace $current, CreateArticle $create): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('docs.write', $workspace);
        // Own error bag: the library page has other forms with a title field.
        $data = $request->validateWithBag('newArticle', [
            'category_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:160'],
        ]);

        // Only categories of this workspace in collections that are not archived accept new articles.
        $category = $workspace->categories()->whereKey($data['category_id'])
            ->whereHas('collection', fn ($q) => $q->whereNull('archived_at'))->first();
        if (! $category) {
            return back()->withErrors(['category_id' => 'Choose a category in an active collection.'], 'newArticle')->withInput()->setStatusCode(303);
        }

        $article = $create->handle($request->user(), $workspace, $category, $data['title']);

        return redirect()->route('docs.articles.edit', [$workspace->slug, $article->id])->with('status', 'Draft started. Only your team can see it.')->setStatusCode(303);
    }

    public function edit(Request $request, CurrentWorkspace $current, string $article): Response
    {
        $record = $this->find($current, $article);
        $this->authorize('docs.write', $current->workspace);
        $edition = $this->edition($record, $request->query('edition'));

        $draft = ($edition ?? $record)->draftRevision;
        $form = ['title' => $draft->title, 'meta_description' => $draft->meta_description, 'markdown' => $draft->markdown];
        $notice = null;

        // Load a kept copy of a stale save back into the editor, on top of the newest version.
        if ($request->filled('recovery')) {
            $recovery = $record->recoveries()->whereKey($request->integer('recovery'))->firstOrFail();
            abort_unless((int) $recovery->edition_id === (int) $edition?->getKey(), 404);
            $form = ['title' => $recovery->title, 'meta_description' => $recovery->meta_description, 'markdown' => $recovery->markdown];
            $notice = 'The recovery copy is loaded. Saving it replaces version '.$record->latestVersion($edition).'; check the newer text first.';
        }

        return $this->editor($current, $record, $form, notice: $notice, edition: $edition);
    }

    /** Starts the article's text for an earlier version, a language, or both, as a private draft. */
    public function startEdition(Request $request, CurrentWorkspace $current, StartEdition $start, string $article): RedirectResponse
    {
        $record = $this->find($current, $article);
        $workspace = $current->workspace;
        $this->authorize('docs.write', $workspace);
        $data = $request->validate([
            'version_id' => ['nullable', 'integer'],
            'locale' => ['nullable', 'string', 'max:12'],
        ]);
        $version = isset($data['version_id']) ? $workspace->helpVersions()->whereKey($data['version_id'])->firstOrFail() : null;
        $locale = $this->allowedLocale($current, $data['locale'] ?? null);
        abort_if($version === null && $locale === null, 422);

        $edition = $start->handle($request->user(), $workspace, $record, $version, $locale);

        return redirect()->route('docs.articles.edit', [$workspace->slug, $record->id, 'edition' => $edition->id])
            ->with('status', $edition->label().': draft started. It is private until a manager publishes it.')->setStatusCode(303);
    }

    public function unpublishEdition(Request $request, CurrentWorkspace $current, PublishRevision $publish, string $article, string $edition): RedirectResponse
    {
        $record = $this->find($current, $article);
        $this->authorize('docs.publish', $current->workspace);
        $item = $record->editions()->whereKey($edition)->firstOrFail();

        $publish->unpublishEdition($request->user(), $current->workspace, $record, $item);

        return redirect()->route('docs.articles.edit', [$current->workspace->slug, $record->id, 'edition' => $item->id])
            ->with('status', $item->label().' is no longer shown in the help center.')->setStatusCode(303);
    }

    public function preview(Request $request, CurrentWorkspace $current, MarkdownRenderer $renderer, string $article): Response
    {
        $record = $this->find($current, $article);
        $this->authorize('docs.write', $current->workspace);
        $data = $request->validate($this->draftRules()) + ['meta_description' => null, 'markdown' => null];
        $edition = $this->edition($record, $data['edition_id'] ?? null);

        return $this->editor($current, $record, $data, preview: $renderer->render((string) ($data['markdown'] ?? '')), baseVersion: (int) $data['base_version'], edition: $edition);
    }

    public function saveDraft(Request $request, CurrentWorkspace $current, SaveDraft $save, string $article): RedirectResponse|Response|JsonResponse
    {
        $record = $this->find($current, $article);
        $this->authorize('docs.write', $current->workspace);
        $data = $request->validate($this->draftRules());
        $edition = $this->edition($record, $data['edition_id'] ?? null);

        try {
            $revision = $save->handle($request->user(), $record, (int) $data['base_version'], $data, $edition);
        } catch (StaleDraft $stale) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'A newer version was saved.', 'current_version' => $stale->currentVersion, 'recovery_id' => $stale->recovery->id], 409);
            }

            $record->refresh();
            $edition?->refresh();
            $draft = ($edition ?? $record)->draftRevision;

            return $this->editor($current, $record, ['title' => $draft->title, 'meta_description' => $draft->meta_description, 'markdown' => $draft->markdown], conflict: $stale->recovery, status: 409, edition: $edition);
        }

        return redirect()->route('docs.articles.edit', [$current->workspace->slug, $record->id] + ($edition ? ['edition' => $edition->id] : []))
            ->with('status', 'Draft saved as version '.$revision->version.'.')->setStatusCode(303);
    }

    public function publish(Request $request, CurrentWorkspace $current, PublishRevision $publish, string $article): RedirectResponse
    {
        $record = $this->find($current, $article);
        $this->authorize('docs.publish', $current->workspace);
        $data = $request->validate(['revision_id' => ['required', 'integer']]);
        $revision = $record->revisions()->whereKey($data['revision_id'])->firstOrFail();

        $publish->handle($request->user(), $current->workspace, $record, $revision);

        return redirect()->route('docs.articles.edit', [$current->workspace->slug, $record->id] + ($revision->edition_id ? ['edition' => $revision->edition_id] : []))
            ->with('status', 'Version '.$revision->version.' is now live.')->setStatusCode(303);
    }

    public function archive(Request $request, CurrentWorkspace $current, PublishRevision $publish, string $article): RedirectResponse
    {
        $record = $this->find($current, $article);
        $this->authorize('docs.publish', $current->workspace);
        $archived = (bool) $request->validate(['archived' => ['required', 'boolean']])['archived'];

        $publish->archive($request->user(), $current->workspace, $record, $archived);

        return redirect()->route('docs.articles.edit', [$current->workspace->slug, $record->id])
            ->with('status', $archived ? 'Article archived. It is no longer public.' : 'Article restored as a draft.')->setStatusCode(303);
    }

    public function place(Request $request, CurrentWorkspace $current, PlaceArticle $place, string $article): RedirectResponse
    {
        $record = $this->find($current, $article);
        $workspace = $current->workspace;
        $this->authorize('docs.library', $workspace);
        $data = $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('workspace_id', $workspace->getKey())],
            'position' => ['required', 'integer', 'min:0', 'max:100000'],
            'slug' => ['nullable', 'string', 'max:120'],
        ]);

        $category = $workspace->categories()->whereKey($data['category_id'])->firstOrFail();
        $place->handle($request->user(), $workspace, $record, $category, (int) $data['position'], $data['slug'] ?? null);

        return redirect()->route('docs.articles.edit', [$workspace->slug, $record->id])->with('status', 'Placement saved.')->setStatusCode(303);
    }

    private function draftRules(): array
    {
        return [
            'base_version' => ['required', 'integer', 'min:0'],
            'edition_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'markdown' => ['nullable', 'string', 'max:'.MarkdownRenderer::MAX_LENGTH],
        ];
    }

    /** An edition of this article, or null for the main edition. Another article's edition is a 404. */
    private function edition(Article $article, mixed $id): ?ArticleEdition
    {
        if ($id === null || $id === '') {
            return null;
        }

        return $article->editions()->whereKey((int) $id)->with(['draftRevision.author', 'version'])->firstOrFail();
    }

    /** One of the help center's other languages; the main language has no translation edition. */
    private function allowedLocale(CurrentWorkspace $current, ?string $locale): ?string
    {
        if ($locale === null || $locale === '') {
            return null;
        }
        abort_unless(in_array($locale, array_slice($current->workspace->helpLocales(), 1), true), 422);

        return $locale;
    }

    private function find(CurrentWorkspace $current, string $id): Article
    {
        return $current->workspace->articles()->whereKey($id)->with(['draftRevision.author', 'category.collection'])->firstOrFail();
    }

    private function editor(CurrentWorkspace $current, Article $article, array $form, $preview = null, ?ArticleRecovery $conflict = null, ?string $notice = null, ?int $baseVersion = null, int $status = 200, ?ArticleEdition $edition = null): Response
    {
        $workspace = $current->workspace;
        $editions = $article->editions()->with('version')->get();

        return response()->view('docs.editor', [
            'workspace' => $workspace,
            'article' => $article,
            'edition' => $edition,
            'pointer' => $edition ?? $article,
            'editions' => $editions->sortBy(fn (ArticleEdition $e) => [$e->version?->position ?? 0, $e->locale ?? ''])->values(),
            'missingVersions' => $workspace->helpVersions()->whereNotIn('id', $editions->whereNull('locale')->pluck('version_id')->filter())->get(),
            // Languages still to translate, for the version being edited.
            'missingLocales' => array_values(array_diff(
                array_slice($workspace->helpLocales(), 1),
                $editions->where('version_id', $edition?->version_id)->pluck('locale')->filter()->all(),
            )),
            'form' => $form,
            'baseVersion' => $baseVersion ?? $article->latestVersion($edition),
            'preview' => $preview,
            'conflict' => $conflict,
            'notice' => $notice,
            'revisions' => $article->revisionsOf($edition)->with('author:id,name')->limit(20)->get(),
            'recoveries' => $article->recoveries()->when($edition, fn ($q) => $q->where('edition_id', $edition->id), fn ($q) => $q->whereNull('edition_id'))->with('author:id,name')->limit(10)->get(),
            'categories' => $workspace->categories()->with('collection')->orderBy('collection_id')->orderBy('position')->get(),
            'canPublish' => $current->role->atLeast(Role::Manager),
        ], $status);
    }
}
