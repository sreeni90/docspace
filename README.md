# DocSpace

A self-hosted, searchable help center for product teams: writers revise a guide in private while the published version stays live, and visitors never see unpublished words in pages or search results.

Status: **0.2.0 ready for release** (private collections, versions and languages; see the [changelog](CHANGELOG.md)). 0.1.0 was released 2026-12-22 ([release page](https://github.com/sreeni90/docspace/releases/tag/v0.1.0)). Built on the shared [Laravel SaaS Starter](https://github.com/sreeni90/laravel-saas-starter) 0.1.0 (see `STARTER_VERSION` and `.starter-origin`). Names and the support matrix are provisional until the release checks pass on real hosts.

## The workflow

1. **Library.** Managers organize articles into collections and categories, with positions for navigation and public or private visibility. Article addresses (`/help/{site}/a/{slug}`) do not include the category, so moving an article never breaks a link.
2. **Editor.** Members write Markdown, preview it with the same safe renderer used for publication, and save drafts. Each save is a new version; the editor shows who edited last. If two tabs save from the same version, the second gets **409** and its text is kept as a recovery copy that can be loaded back.
3. **Publishing.** A manager publishes a chosen version. The live page, its title, description, headings, table of contents, previous/next links, search entry and sitemap entry all come from that one published revision. Archiving an article or a collection removes it from every public view at once.
4. **Reader.** Breadcrumbs, heading links, a generated table of contents, readable line lengths and a strict content security policy.
5. **Search.** Database-backed and scoped to one help center. Published titles rank before body matches; drafts are never searched. LIKE wildcards are escaped, queries are length-limited, paginated and rate-limited.
6. **Feedback.** "Did this guide help?" votes are counted per day against the revision the visitor read, once per visitor session and rate-limited. Managers see daily totals, low-rated versions and no-result searches with emails, long numbers, links and tokens masked.
7. **Private collections** (0.2.0). A private collection or category is read in the help center only by people signed in as members of the workspace or as **readers**, a role you invite from the Members page that can read private guides and nothing else. Visitors get "not found" on every private page, search and vote. Private pages are never cached by browsers or proxies, ask search engines not to index them and never appear in the sitemap. "Team sign in" in the help center brings readers back to the page they were on.
8. **Versions** (0.2.0). Name the current version (say 3.x) and, before a release changes the guides, keep today's published guides as an earlier version (say 2.x). Readers switch with a version picker that keeps them on the same guide when that version has it. Each earlier version shows only the guides it holds, has its own search, and can still be fixed in the editor or given a guide written later. Old-version pages point search engines at the latest one.
9. **Languages** (0.2.0). Choose the language articles are written in and up to eight more that readers can pick. Translate each guide from its editor (it starts as a copy to translate in place, with its own drafts, history and publishing) and translate collection and category names in the library. A guide without a published translation is shown in the main language with a note. Search, votes, earlier versions and the sitemap follow the language, and pages carry `hreflang` links. The help center's own buttons and headings come in English, Spanish and Hindi; with other languages they stay in English.

Raw HTML in Markdown is shown as text, unsafe link and image schemes are removed, heading anchors are unique and stable, and the result is sanitized again with an element and attribute allowlist.

### Demo

```bash
php artisan docspace:demo acme --help-slug=acme-help
```

Adds an Installation collection with two guides and a Billing collection, publishes them, then saves a private draft edit ("Draft note") to the first guide. Open `/help/acme-help`, search for "draft note" (no result), publish the edit from the editor, search again, and vote on the guide. All demo content is synthetic.

The demo also shows 0.2.0: a private "Team runbooks" collection (sign in to see it), a Spanish translation of the first guide and of the Installation names (`?lang=es`), and version 1.x kept before the upgrade guide changed for 2.x (`?v=1-x`).

### Limits in 0.2.0

- Readers see every private collection of their workspace; there is no access list per collection.
- Translations are written by your team; there is no machine translation. The bundled Spanish and Hindi interface strings have not been reviewed by native speakers yet.
- Languages are chosen with the picker or a link (`?lang=es`), not from the browser's language. Right-to-left languages are not offered.
- An earlier version holds a copy of the guides; a fix to the latest guide is not copied into it.
- One search engine, built into the database; no external search integration.
- Images are linked by HTTPS URL; there is no image upload in the editor.
- The help center sends no email and needs no cron.

## What comes from the starter

Accounts with email verification, workspaces with member, manager and owner roles, invitations, private files, an email outbox, a browser installer gated by a one-time secret, and portable `starter:backup` / `starter:restore` ZIPs. All of it runs on ordinary shared hosting.

## Screenshots

At 360 px, from the keyboard-only browser pass (more, and 1280 px versions, in [docs/screenshots](docs/screenshots/README.md)):

<p>
<img src="docs/screenshots/help-home-360.png" alt="Public help center at 360 px" width="200">
<img src="docs/screenshots/help-article-spanish-360.png" alt="A guide in Spanish, with the version and language pickers, at 360 px" width="200">
<img src="docs/screenshots/library-360.png" alt="Library at 360 px" width="200">
</p>

## Requirements

| Component | Supported targets |
| --- | --- |
| PHP | 8.3 and 8.4 (web and CLI) |
| Laravel | 13.49 (security fixes until March 17, 2028) |
| Database | MySQL 8.4 or MariaDB 10.11, InnoDB, utf8mb4 |
| Services | SMTP recommended, cron optional. No Redis, queue worker, daemon or Docker. |

Tested in development on PHP 8.3 with MariaDB 10.11 and SQLite. MySQL 8.4 and PHP 8.4 run in CI. See [docs/CHECKS.md](docs/CHECKS.md).

## Download and install

From v0.1.1 on, each [release](https://github.com/sreeni90/docspace/releases) has an install ZIP, `docspace-<version>-install.zip`, and its `.sha256` file. The `Release package` workflow builds both from the release's tag and attaches them when the release is published. The ZIP holds production dependencies and compiled assets, so the host needs neither Composer nor npm. Follow [docs/INSTALL.md](docs/INSTALL.md) to upload it and run the browser installer.

v0.1.0 has no ZIP on its release page. Install it from source (`composer install --no-dev --optimize-autoloader`, then `npm ci && npm run build`, then the steps under "Source checkout" in [docs/INSTALL.md](docs/INSTALL.md)), or build the ZIP yourself from the `v0.1.0` tag with `scripts/build-release.sh 0.1.0`.

## Quick start for developers

```bash
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate
# set DB_* in .env
php artisan migrate
php artisan starter:install
php artisan docspace:demo <workspace-slug>   # optional synthetic demo content
php artisan serve
php artisan test
```

## Documentation

- [Install](docs/INSTALL.md): release ZIP with the browser installer, or a source checkout
- [Hosting](docs/HOSTING.md): host checklist, cron, troubleshooting
- [Upgrade](docs/UPGRADE.md) and [Backup and recovery](docs/RECOVERY.md)
- [Architecture](docs/ARCHITECTURE.md) and [Generating an application](docs/GENERATING-AN-APP.md)
- [DocSpace and shared checks](docs/CHECKS.md) and the [release checklist](docs/release-checklist.md)
- [Contributing](CONTRIBUTING.md), [Security policy](SECURITY.md), [Changelog](CHANGELOG.md)

## License

MIT. See [LICENSE](LICENSE) and [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
