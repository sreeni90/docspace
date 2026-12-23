@php
    $draft = $pointer->draftRevision;
    $editUrl = fn (array $extra = []) => route('docs.articles.edit', [$workspace->slug, $article->id] + ($edition ? ['edition' => $edition->id] : []) + $extra);
@endphp
<x-layouts.app :title="$form['title'] ?: 'Untitled article'">
    <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">
        <a class="link" href="{{ route('docs.library', $workspace->slug) }}">Library</a>
        › {{ $article->category->collection->title }} › {{ $article->category->title }}
        · <strong>{{ $article->stateLabel() }}</strong>
        @if ($edition)
            · Editing <strong>{{ $edition->label() }}</strong> ({{ $edition->isPublished() ? ($edition->hasUnpublishedChanges() ? 'published, with unpublished changes' : 'published') : 'not published' }})
        @endif
        @if ($article->isPublished() && $workspace->hasHelpCenter() && ! $article->category->collection->isArchived())
            · <a class="link" href="{{ route('help.article', [$workspace->help_slug, $article->slug]) }}">View live page</a>
            @if ($article->category->isPrivate())
                <span class="badge">Team only</span>
            @endif
        @endif
    </p>
    <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">
        Version {{ $article->latestVersion($edition) }}, last edited by {{ $draft->author?->name ?? 'a former member' }}
        <time datetime="{{ $draft->created_at?->toIso8601String() }}">{{ $draft->created_at?->diffForHumans() }}</time>.
    </p>

    @if ($conflict)
        <div role="alert" class="mb-4 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
            <p class="font-semibold">Someone saved a newer version while you were editing.</p>
            <p class="mt-1">Your text was not lost: it is kept as a recovery copy. The editor now shows version {{ $article->latestVersion($edition) }}. Compare the two, then <a class="link" href="{{ $editUrl(['recovery' => $conflict->id]) }}">load your copy</a> if it should win.</p>
            <details class="mt-2">
                <summary class="cursor-pointer">Show your recovery copy</summary>
                <label for="conflict-copy" class="sr-only">Your recovery copy</label>
                <textarea id="conflict-copy" readonly rows="10" class="field-input font-mono text-sm">{{ $conflict->markdown }}</textarea>
            </details>
        </div>
    @endif
    @if ($notice)
        <div role="status" class="mb-4 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">{{ $notice }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
        <div>
            <form method="POST" action="{{ route('docs.articles.draft', [$workspace->slug, $article->id]) }}" class="card">
                @csrf @method('PUT')
                <input type="hidden" name="base_version" value="{{ $baseVersion }}">
                @if ($edition)
                    <input type="hidden" name="edition_id" value="{{ $edition->id }}">
                @endif
                <x-field name="title" label="Page title" :value="$form['title']" required maxlength="160" />
                <x-field name="meta_description" label="Page description" :value="$form['meta_description']" maxlength="300" help="Shown in search results and link previews." />
                <div class="mb-4">
                    <label for="field-markdown" class="block text-sm font-medium">Body (Markdown)</label>
                    <textarea id="field-markdown" name="markdown" rows="18" class="field-input font-mono text-sm" aria-describedby="markdown-help" @error('markdown') aria-invalid="true" @enderror>{{ old('markdown', $form['markdown']) }}</textarea>
                    <p id="markdown-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Use ## for sections. Raw HTML is shown as text and unsafe links are removed.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <button class="btn-primary">Save draft</button>
                    <button class="btn-secondary" formaction="{{ route('docs.articles.preview', [$workspace->slug, $article->id]) }}" formmethod="POST" name="_method" value="POST">Preview</button>
                </div>
            </form>

            @if ($preview)
                <section aria-labelledby="preview-heading" class="card mt-6">
                    <h2 id="preview-heading" class="mb-4 text-sm font-semibold uppercase tracking-wide text-zinc-600 dark:text-zinc-400">Preview (not saved)</h2>
                    <h1 class="mb-4 text-2xl font-semibold break-words">{{ $form['title'] }}</h1>
                    <div class="doc-content">{!! $preview->html !!}</div>
                </section>
            @endif
        </div>

        <aside class="grid content-start gap-6" aria-label="Article settings">
            @if ($editions->isNotEmpty() || $missingVersions->isNotEmpty() || ! empty($missingLocales))
                <section class="card" aria-labelledby="editions-heading">
                    <h2 id="editions-heading" class="font-semibold">Versions and languages</h2>
                    <ul class="mt-2 grid gap-1 text-sm">
                        <li>
                            @if ($edition)
                                <a class="link" href="{{ route('docs.articles.edit', [$workspace->slug, $article->id]) }}">{{ $workspace->currentVersionLabel() }}, {{ config('docspace.locales.'.$workspace->helpLocale(), $workspace->helpLocale()) }} (main)</a>
                            @else
                                <strong aria-current="page">{{ $workspace->currentVersionLabel() }}, {{ config('docspace.locales.'.$workspace->helpLocale(), $workspace->helpLocale()) }} (main)</strong>
                            @endif
                            · {{ $article->isPublished() ? 'published' : 'not published' }}
                        </li>
                        @foreach ($editions as $item)
                            <li>
                                @if ($edition?->is($item))
                                    <strong aria-current="page">{{ $item->label() }}</strong>
                                @else
                                    <a class="link" href="{{ route('docs.articles.edit', [$workspace->slug, $article->id, 'edition' => $item->id]) }}">{{ $item->label() }}</a>
                                @endif
                                · {{ $item->isPublished() ? 'published' : 'not published' }}
                            </li>
                        @endforeach
                    </ul>
                    @foreach ($missingLocales as $code)
                        <form method="POST" action="{{ route('docs.articles.editions.store', [$workspace->slug, $article->id]) }}" class="mt-2">
                            @csrf
                            <input type="hidden" name="locale" value="{{ $code }}">
                            @if ($edition?->version_id)
                                <input type="hidden" name="version_id" value="{{ $edition->version_id }}">
                            @endif
                            <button class="btn-secondary w-full">{{ $edition?->version_id ? 'Translate version '.$edition->version->label.' into' : 'Translate into' }} <span lang="{{ $code }}">{{ config('docspace.locales.'.$code, $code) }}</span></button>
                        </form>
                    @endforeach
                    @foreach ($missingVersions as $version)
                        <form method="POST" action="{{ route('docs.articles.editions.store', [$workspace->slug, $article->id]) }}" class="mt-2">
                            @csrf
                            <input type="hidden" name="version_id" value="{{ $version->id }}">
                            <button class="btn-secondary w-full">Add to version {{ $version->label }}</button>
                        </form>
                    @endforeach
                </section>
            @endif

            @if ($canPublish)
                <section class="card" aria-labelledby="publish-heading">
                    <h2 id="publish-heading" class="font-semibold">Publish{{ $edition ? ': '.$edition->label() : '' }}</h2>
                    @if ($edition && ! $article->isPublished())
                        <p class="mt-1 text-sm text-zinc-700 dark:text-zinc-300">This edition shows in the help center once the main article is published too.</p>
                    @endif
                    @if ($article->isArchived())
                        <p class="mt-1 text-sm">Archived articles are not public.</p>
                    @else
                        <form method="POST" action="{{ route('docs.articles.publish', [$workspace->slug, $article->id]) }}" class="mt-2">
                            @csrf
                            <label for="publish-revision" class="block text-sm font-medium">Version to make live</label>
                            <select id="publish-revision" name="revision_id" class="field-input">
                                @foreach ($revisions as $revision)
                                    <option value="{{ $revision->id }}" @selected($revision->id === $pointer->draft_revision_id)>v{{ $revision->version }}{{ $revision->id === $pointer->published_revision_id ? ' (live)' : '' }} · {{ \Illuminate\Support\Str::limit($revision->title, 40) }}</option>
                                @endforeach
                            </select>
                            <button class="btn-primary mt-3 w-full">Publish</button>
                        </form>
                    @endif
                    @if ($edition)
                        @if ($edition->isPublished())
                            <form method="POST" action="{{ route('docs.articles.editions.unpublish', [$workspace->slug, $article->id, $edition->id]) }}" class="mt-3">
                                @csrf
                                <button class="btn-danger w-full">Take this edition offline</button>
                            </form>
                        @endif
                    @else
                        <form method="POST" action="{{ route('docs.articles.archive', [$workspace->slug, $article->id]) }}" class="mt-3">
                            @csrf
                            <input type="hidden" name="archived" value="{{ $article->isArchived() ? 0 : 1 }}">
                            <button class="{{ $article->isArchived() ? 'btn-secondary' : 'btn-danger' }} w-full">{{ $article->isArchived() ? 'Restore as draft' : 'Archive' }}</button>
                        </form>
                    @endif
                </section>

                <section class="card" aria-labelledby="placement-heading">
                    <h2 id="placement-heading" class="font-semibold">Placement</h2>
                    <form method="POST" action="{{ route('docs.articles.place', [$workspace->slug, $article->id]) }}" class="mt-2">
                        @csrf @method('PUT')
                        <div class="mb-4">
                            <label for="place-category" class="block text-sm font-medium">Category</label>
                            <select id="place-category" name="category_id" class="field-input">
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected($category->id === $article->category_id)>{{ $category->collection->title }} › {{ $category->title }}</option>
                                @endforeach
                            </select>
                        </div>
                        <x-field name="position" label="Position" type="number" min="0" :value="$article->position" id="place-position" />
                        @if ($edition)
                    <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">Category, position and address are shared by every edition.</p>
                @endif
                @if ($article->published_at === null)
                            <x-field name="slug" label="Address" :value="$article->slug" id="place-slug" maxlength="120" help="Locked after the first publication so links keep working." />
                        @else
                            <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">Address: /a/{{ $article->slug }} (locked; moving categories keeps this link).</p>
                        @endif
                        <button class="btn-secondary w-full">Save placement</button>
                    </form>
                </section>
            @endif

            <section class="card" aria-labelledby="history-heading">
                <h2 id="history-heading" class="font-semibold">History</h2>
                <ol class="mt-2 grid gap-1 text-sm">
                    @foreach ($revisions as $revision)
                        <li>v{{ $revision->version }} by {{ $revision->author?->name ?? 'a former member' }}, <time datetime="{{ $revision->created_at?->toIso8601String() }}">{{ $revision->created_at?->diffForHumans() }}</time>{{ $revision->id === $pointer->published_revision_id ? ' · live' : '' }}</li>
                    @endforeach
                </ol>
                @if ($recoveries->isNotEmpty())
                    <h3 class="mt-4 text-sm font-semibold">Recovery copies</h3>
                    <ul class="mt-1 grid gap-1 text-sm">
                        @foreach ($recoveries as $recovery)
                            <li><a class="link" href="{{ $editUrl(['recovery' => $recovery->id]) }}">From v{{ $recovery->base_version }}</a> by {{ $recovery->author?->name ?? 'a former member' }}, {{ $recovery->created_at?->diffForHumans() }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </aside>
    </div>
</x-layouts.app>
