<x-layouts.help :site="$site" :context="$context" :title="$collection['title']" :description="$collection['description']" :private="$collection['private']" :from="'c:'.$collection['slug']">
    <nav aria-label="Breadcrumb" class="mb-4 text-sm">
        <ol class="flex flex-wrap gap-1">
            <li><a class="link" href="{{ $context->route('home') }}">{{ __('Help center') }}</a> ›</li>
            <li aria-current="page">{{ $collection['title'] }}</li>
        </ol>
    </nav>
    <h1 class="mb-2 text-3xl font-semibold break-words">{{ $collection['title'] }}@if ($collection['private']) <span class="badge">{{ __('Team only') }}</span>@endif</h1>
    @if ($collection['description'])
        <p class="mb-6 text-zinc-700 dark:text-zinc-300">{{ $collection['description'] }}</p>
    @endif
    @foreach ($collection['categories'] as $category)
        <section id="{{ $category['slug'] }}" class="mb-6" aria-labelledby="cat-{{ $category['slug'] }}">
            <h2 id="cat-{{ $category['slug'] }}" class="text-xl font-semibold">{{ $category['title'] }}@if ($category['private'] && ! $collection['private']) <span class="badge">{{ __('Team only') }}</span>@endif</h2>
            <ul class="mt-2 grid gap-1">
                @foreach ($category['articles'] as $item)
                    <li><a class="link" href="{{ $context->route('article', ['slug' => $item['slug']]) }}">{{ $item['title'] }}</a></li>
                @endforeach
            </ul>
        </section>
    @endforeach
</x-layouts.help>
