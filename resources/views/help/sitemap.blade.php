{!! '<'.'?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach ($entries as $entry)
    <url>
        <loc>{{ route('help.article', ['site' => $site->help_slug, 'slug' => $entry['slug']] + array_filter(['lang' => $entry['lang']])) }}</loc>
@if ($entry['updated'])
        <lastmod>{{ $entry['updated'] }}</lastmod>
@endif
    </url>
@endforeach
</urlset>
