<x-layouts.help :site="$site" :context="$context">
    <h1 class="mb-6 text-3xl font-semibold break-words">{{ __('How can we help?') }}</h1>
    @forelse ($tree as $collection)
        <section class="mb-8" aria-labelledby="c-{{ $collection['slug'] }}">
            <h2 id="c-{{ $collection['slug'] }}" class="text-xl font-semibold"><a class="hover:underline" href="{{ $context->route('collection', ['collection' => $collection['slug']]) }}">{{ $collection['title'] }}</a>@if ($collection['private']) <span class="badge">{{ __('Team only') }}</span>@endif</h2>
            @if ($collection['description'])
                <p class="mt-1 text-zinc-700 dark:text-zinc-300">{{ $collection['description'] }}</p>
            @endif
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                @foreach ($collection['categories'] as $category)
                    <div class="card">
                        <h3 class="font-semibold">{{ $category['title'] }}@if ($category['private'] && ! $collection['private']) <span class="badge">{{ __('Team only') }}</span>@endif</h3>
                        <ul class="mt-2 grid gap-1">
                            @foreach ($category['articles'] as $item)
                                <li><a class="link" href="{{ $context->route('article', ['slug' => $item['slug']]) }}">{{ $item['title'] }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </section>
    @empty
        <p class="text-zinc-700 dark:text-zinc-300">{{ __('No articles have been published yet.') }}</p>
    @endforelse
</x-layouts.help>
