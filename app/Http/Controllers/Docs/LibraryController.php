<?php

namespace App\Http\Controllers\Docs;

use App\Actions\Docs\ManageVersions;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\DocTranslation;
use App\Support\ActivityLogger;
use App\Support\CurrentWorkspace;
use App\Support\Docs\HelpCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LibraryController extends Controller
{
    public function index(CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('docs.write', $workspace);

        $collections = $workspace->docCollections()->ordered()
            ->with(['categories.articles' => fn ($q) => $q->with(['draftRevision:id,title,author_id,created_at', 'draftRevision.author:id,name'])])
            ->get();

        return view('docs.library', [
            'workspace' => $workspace,
            'collections' => $collections,
            'canManage' => $current->role->atLeast(Role::Manager),
            'writableCategories' => $collections->whereNull('archived_at')->flatMap->categories,
            'extraLocales' => array_slice($workspace->helpLocales(), 1),
            'translations' => DocTranslation::query()->where('workspace_id', $workspace->getKey())->get()
                ->keyBy(fn ($t) => $t->subject_type.':'.$t->subject_id.':'.$t->locale),
            'versions' => $workspace->helpVersions()->withCount(['editions' => fn ($q) => $q->whereNull('locale')->whereNotNull('published_revision_id')])->get(),
        ]);
    }

    /** The public help center address and title. Clearing the address takes the help center offline. */
    public function settings(Request $request, CurrentWorkspace $current, ManageVersions $versions): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('docs.library', $workspace);

        $request->merge(['help_slug' => $request->filled('help_slug') ? Str::slug((string) $request->input('help_slug')) : null]);
        $data = $request->validate([
            'help_slug' => ['nullable', 'string', 'min:3', 'max:64', Rule::unique('workspaces', 'help_slug')->ignore($workspace->getKey())],
            'help_title' => ['nullable', 'string', 'max:120'],
            'help_version_label' => ['nullable', 'string', 'max:40'],
            'help_locale' => ['nullable', 'string', Rule::in(array_keys(config('docspace.locales')))],
            'help_locales' => ['nullable', 'array', 'max:'.config('docspace.max_extra_locales')],
            'help_locales.*' => ['string', 'distinct', Rule::in(array_keys(config('docspace.locales')))],
        ]);
        $data['help_locale'] ??= $workspace->helpLocale();
        $extra = array_values(array_diff($data['help_locales'] ?? [], [$data['help_locale']]));

        // Translations stay stored when a language is switched off, and come back when it is switched on again.
        $workspace->forceFill([
            'help_slug' => $data['help_slug'] ?? null,
            'help_title' => $data['help_title'] ?? null,
            'help_locale' => $data['help_locale'],
            'help_locales' => $extra ?: null,
        ])->save();
        if ($request->has('help_version_label')) {
            $versions->setCurrentLabel($request->user(), $workspace, $data['help_version_label'] ?? null);
        }
        ActivityLogger::record($workspace, $request->user(), 'docs.help_center.updated', $workspace, ['fields' => ['help_slug', 'help_title', 'help_version_label', 'help_locale', 'help_locales']]);
        HelpCache::bump($workspace);

        return redirect()->route('docs.library', $workspace->slug)->with('status', 'Help center settings saved.')->setStatusCode(303);
    }
}
