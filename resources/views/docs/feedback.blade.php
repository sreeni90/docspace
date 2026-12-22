<x-layouts.app title="Feedback">
    <p class="mb-6 text-zinc-700 dark:text-zinc-300">Votes from the public help center over the last {{ $days }} days (UTC). Each vote counts against the version the visitor read.</p>

    <section aria-labelledby="daily-heading" class="card mb-6">
        <h2 id="daily-heading" class="text-lg font-semibold">Daily totals</h2>
        @if ($daily->isEmpty())
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">No votes yet.</p>
        @else
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead><tr><th scope="col" class="py-2 pr-4">Day</th><th scope="col" class="py-2 pr-4">Helpful</th><th scope="col" class="py-2">Not helpful</th></tr></thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($daily as $row)
                            <tr><td class="py-2 pr-4">{{ \Illuminate\Support\Carbon::parse($row->day_utc)->toDateString() }}</td><td class="py-2 pr-4">{{ (int) $row->helpful }}</td><td class="py-2">{{ (int) $row->not_helpful }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section aria-labelledby="low-heading" class="card mb-6">
        <h2 id="low-heading" class="text-lg font-semibold">Low-rated articles</h2>
        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Versions with at least {{ $minVotes }} votes where fewer than half found them helpful.</p>
        @if ($lowRated->isEmpty())
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Nothing to review.</p>
        @else
            <ul class="mt-3 divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($lowRated as $row)
                    <li class="flex flex-wrap justify-between gap-2 py-2 text-sm">
                        <a class="link break-words" href="{{ route('docs.articles.edit', [$workspace->slug, $row->article_id]) }}">{{ $row->title }} (v{{ $row->version }})</a>
                        <span>{{ (int) $row->helpful }} of {{ (int) $row->total }} helpful</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section aria-labelledby="misses-heading" class="card">
        <h2 id="misses-heading" class="text-lg font-semibold">Searches with no result</h2>
        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Email addresses, long numbers, links and token-like strings are masked before a query is stored.</p>
        @if ($misses->isEmpty())
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">None recorded.</p>
        @else
            <ul class="mt-3 divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($misses as $miss)
                    <li class="flex justify-between gap-2 py-2 text-sm"><span class="break-words">{{ $miss->query }}</span><span>{{ (int) $miss->total }}</span></li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
