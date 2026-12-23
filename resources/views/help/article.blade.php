<x-layouts.help :site="$site" :context="$context" :title="$page['title']" :description="$page['description']" :private="$page['private']" :from="'a:'.$page['slug']" :versions="$page['versions']" :canonical="route('help.article', [$site->help_slug, $page['slug']])">
    <nav aria-label="Breadcrumb" class="mb-4 text-sm">
        <ol class="flex flex-wrap gap-1">
            <li><a class="link" href="{{ $context->route('home') }}">Help center</a> ›</li>
            <li><a class="link" href="{{ $context->route('collection', ['collection' => $page['collection']['slug']]) }}">{{ $page['collection']['title'] }}</a> ›</li>
            <li><a class="link" href="{{ $context->route('collection', ['collection' => $page['collection']['slug']]) }}#{{ $page['category']['slug'] }}">{{ $page['category']['title'] }}</a></li>
        </ol>
    </nav>

    <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_16rem]">
        <article>
            <h1 class="mb-2 text-3xl font-semibold break-words">{{ $page['title'] }}</h1>
            @if ($page['private'])
                <p class="mb-2 text-sm"><span class="badge">Team only</span> Only signed-in members and readers of this help center can see this guide.</p>
            @endif
            @if ($page['updated'])
                <p class="mb-6 text-sm text-zinc-600 dark:text-zinc-400">Updated <time datetime="{{ $page['updated'] }}">{{ \Illuminate\Support\Carbon::parse($page['updated'])->toFormattedDateString() }}</time></p>
            @endif
            <div class="doc-content">{!! $page['html'] !!}</div>

            <section id="feedback" aria-labelledby="feedback-heading" class="mt-10 max-w-prose border-t border-zinc-200 pt-6 dark:border-zinc-700">
                <h2 id="feedback-heading" class="font-semibold">Did this guide help?</h2>
                @if ($voted)
                    <p class="mt-2 text-sm text-zinc-700 dark:text-zinc-300">Thanks, your answer is recorded.</p>
                @else
                    <form method="POST" action="{{ route('help.vote', [$site->help_slug, $page['slug']]) }}" class="mt-2 flex gap-3">
                        @csrf
                        <input type="hidden" name="revision_id" value="{{ $page['revision_id'] }}">
                        @foreach ($context->query() as $key => $value)
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endforeach
                        <button class="btn-secondary" name="helpful" value="1">Yes</button>
                        <button class="btn-secondary" name="helpful" value="0">No</button>
                    </form>
                @endif
            </section>

            @if ($page['previous'] || $page['next'])
                <nav aria-label="More in {{ $page['category']['title'] }}" class="mt-8 flex max-w-prose flex-wrap justify-between gap-4 text-sm">
                    @if ($page['previous'])
                        <a class="link" rel="prev" href="{{ $context->route('article', ['slug' => $page['previous']['slug']]) }}">Previous: {{ $page['previous']['title'] }}</a>
                    @else
                        <span></span>
                    @endif
                    @if ($page['next'])
                        <a class="link" rel="next" href="{{ $context->route('article', ['slug' => $page['next']['slug']]) }}">Next: {{ $page['next']['title'] }}</a>
                    @endif
                </nav>
            @endif
        </article>

        @if ($page['toc'])
            <nav aria-labelledby="toc-heading" class="order-first lg:order-last">
                <h2 id="toc-heading" class="text-sm font-semibold uppercase tracking-wide text-zinc-600 dark:text-zinc-400">On this page</h2>
                <ul class="mt-2 grid gap-1 text-sm">
                    @foreach ($page['toc'] as $entry)
                        <li class="{{ $entry['level'] === 3 ? 'pl-4' : '' }}"><a class="link" href="#{{ $entry['id'] }}">{{ $entry['text'] }}</a></li>
                    @endforeach
                </ul>
            </nav>
        @endif
    </div>
</x-layouts.help>
