@props(['site', 'context' => null, 'title' => null, 'description' => null, 'term' => '', 'private' => false])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $site->locale ?: app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · ' : '' }}{{ $site->helpTitle() }}</title>
    @if ($description)
        <meta name="description" content="{{ $description }}">
    @endif
    @if ($private || auth()->check())
        <meta name="robots" content="noindex, nofollow">
    @endif
    <link rel="sitemap" type="application/xml" href="{{ route('help.sitemap', $site->help_slug) }}">
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        document.documentElement.classList.toggle('dark', window.matchMedia('(prefers-color-scheme: dark)').matches);
    </script>
    <x-assets />
</head>
<body class="min-h-screen bg-white text-zinc-900 antialiased dark:bg-zinc-900 dark:text-zinc-100">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2 focus:text-zinc-900">Skip to main content</a>
    <header class="border-b border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center gap-3 px-4 py-4">
            <a href="{{ route('help.home', $site->help_slug) }}" class="mr-auto text-lg font-semibold break-words">{{ $site->helpTitle() }}</a>
            <form role="search" method="GET" action="{{ route('help.search', $site->help_slug) }}" class="flex w-full gap-2 sm:w-auto">
                <label for="help-search" class="sr-only">Search the help center</label>
                <input id="help-search" type="search" name="q" value="{{ $term }}" maxlength="100" placeholder="Search" class="field-input mt-0 min-w-0 flex-1 sm:w-64">
                <button class="btn-secondary">Search</button>
            </form>
        </div>
        <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-end gap-x-4 gap-y-1 px-4 pb-3 text-sm">
            @if ($context?->team)
                <span class="text-zinc-700 dark:text-zinc-300">Signed in as <span class="break-all">{{ auth()->user()->name }}</span>. You can see team-only guides.</span>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="link">Sign out</button></form>
            @elseif (auth()->guest())
                <a class="link" href="{{ route('help.sign-in', ['site' => $site->help_slug, 'return' => '/'.request()->path().(request()->getQueryString() ? '?'.request()->getQueryString() : '')]) }}">Team sign in</a>
            @endif
        </div>
    </header>
    <main id="main" class="mx-auto max-w-5xl px-4 py-8">
        @if (session('help_status'))
            <div role="status" class="mb-4 rounded-md border border-green-300 bg-green-50 p-3 text-sm text-green-900 dark:border-green-700 dark:bg-green-950 dark:text-green-100">{{ session('help_status') }}</div>
        @endif
        {{ $slot }}
    </main>
    <footer class="mx-auto max-w-5xl px-4 pb-8 text-sm text-zinc-600 dark:text-zinc-400">Powered by DocSpace</footer>
</body>
</html>
