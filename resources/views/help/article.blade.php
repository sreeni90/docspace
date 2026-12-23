<x-layouts.help :site="$site" :context="$context" :title="$page['title']" :description="$page['description']" :private="$page['private']" :from="'a:'.$page['slug']" :versions="$page['versions']" :languages="$page['languages']" :slug="$page['slug']" :canonical="route('help.article', ['site' => $site->help_slug, 'slug' => $page['slug']] + ($page['translated'] && $context->translation() ? ['lang' => $context->translation()] : []))">
    <nav aria-label="Breadcrumb" class="mb-4 text-sm">
        <ol class="flex flex-wrap gap-1">
            <li><a class="link" href="{{ $context->route('home') }}">{{ __('Help center') }}</a> ›</li>
            <li><a class="link" href="{{ $context->route('collection', ['collection' => $page['collection']['slug']]) }}">{{ $page['collection']['title'] }}</a> ›</li>
            <li><a class="link" href="{{ $context->route('collection', ['collection' => $page['collection']['slug']]) }}#{{ $page['category']['slug'] }}">{{ $page['category']['title'] }}</a></li>
        </ol>
    </nav>

    <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_16rem]">
        <article>
            <h1 class="mb-2 text-3xl font-semibold break-words">{{ $page['title'] }}</h1>
            @if ($page['private'])
                <p class="mb-2 text-sm"><span class="badge">{{ __('Team only') }}</span> {{ __('Only signed-in members and readers of this help center can see this guide.') }}</p>
            @endif
            @if ($page['updated'])
                @php($updated = \Illuminate\Support\Carbon::parse($page['updated']))
                <p class="mb-6 text-sm text-zinc-600 dark:text-zinc-400">{{ __('Updated') }} <time datetime="{{ $page['updated'] }}">{{ $context->locale === 'en' ? $updated->toFormattedDateString() : $updated->locale($context->locale)->isoFormat('LL') }}</time></p>
            @endif
            @unless ($page['translated'])
                <p role="note" class="mb-6 max-w-prose rounded-md border border-zinc-300 bg-zinc-50 p-3 text-sm dark:border-zinc-600 dark:bg-zinc-800">{{ __('This guide is not available in :language yet, so it is shown in :original.', ['language' => $context->languageName(), 'original' => $context->languageName($page['locale'])]) }}</p>
            @endunless
            <div class="doc-content"@if ($page['locale'] !== $context->locale) lang="{{ $page['locale'] }}"@endif>{!! $page['html'] !!}</div>

            <section id="feedback" aria-labelledby="feedback-heading" class="mt-10 max-w-prose border-t border-zinc-200 pt-6 dark:border-zinc-700">
                <h2 id="feedback-heading" class="font-semibold">{{ __('Did this guide help?') }}</h2>
                @if ($voted)
                    <p class="mt-2 text-sm text-zinc-700 dark:text-zinc-300">{{ __('Thanks, your answer is recorded.') }}</p>
                @else
                    <form method="POST" action="{{ route('help.vote', [$site->help_slug, $page['slug']]) }}" class="mt-2 flex gap-3">
                        @csrf
                        <input type="hidden" name="revision_id" value="{{ $page['revision_id'] }}">
                        @foreach ($context->query() as $key => $value)
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endforeach
                        <button class="btn-secondary" name="helpful" value="1">{{ __('Yes') }}</button>
                        <button class="btn-secondary" name="helpful" value="0">{{ __('No') }}</button>
                    </form>
                @endif
            </section>

            @if ($page['previous'] || $page['next'])
                <nav aria-label="{{ __('More in :category', ['category' => $page['category']['title']]) }}" class="mt-8 flex max-w-prose flex-wrap justify-between gap-4 text-sm">
                    @if ($page['previous'])
                        <a class="link" rel="prev" href="{{ $context->route('article', ['slug' => $page['previous']['slug']]) }}">{{ __('Previous: :title', ['title' => $page['previous']['title']]) }}</a>
                    @else
                        <span></span>
                    @endif
                    @if ($page['next'])
                        <a class="link" rel="next" href="{{ $context->route('article', ['slug' => $page['next']['slug']]) }}">{{ __('Next: :title', ['title' => $page['next']['title']]) }}</a>
                    @endif
                </nav>
            @endif
        </article>

        @if ($page['toc'])
            <nav aria-labelledby="toc-heading" class="order-first lg:order-last">
                <h2 id="toc-heading" class="text-sm font-semibold uppercase tracking-wide text-zinc-600 dark:text-zinc-400">{{ __('On this page') }}</h2>
                <ul class="mt-2 grid gap-1 text-sm">
                    @foreach ($page['toc'] as $entry)
                        <li class="{{ $entry['level'] === 3 ? 'pl-4' : '' }}"><a class="link" href="#{{ $entry['id'] }}">{{ $entry['text'] }}</a></li>
                    @endforeach
                </ul>
            </nav>
        @endif
    </div>
</x-layouts.help>
