<x-layouts.help :site="$site" :context="$context" :title="$term !== '' ? 'Search: '.$term : 'Search'" :term="$term">
    <h1 class="mb-4 text-2xl font-semibold break-words">{{ $term !== '' ? 'Results for “'.$term.'”' : 'Search the help center' }}</h1>
    @if ($results === null)
        <p class="text-zinc-700 dark:text-zinc-300">Type at least two characters, or <a class="link" href="{{ route('help.home', $site->help_slug) }}">browse all categories</a>.</p>
    @elseif ($results->isEmpty())
        <div role="status">
            <p class="text-zinc-700 dark:text-zinc-300">No published article matches your search.</p>
            <p class="mt-2"><a class="link" href="{{ route('help.home', $site->help_slug) }}">Browse all categories</a></p>
        </div>
    @else
        <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">{{ $results->total() }} {{ \Illuminate\Support\Str::plural('result', $results->total()) }}</p>
        <ol class="grid gap-4">
            @foreach ($results as $result)
                <li class="max-w-prose">
                    <a class="link text-lg" href="{{ route('help.article', [$site->help_slug, $result['slug']]) }}">{{ $result['title'] }}</a>
                    <p class="mt-1 text-sm text-zinc-700 dark:text-zinc-300">{{ $result['snippet'] }}</p>
                </li>
            @endforeach
        </ol>
        <div class="mt-6">{{ $results->links() }}</div>
    @endif
</x-layouts.help>
