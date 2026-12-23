# DocSpace

A self-hosted, searchable help center for product teams: writers revise a guide in private while the published version stays live, and visitors never see unpublished words in pages or search results.

Status: **0.1.0, released 2026-12-22** ([release page](https://github.com/sreeni90/docspace/releases/tag/v0.1.0)). Built on the shared [Laravel SaaS Starter](https://github.com/sreeni90/laravel-saas-starter) 0.1.0 (see `STARTER_VERSION` and `.starter-origin`). Names and the support matrix are provisional until the release checks pass on real hosts.

## The workflow

1. **Library.** Managers organize articles into collections and categories, with positions for navigation and public or private visibility. Article addresses (`/help/{site}/a/{slug}`) do not include the category, so moving an article never breaks a link.
2. **Editor.** Members write Markdown, preview it with the same safe renderer used for publication, and save drafts. Each save is a new version; the editor shows who edited last. If two tabs save from the same version, the second gets **409** and its text is kept as a recovery copy that can be loaded back.
3. **Publishing.** A manager publishes a chosen version. The live page, its title, description, headings, table of contents, previous/next links, search entry and sitemap entry all come from that one published revision. Archiving an article or a collection removes it from every public view at once.
4. **Reader.** Breadcrumbs, heading links, a generated table of contents, readable line lengths and a strict content security policy.
5. **Search.** Database-backed and scoped to one help center. Published titles rank before body matches; drafts are never searched. LIKE wildcards are escaped, queries are length-limited, paginated and rate-limited.
6. **Feedback.** "Did this guide help?" votes are counted per day against the revision the visitor read, once per visitor session and rate-limited. Managers see daily totals, low-rated versions and no-result searches with emails, long numbers, links and tokens masked.

Raw HTML in Markdown is shown as text, unsafe link and image schemes are removed, heading anchors are unique and stable, and the result is sanitized again with an element and attribute allowlist.

### Demo

```bash
php artisan docspace:demo acme --help-slug=acme-help
```

Adds an Installation collection with two guides and a Billing collection, publishes them, then saves a private draft edit ("Draft note") to the first guide. Open `/help/acme-help`, search for "draft note" (no result), publish the edit from the editor, search again, and vote on the guide. All demo content is synthetic.

### Limits in 0.1.0

- One language per help center; no private collections for signed-in readers, version picker or external search engine.
- Images are linked by HTTPS URL; there is no image upload in the editor.
- The help center sends no email and needs no cron.

## What comes from the starter

Accounts with email verification, workspaces with member, manager and owner roles, invitations, private files, an email outbox, a browser installer gated by a one-time secret, and portable `starter:backup` / `starter:restore` ZIPs. All of it runs on ordinary shared hosting.

## Screenshots

At 360 px, from the keyboard-only browser pass (more, and 1280 px versions, in [docs/screenshots](docs/screenshots/README.md)):

<p>
<img src="docs/screenshots/help-home-360.png" alt="Public help center at 360 px" width="200">
<img src="docs/screenshots/help-article-360.png" alt="Help article with a long title at 360 px" width="200">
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
