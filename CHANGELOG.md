# Changelog

## Unreleased (0.1.0)

- Generated from the shared starter 0.1.0 (Laravel 13.48).
- Library: collections and categories with positions and public or private visibility; collection archiving.
- Revision editor: Markdown drafts with optimistic version checks, 409 with a kept recovery copy for stale saves, previews through the publication renderer, history and last editor.
- Publishing: publish a chosen revision, archive and restore; article addresses stay stable across category moves and are locked after first publication.
- Public help center at `/help/{site}`: home, collection pages, reader pages with breadcrumbs, heading links, table of contents and previous/next links, sitemap, strict content security policy.
- Search over published titles and text, titles first, scoped per help center, escaped wildcards, rate-limited; masked no-result queries for managers.
- Feedback: daily helpfulness counts per revision, one vote per visitor session, rate-limited; manager report of daily totals and low-rated versions.
- `docspace:demo` command with synthetic content.
- Security: safe Markdown (escaped raw HTML, URL scheme allowlist, symfony/html-sanitizer allowlist).
