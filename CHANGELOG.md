# Changelog

## Unreleased (0.2.0)

- Private collections: a private collection or category is now readable in the help center by people signed in as members or readers of the workspace. Readers are a new role, invited from the Members page, that can read private guides and has no workspace screens. Visitors get "not found" everywhere; private pages are sent with `Cache-Control: no-store`, `noindex`, and are left out of the sitemap and the no-result search report. A "Team sign in" link returns readers to the page they were on.
- Versions: name the current version and keep today's published guides (and their translations) as an earlier version. A version picker on every help center page keeps readers on the same guide when the chosen version has it. Earlier versions have their own pages, search and votes, show only the guides they hold, can be edited and published from the editor ("Add to version …"), renamed without breaking links, or deleted. Their pages point `rel=canonical` at the latest version.
- Languages: choose the main language and up to eight others. Translate guides from the editor (each translation has its own drafts, history, 409 checks and publishing) and collection and category names from the library. Readers pick a language with a language picker or `?lang=`; untranslated guides fall back to the main language with a note and a `lang` attribute. Search, votes, earlier versions and the sitemap follow the language; article pages carry `hreflang` links. Help center interface strings ship in English, Spanish and Hindi.
- The demo command adds a private collection, a Spanish translation and version 1.x.
- The browser pass also checks the Spanish, earlier-version and team-only pages, and keeps the `lang` and `v` query parameters while crawling.
- Updated Laravel to 13.49.
- Publishing a release now builds the install ZIP and its SHA-256 file and attaches both to the release (`.github/workflows/release.yml`). The README explains how to install v0.1.0, which has no ZIP.

## 0.1.0 (2026-12-22)

- Generated from the shared starter 0.1.0 (Laravel 13.48).
- Library: collections and categories with positions and public or private visibility; collection archiving.
- Revision editor: Markdown drafts with optimistic version checks, 409 with a kept recovery copy for stale saves, previews through the publication renderer, history and last editor.
- Publishing: publish a chosen revision, archive and restore; article addresses stay stable across category moves and are locked after first publication.
- Public help center at `/help/{site}`: home, collection pages, reader pages with breadcrumbs, heading links, table of contents and previous/next links, sitemap, strict content security policy.
- Search over published titles and text, titles first, scoped per help center, escaped wildcards, rate-limited; masked no-result queries for managers.
- Feedback: daily helpfulness counts per revision, one vote per visitor session, rate-limited; manager report of daily totals and low-rated versions.
- `docspace:demo` command with synthetic content.
- Security: safe Markdown (escaped raw HTML, URL scheme allowlist, symfony/html-sanitizer allowlist).
- Browser pass for check S-T08 in GitHub Actions: headless Chrome at 360 px with long names, keyboard only, plus screenshots at 360 px and 1280 px.
- Fixed: a field with help text kept only its error message for screen readers; it now announces both.
- Fixed: a wrong current password in the change-password form also showed beside the profile form's password field; each form now keeps its own errors.
- Fixed: on the Library page, an error in one form (a new article, collection or category, or an edit) showed under every Title field and refilled them all with the sent text. Each form now keeps its own errors and input, and an edit form with an error opens by itself.
