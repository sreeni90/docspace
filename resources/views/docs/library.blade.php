<x-layouts.app title="Library">
    <section aria-labelledby="help-center" class="card mb-6">
        <h2 id="help-center" class="text-lg font-semibold">Public help center</h2>
        @if ($workspace->hasHelpCenter())
            <p class="mt-1 text-sm text-zinc-700 dark:text-zinc-300">Live at <a class="link break-all" href="{{ route('help.home', $workspace->help_slug) }}">{{ route('help.home', $workspace->help_slug) }}</a>. Visitors see published articles in public collections and categories. Private ones are shown only to people who sign in as members or readers of this workspace; invite readers on the Members page.</p>
        @else
            <p class="mt-1 text-sm text-zinc-700 dark:text-zinc-300">The help center is offline. {{ $canManage ? 'Choose an address to publish it.' : 'A manager can choose an address to publish it.' }}</p>
        @endif
        @if ($canManage)
            <form method="POST" action="{{ route('docs.settings', $workspace->slug) }}" class="mt-4 grid gap-x-4 sm:grid-cols-2">
                @csrf @method('PUT')
                <x-field name="help_slug" label="Help center address" :value="$workspace->help_slug" help="Lowercase letters, numbers and dashes. Leave empty to take the help center offline." maxlength="64" />
                <x-field name="help_title" label="Help center title" :value="$workspace->help_title" :help="'Shown to visitors. Defaults to '.$workspace->name.' Help.'" maxlength="120" />
                <x-field name="help_version_label" label="Current version name" :value="$workspace->help_version_label" help="For example 3.x. Shown in the version picker once you keep an earlier version. Defaults to Latest." maxlength="40" />
                <div class="mb-4">
                    <label for="field-help_locale" class="block text-sm font-medium">Articles are written in</label>
                    <select id="field-help_locale" name="help_locale" class="field-input" aria-describedby="field-help_locale-help">
                        @foreach (config('docspace.locales') as $code => $name)
                            <option value="{{ $code }}" lang="{{ $code }}" @selected(old('help_locale', $workspace->helpLocale()) === $code)>{{ $name }}</option>
                        @endforeach
                    </select>
                    <p id="field-help_locale-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">The main language. Readers who pick another language see a translation when one is published, otherwise this one.</p>
                </div>
                <fieldset class="mb-4 sm:col-span-2" aria-describedby="help-locales-help">
                    <legend class="block text-sm font-medium">Other languages readers can pick</legend>
                    <div class="mt-2 flex flex-wrap gap-x-4 gap-y-2">
                        @foreach (config('docspace.locales') as $code => $name)
                            <span class="inline-flex min-h-11 items-center gap-2 text-sm"><input id="help-locale-{{ $code }}" type="checkbox" name="help_locales[]" value="{{ $code }}" @checked(in_array($code, old('help_locales', $extraLocales), true))> <label for="help-locale-{{ $code }}" lang="{{ $code }}">{{ $name }}</label></span>
                        @endforeach
                    </div>
                    <p id="help-locales-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Up to {{ config('docspace.max_extra_locales') }}. Translate each article from its editor. The help center's own buttons and headings are translated for English, Español and हिन्दी; with other languages they stay in English.</p>
                    @error('help_locales') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                </fieldset>
                <div><button class="btn-secondary">Save help center</button></div>
            </form>
        @endif
    </section>

    @if ($canManage || $versions->isNotEmpty())
        <section id="versions" aria-labelledby="versions-heading" class="card mb-6">
            <h2 id="versions-heading" class="text-lg font-semibold">Versions</h2>
            <p class="mt-1 text-sm text-zinc-700 dark:text-zinc-300">
                The library always holds the current version, {{ $workspace->currentVersionLabel() }}. Before a release changes the guides, keep a copy of today's published guides as an earlier version. Readers pick a version in the help center; each earlier version shows the guides it holds, and you can still fix them in the editor.
            </p>
            @if ($versions->isNotEmpty())
                <ul class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($versions as $version)
                        <li class="py-3">
                            <p class="break-words"><strong>{{ $version->label }}</strong> <span class="text-sm text-zinc-600 dark:text-zinc-400">· {{ $version->editions_count }} {{ \Illuminate\Support\Str::plural('guide', $version->editions_count) }} · ?v={{ $version->slug }}</span></p>
                            @if ($canManage)
                                <details class="mt-1" @if ($errors->getBag('version'.$version->id)->any()) open @endif>
                                    <summary class="cursor-pointer text-sm link">Rename or delete {{ $version->label }}</summary>
                                    <form method="POST" action="{{ route('docs.versions.update', [$workspace->slug, $version->id]) }}" class="mt-2 grid gap-x-4 sm:grid-cols-2">
                                        @csrf @method('PUT')
                                        <x-field name="label" label="Name" :value="$version->label" :id="'version-label-'.$version->id" :bag="'version'.$version->id" required maxlength="40" help="Links keep working: the address stays the same." />
                                        <div><button class="btn-secondary">Rename version</button></div>
                                    </form>
                                    <form method="POST" action="{{ route('docs.versions.destroy', [$workspace->slug, $version->id]) }}" class="mt-2 grid gap-x-4 sm:grid-cols-2">
                                        @csrf @method('DELETE')
                                        <x-field name="confirm_label" label="Type the version name to delete it" :id="'version-confirm-'.$version->id" :bag="'version'.$version->id" required maxlength="40" help="Deletes this version's guides and their history. The current version is not affected." />
                                        <div><button class="btn-danger">Delete version</button></div>
                                    </form>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($canManage)
                <form method="POST" action="{{ route('docs.versions.store', $workspace->slug) }}" class="mt-4 grid gap-x-4 sm:grid-cols-2">
                    @csrf
                    <x-field name="label" label="Keep today's guides as version" id="new-version-label" bag="newVersion" required maxlength="40" help="For example 2.x. Copies every published guide into that version." />
                    <div><button class="btn-secondary">Keep as earlier version</button></div>
                </form>
            @endif
        </section>
    @endif

    @if ($writableCategories->isNotEmpty())
        <section aria-labelledby="new-article" class="card mb-6">
            <h2 id="new-article" class="text-lg font-semibold">Start an article</h2>
            <p class="mt-1 text-sm text-zinc-700 dark:text-zinc-300">New articles are private drafts until a manager publishes them.</p>
            <form method="POST" action="{{ route('docs.articles.store', $workspace->slug) }}" class="mt-4 grid gap-x-4 sm:grid-cols-2">
                @csrf
                <x-field name="title" label="Title" maxlength="160" required bag="newArticle" />
                <div class="mb-4">
                    <label for="field-category_id" class="block text-sm font-medium">Category</label>
                    <select id="field-category_id" name="category_id" class="field-input" required>
                        @foreach ($writableCategories as $category)
                            <option value="{{ $category->id }}" @selected(old('category_id') == $category->id)>{{ $category->collection->title }} › {{ $category->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div><button class="btn-primary">Start draft</button></div>
            </form>
        </section>
    @endif

    <h2 class="mb-3 text-lg font-semibold">Collections</h2>
    @forelse ($collections as $collection)
        <section class="card mb-4" aria-labelledby="collection-{{ $collection->id }}">
            <div class="flex flex-wrap items-baseline gap-2">
                <h3 id="collection-{{ $collection->id }}" class="text-base font-semibold break-words">{{ $collection->title }}</h3>
                <span class="text-sm text-zinc-600 dark:text-zinc-400">
                    {{ $collection->isArchived() ? 'Archived' : ucfirst($collection->visibility) }} · position {{ $collection->position }} · /c/{{ $collection->slug }}
                </span>
            </div>
            @if ($collection->description)
                <p class="mt-1 text-sm text-zinc-700 dark:text-zinc-300">{{ $collection->description }}</p>
            @endif

            @forelse ($collection->categories as $category)
                <div class="mt-4">
                    <h4 class="font-medium break-words">{{ $category->title }} <span class="text-sm font-normal text-zinc-600 dark:text-zinc-400">{{ ucfirst($category->visibility) }} · position {{ $category->position }}</span></h4>
                    @if ($category->articles->isEmpty())
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">No articles yet.</p>
                    @else
                        <ul class="mt-1 divide-y divide-zinc-200 dark:divide-zinc-700">
                            @foreach ($category->articles as $article)
                                <li class="flex flex-wrap items-baseline justify-between gap-2 py-2">
                                    <a class="link break-words" href="{{ route('docs.articles.edit', [$workspace->slug, $article->id]) }}">{{ $article->draftRevision?->title }}</a>
                                    <span class="text-sm text-zinc-600 dark:text-zinc-400">{{ $article->stateLabel() }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($canManage)
                        <details class="mt-2" @if ($errors->getBag('category'.$category->id)->any()) open @endif>
                            <summary class="cursor-pointer text-sm link">Edit category</summary>
                            <form method="POST" action="{{ route('docs.categories.update', [$workspace->slug, $category->id]) }}" class="mt-2 grid gap-x-4 sm:grid-cols-2">
                                @csrf @method('PUT')
                                <x-field name="title" label="Title" :value="$category->title" :id="'cat-title-'.$category->id" :bag="'category'.$category->id" required maxlength="120" />
                                <x-field name="slug" label="Slug" :value="$category->slug" :id="'cat-slug-'.$category->id" :bag="'category'.$category->id" maxlength="80" />
                                <x-field name="position" label="Position" type="number" min="0" :value="$category->position" :id="'cat-position-'.$category->id" :bag="'category'.$category->id" />
                                @include('docs.partials.visibility', ['id' => 'cat-visibility-'.$category->id, 'value' => $category->visibility])
                                <div><button class="btn-secondary">Save category</button></div>
                            </form>
                        </details>
                    @endif
                </div>
            @empty
                <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">No categories yet.</p>
            @endforelse

            @if ($canManage)
                <div class="mt-4 grid gap-4 border-t border-zinc-200 pt-4 dark:border-zinc-700 lg:grid-cols-2">
                    <details @if ($errors->getBag('newCategory'.$collection->id)->any()) open @endif>
                        <summary class="cursor-pointer text-sm link">Add a category</summary>
                        <form method="POST" action="{{ route('docs.categories.store', [$workspace->slug, $collection->id]) }}" class="mt-2">
                            @csrf
                            <x-field name="title" label="Title" :id="'new-cat-title-'.$collection->id" :bag="'newCategory'.$collection->id" required maxlength="120" />
                            <x-field name="position" label="Position" type="number" min="0" value="0" :id="'new-cat-position-'.$collection->id" :bag="'newCategory'.$collection->id" />
                            @include('docs.partials.visibility', ['id' => 'new-cat-visibility-'.$collection->id, 'value' => 'public'])
                            <button class="btn-secondary">Add category</button>
                        </form>
                    </details>
                    @if ($extraLocales !== [])
                        <details class="lg:col-span-2" @if ($errors->getBag('translations'.$collection->id)->any()) open @endif>
                            <summary class="cursor-pointer text-sm link">Translate names</summary>
                            <form method="POST" action="{{ route('docs.collections.translations', [$workspace->slug, $collection->id]) }}" class="mt-2">
                                @csrf @method('PUT')
                                @foreach ($extraLocales as $code)
                                    @php($t = $translations->get('collection:'.$collection->id.':'.$code))
                                    <fieldset class="mb-4 grid gap-x-4 sm:grid-cols-2" lang="{{ $code }}">
                                        <legend class="mb-2 text-sm font-semibold">{{ config('docspace.locales.'.$code, $code) }}</legend>
                                        <x-field :name="'collection['.$code.'][title]'" :label="'Collection title ('.$collection->title.')'" :value="$t?->title" :id="'tr-col-'.$collection->id.'-'.$code" :bag="'translations'.$collection->id" maxlength="120" />
                                        <x-field :name="'collection['.$code.'][description]'" label="Collection description" :value="$t?->description" :id="'tr-col-desc-'.$collection->id.'-'.$code" :bag="'translations'.$collection->id" maxlength="300" />
                                        @foreach ($collection->categories as $category)
                                            <x-field :name="'categories['.$category->id.']['.$code.']'" :label="'Category title ('.$category->title.')'" :value="$translations->get('category:'.$category->id.':'.$code)?->title" :id="'tr-cat-'.$category->id.'-'.$code" :bag="'translations'.$collection->id" maxlength="120" />
                                        @endforeach
                                    </fieldset>
                                @endforeach
                                <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-400">Leave a name empty to show the original.</p>
                                <button class="btn-secondary">Save translated names</button>
                            </form>
                        </details>
                    @endif
                    <details @if ($errors->getBag('collection'.$collection->id)->any()) open @endif>
                        <summary class="cursor-pointer text-sm link">Edit or archive collection</summary>
                        <form method="POST" action="{{ route('docs.collections.update', [$workspace->slug, $collection->id]) }}" class="mt-2">
                            @csrf @method('PUT')
                            <x-field name="title" label="Title" :value="$collection->title" :id="'col-title-'.$collection->id" :bag="'collection'.$collection->id" required maxlength="120" />
                            <x-field name="slug" label="Slug" :value="$collection->slug" :id="'col-slug-'.$collection->id" :bag="'collection'.$collection->id" maxlength="80" />
                            <x-field name="description" label="Description" :value="$collection->description" :id="'col-description-'.$collection->id" :bag="'collection'.$collection->id" maxlength="300" />
                            <x-field name="position" label="Position" type="number" min="0" :value="$collection->position" :id="'col-position-'.$collection->id" :bag="'collection'.$collection->id" />
                            @include('docs.partials.visibility', ['id' => 'col-visibility-'.$collection->id, 'value' => $collection->visibility])
                            <button class="btn-secondary">Save collection</button>
                        </form>
                        <form method="POST" action="{{ route('docs.collections.archive', [$workspace->slug, $collection->id]) }}" class="mt-3">
                            @csrf
                            <input type="hidden" name="archived" value="{{ $collection->isArchived() ? 0 : 1 }}">
                            <button class="{{ $collection->isArchived() ? 'btn-secondary' : 'btn-danger' }}">{{ $collection->isArchived() ? 'Restore collection' : 'Archive collection' }}</button>
                        </form>
                    </details>
                </div>
            @endif
        </section>
    @empty
        <p class="mb-4 text-zinc-700 dark:text-zinc-300">No collections yet. {{ $canManage ? 'Create one below, then add a category.' : 'Ask a manager to create one.' }}</p>
    @endforelse

    @if ($canManage)
        <section aria-labelledby="new-collection" class="card">
            <h2 id="new-collection" class="text-lg font-semibold">New collection</h2>
            <form method="POST" action="{{ route('docs.collections.store', $workspace->slug) }}" class="mt-4 grid gap-x-4 sm:grid-cols-2">
                @csrf
                <x-field name="title" label="Title" id="new-collection-title" bag="newCollection" required maxlength="120" />
                <x-field name="description" label="Description" id="new-collection-description" bag="newCollection" maxlength="300" />
                <x-field name="position" label="Position" type="number" min="0" value="0" id="new-collection-position" bag="newCollection" />
                @include('docs.partials.visibility', ['id' => 'new-collection-visibility', 'value' => 'public'])
                <div><button class="btn-primary">Create collection</button></div>
            </form>
        </section>
    @endif
</x-layouts.app>
