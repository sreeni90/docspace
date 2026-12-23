# Checks

Results of the DocSpace product cases (A05-T01 to A05-T06) and the shared release cases (S-T01 to S-T10) for DocSpace 0.1.0, and the 0.2.0 feature checks. The starter's own run is recorded in its repository.

## Run of 24 December 2026, DocSpace 0.2.0 features

Environment: Laravel 13.49.0, PHP 8.3.6, Node 22, SQLite locally; CI repeats the suite on PHP 8.3 with MySQL 8.4 and PHP 8.4 with MariaDB 10.11. The automated suite has 188 tests: on SQLite 186 pass and 2 are skipped by design (they need MySQL or MariaDB).

| Feature | Evidence |
| --- | --- |
| Private collections | `PrivateCollectionsTest`: visitors get 404 for private collections, categories, articles, search hits and votes; members, readers and the owner read them on pages sent with `no-store` and `noindex`; the sitemap stays public-only; a cached team page never reaches a visitor; people outside the workspace and removed readers get 404; readers have no workspace screens (403 on library, editor, members, files, activity, settings, feedback); invited readers join with the reader role; "Team sign in" returns only to a page of the same help center. |
| Versions | `VersionsTest`: keeping a version freezes its guides while the latest moves on; an earlier version shows, searches and votes only on the guides it holds; the picker keeps the guide or opens the version's home with a note; unknown versions 404; editing an earlier version's guide has its own 409 check and recovery copies, needs a manager to publish and can be taken offline; a later guide can be added to a version; renaming keeps links; deleting removes its guides, history and votes; archiving and privacy apply to every version; a workspace with versions can still be deleted. |
| Languages | `LocalizationTest`: translated guides, interface strings (`lang`, headings, buttons, notices) and collection and category names in Spanish and Hindi; a language without shipped interface strings keeps an English interface; untranslated guides fall back with a note and `lang="en"`; canonical and `hreflang` links; search in the reader's language with fallback; only enabled languages can be read or translated; switching a language off hides it and keeps its translations; the picker keeps the page and the version; earlier versions keep their translations; votes and the sitemap follow the language; every interface string has a Spanish and Hindi translation with its placeholders. |
| Demo | `DemoCommandTest` covers the private collection, the Spanish guide and names, and version 1.x. |
| S-T08 at 360 px | Local run of `tests/Browser/run.mjs` with headless Chromium: 50 checks, 0 problems, including the help center in Spanish, version 1.x and the team-only collection signed in. |

Not tried here: real translations reviewed by native speakers, a real shared host, a screen reader or a real phone.

## Run of 22 December 2026, DocSpace 0.1.0 (pre-release)

Environment: Laravel 13.48.0, Livewire 4.4.13, PHP 8.3.6 (CLI and the PHP built-in web server), Composer 2.8.12, Node 22.24. Databases: MariaDB 10.11.14 and SQLite. The automated suite (157 tests) passed on MariaDB; on SQLite 155 pass and 2 are skipped by design (the full browser install and the concurrent-save test need MySQL or MariaDB). The concurrent-save test runs only on MySQL or MariaDB; the backup restore runs on both. CI repeats the suite on PHP 8.3 with MySQL 8.4 and PHP 8.4 with MariaDB 10.11.

A manual run on MariaDB with `php artisan serve`: `starter:install`, `docspace:demo`, then the demo script with curl: help home, collection, article, search and sitemap return 200; an unknown help center returns 404; a phrase only in the private draft is not found; one visitor voting twice records one vote against the published revision; the article page sends the content security policy.

Not run in this environment: MySQL 8.4 and PHP 8.4 (CI jobs), a real shared-hosting account and a real SMTP server.

## DocSpace cases

| Case | Result | Evidence |
| --- | --- | --- |
| A05-T01 Search for a phrase in a new draft only | Pass | `SearchTest::test_a_phrase_that_exists_only_in_a_draft_is_never_found`: a phrase in a draft edit of a live article, and in a never-published article, gives no result and no snippet; the live text's snippet comes from the published revision; after publication the phrase is found. Manual demo run: "draft note" has no result. |
| A05-T02 Publish Markdown with raw script or unsafe links | Pass | `PublishingTest::test_published_markdown_renders_no_executable_author_content` and `MarkdownRendererTest`: script, iframe, event handlers, `javascript:`, `vbscript:` and `data:` URLs (any case) do not survive; raw HTML is shown as text. Reader pages also send `script-src 'self' 'nonce-…'`, `object-src 'none'` and `frame-ancestors 'none'`. |
| A05-T03 Repeat a section heading twice | Pass | `MarkdownRendererTest::test_repeated_headings_get_distinct_anchors`: `setup`, `setup-2`, `setup-3`, and a heading literally named "Setup 2" becomes `setup-2-2`; ids and links are stable across renders. |
| A05-T04 Archive a collection with published articles | Pass | `PublishingTest::test_archiving_a_collection_removes_its_articles_everywhere`: after warming every cache, archiving makes direct reads 404 and removes the articles from search, the sitemap and the home page; other collections stay; restoring brings them back. Private categories and collections behave the same. |
| A05-T05 Save from two open editor tabs | Pass | `EditorTest::test_a_stale_save_gets_409_and_keeps_a_recovery_copy`: the second tab gets 409 (HTML and JSON), the newer version is untouched, the stale text is stored as a recovery copy and can be loaded back. `ConcurrentDraftSaveTest` (MariaDB): two processes save from the same version at the same moment; exactly one new version and one recovery copy result. |
| A05-T06 Move an article into another visible category | Pass | `TaxonomyTest::test_moving_an_article_keeps_its_url_and_updates_breadcrumbs`: the same URL resolves with the new collection and category in the breadcrumbs. The address is locked after first publication. |

Ticket completion conditions: A05-01 (`TaxonomyTest`), A05-02 previews use the publication renderer (`EditorTest::test_the_preview_uses_the_publication_renderer_and_saves_nothing`), A05-03 one revision for headings, metadata and navigation (`PublishingTest::test_the_reader_page_uses_one_revision_for_title_metadata_headings_and_toc`), A05-04 titles before body (`SearchTest::test_published_title_matches_come_before_body_matches`), A05-05 results tied to the revision read (`FeedbackTest`).

## Shared cases

| Case | Result | Evidence |
| --- | --- | --- |
| S-T01 Installer without a secret, then after setup | Pass | Starter `InstallerTest`, unchanged in this app, passes. |
| S-T02 Cross-workspace replay | Pass | `DocsIsolationTest::test_replayed_requests_against_another_workspace_return_404_and_change_nothing`: every DocSpace route replayed with another workspace's ids, through either workspace's slug, returns 404; an article cannot be moved or created into another workspace's category; no revision, setting, cache version or activity entry changes on the target. Help centers are scoped by address: another center's article is 404 and its words never appear in search. Starter `WorkspaceIsolationTest` passes. |
| S-T03 Member removed with an open screen | Pass | `DocsIsolationTest::test_a_removed_writer_loses_access_on_the_next_request`: the open editor's next save returns 404 and saves nothing. DocSpace has no queued exports. Starter `MembershipTest` passes. |
| S-T04 Hidden fields to raise privileges | Pass | `DocsIsolationTest::test_extra_fields_are_ignored`: `state`, `published_revision_id`, `author_id`, `workspace_id`, `version`, `safe_html`, `role`, `archived_at` and `help_cache_version` sent with forms are ignored. Starter `PrivilegeEscalationTest` passes. |
| S-T05 Repeat a successful public request | Pass | The public write is the helpfulness vote. `FeedbackTest::test_repeating_a_vote_in_the_same_session_changes_nothing`: three repeats record one vote. A vote for a revision that is no longer live is refused. Votes are also limited to 10 a minute and 200 a day per address. |
| S-T06 SMTP and cron disabled | Pass | DocSpace sends no email and has no timed feature; `DocsReleaseChecksTest::test_publishing_and_reading_work_without_mail_or_scheduler`. Starter `MailAndCronOutageTest` passes. |
| S-T07 Disallowed upload and private path | Pass | DocSpace adds no upload; article images are HTTPS links only (`data:` and other schemes are removed). Starter `PrivateFilesTest` passes. |
| S-T08 Long labels, keyboard and 360 px | Pass | `DocsReleaseChecksTest::test_docs_and_help_pages_are_labelled_with_long_titles`: library, editor, preview, feedback, help home, collection, article and search pages have a skip link, a main landmark, one h1, unique ids, a label for every control and visible button text, with very long titles. Browser pass (`tests/Browser/run.mjs`, workflow `Browser pass`): headless Chrome at 360 x 800 with an 82-character workspace name, a 66-character owner name and long demo content signs in by keyboard, walks 9 guest pages and 20 signed-in pages with Tab only (opening the mobile menu with Enter), and sends 7 forms with bad input. Every control was reached, every focused control showed a visible change and stayed inside the 360 px view, every error was visible, tied to its field and inside the view, and no page scrolled sideways. Fixed on the way: fields with help text lost the help when they showed an error, password errors showed in both forms on the profile page and a Library form error showed under every Title field on the page. Screenshots at 360 px and 1280 px: [docs/screenshots](screenshots/README.md). Not covered: a screen reader and a real phone. |
| S-T09 Restore a snapshot to a separate account | Pass | `DocsReleaseChecksTest::test_docs_data_survives_backup_and_restore` (SQLite and MariaDB): collections, categories, articles, revisions and feedback are in the backup, counts match after restore, and the help page is served from the restored database with the published text only. Starter `BackupRestoreTest` passes. |
| S-T10 Upgrade the previous release | Not applicable | 0.1.0 is the first DocSpace release. The DocSpace migration rolls back and re-applies cleanly on MariaDB. |

## Problems found and fixed during these checks

- `LIKE … ESCAPE '\'` is not portable: MySQL and MariaDB treat the backslash as an escape inside the string. Search now escapes wildcards with `!`, which behaves the same on MySQL, MariaDB and SQLite.
- A ratio of two integer sums is integer division on SQLite, which sorted every low-rated article as 0. The feedback report now divides as a decimal.
