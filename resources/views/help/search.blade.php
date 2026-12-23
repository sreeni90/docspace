<x-layouts.help :site="$site" :context="$context" :title="$term !== '' ? __('Search: :term', ['term' => $term]) : __('Search')" :term="$term" :from="'s:'.$term">
    <h1 class="mb-4 text-2xl font-semibold break-words">{{ $term !== '' ? __('Results for “:term”', ['term' => $term]) : __('Search the help center') }}</h1>
    @if ($results === null)
        <p class="text-zinc-700 dark:text-zinc-300">{{ __('Type at least two characters.') }}</p>
        <p class="mt-2"><a class="link" href="{{ $context->route('home') }}">{{ __('Browse all categories') }}</a></p>
    @elseif ($results->isEmpty())
        <div role="status">
            <p class="text-zinc-700 dark:text-zinc-300">{{ __('No published article matches your search.') }}</p>
            <p class="mt-2"><a class="link" href="{{ $context->route('home') }}">{{ __('Browse all categories') }}</a></p>
        </div>
    @else
        <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">{{ trans_choice(':count result|:count results', $results->total(), ['count' => $results->total()]) }}</p>
        <ol class="grid gap-4">
            @foreach ($results as $result)
                <li class="max-w-prose">
                    <a class="link text-lg" href="{{ $context->route('article', ['slug' => $result['slug']]) }}">{{ $result['title'] }}</a>
                    <p class="mt-1 text-sm text-zinc-700 dark:text-zinc-300">{{ $result['snippet'] }}</p>
                </li>
            @endforeach
        </ol>
        <div class="mt-6">{{ $results->links() }}</div>
    @endif
</x-layouts.help>
