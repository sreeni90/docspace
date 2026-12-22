<?php

namespace App\Http\Controllers\Docs;

use App\Actions\Docs\CreateArticle;
use App\Actions\Docs\PlaceArticle;
use App\Actions\Docs\PublishRevision;
use App\Actions\Docs\SaveDraft;
use App\Actions\Docs\StaleDraft;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Article;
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

        $draft = $record->draftRevision;
        $form = ['title' => $draft->title, 'meta_description' => $draft->meta_description, 'markdown' => $draft->markdown];
        $notice = null;

        // Load a kept copy of a stale save back into the editor, on top of the newest version.
        if ($request->filled('recovery')) {
            $recovery = $record->recoveries()->whereKey($request->integer('recovery'))->firstOrFail();
            $form = ['title' => $recovery->title, 'meta_description' => $recovery->meta_description, 'markdown' => $recovery->markdown];
            $notice = 'The recovery copy is loaded. Saving it replaces version '.$record->latestVersion().'; check the newer text first.';
        }

        return $this->editor($current, $record, $form, notice: $notice);
    }

    public function preview(Request $request, CurrentWorkspace $current, MarkdownRenderer $renderer, string $article): Response
    {
        $record = $this->find($current, $article);
        $this->authorize('docs.write', $current->workspace);
        $data = $request->validate($this->draftRules()) + ['meta_description' => null, 'markdown' => null];

        return $this->editor($current, $record, $data, preview: $renderer->render((string) ($data['markdown'] ?? '')), baseVersion: (int) $data['base_version']);
    }

    public function saveDraft(Request $request, CurrentWorkspace $current, SaveDraft $save, string $article): RedirectResponse|Response|JsonResponse
    {
        $record = $this->find($current, $article);
        $this->authorize('docs.write', $current->workspace);
        $data = $request->validate($this->draftRules());

        try {
            $revision = $save->handle($request->user(), $record, (int) $data['base_version'], $data);
        } catch (StaleDraft $stale) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'A newer version was saved.', 'current_version' => $stale->currentVersion, 'recovery_id' => $stale->recovery->id], 409);
            }

            $record->refresh();
            $draft = $record->draftRevision;

            return $this->editor($current, $record, ['title' => $draft->title, 'meta_description' => $draft->meta_description, 'markdown' => $draft->markdown], conflict: $stale->recovery, status: 409);
        }

        return redirect()->route('docs.articles.edit', [$current->workspace->slug, $record->id])
            ->with('status', 'Draft saved as version '.$revision->version.'.')->setStatusCode(303);
    }

    public function publish(Request $request, CurrentWorkspace $current, PublishRevision $publish, string $article): RedirectResponse
    {
        $record = $this->find($current, $article);
        $this->authorize('docs.publish', $current->workspace);
        $data = $request->validate(['revision_id' => ['required', 'integer']]);
        $revision = $record->revisions()->whereKey($data['revision_id'])->firstOrFail();

        $publish->handle($request->user(), $current->workspace, $record, $revision);

        return redirect()->route('docs.articles.edit', [$current->workspace->slug, $record->id])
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
            'title' => ['required', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'markdown' => ['nullable', 'string', 'max:'.MarkdownRenderer::MAX_LENGTH],
        ];
    }

    private function find(CurrentWorkspace $current, string $id): Article
    {
        return $current->workspace->articles()->whereKey($id)->with(['draftRevision.author', 'category.collection'])->firstOrFail();
    }

    private function editor(CurrentWorkspace $current, Article $article, array $form, $preview = null, ?ArticleRecovery $conflict = null, ?string $notice = null, ?int $baseVersion = null, int $status = 200): Response
    {
        $workspace = $current->workspace;

        return response()->view('docs.editor', [
            'workspace' => $workspace,
            'article' => $article,
            'form' => $form,
            'baseVersion' => $baseVersion ?? $article->latestVersion(),
            'preview' => $preview,
            'conflict' => $conflict,
            'notice' => $notice,
            'revisions' => $article->revisions()->with('author:id,name')->limit(20)->get(),
            'recoveries' => $article->recoveries()->with('author:id,name')->limit(10)->get(),
            'categories' => $workspace->categories()->with('collection')->orderBy('collection_id')->orderBy('position')->get(),
            'canPublish' => $current->role->atLeast(Role::Manager),
        ], $status);
    }
}
