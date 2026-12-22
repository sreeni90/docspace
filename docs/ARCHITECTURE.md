# Architecture

## Layout

```text
app/Actions/         One class per state-changing use case (workspaces, files, accounts)
app/Http/Requests/   Input validation and normalization
app/Http/Middleware/ Workspace resolution, installer gate, security headers
app/Livewire/        Interactive workspace screens (members, settings)
app/Policies/        Workspace and file permissions
app/Support/         Outbox, installer, backups, settings, CSV, activity log
database/migrations/ Ordered, forward-compatible schema changes
resources/views/     Blade pages and components
tests/Feature/       Policy, workflow, isolation and shared check tests
docs/                Install, hosting, upgrade, recovery and checks
```

## From request to commit

1. `ResolveWorkspace` loads `/w/{ws}` through the signed-in user's active membership. Anything else is a 404. Child records are loaded through the workspace (`$workspace->attachments()->whereKey(...)`), never by id alone.
2. A Form Request or Livewire `validate()` checks input. A policy is checked on every mutation. Only validated values reach the action.
3. The action writes related rows in one transaction and records activity. Email is recorded in the outbox in the same transaction and attempted after commit.
4. HTML writes answer with 303 and a status message. Disallowed actions are 403, inaccessible records 404.

Livewire components use the `BelongsToWorkspace` trait: the workspace id is `#[Locked]`, and the membership is re-resolved on every request, so removing a member takes effect on their next click.

## Identity and roles

| Role | Stored as | Can |
| --- | --- | --- |
| Member | `memberships.role = member` | Daily work, files. |
| Manager | `memberships.role = manager` | Workspace settings, activity log, exports. |
| Owner | `workspaces.owner_user_id` | Invitations, roles, removal, transfer, deletion. |
| Operator | `users.is_operator` | Installation settings only. No implicit workspace access. |

Registration never grants a membership. Invitations are accepted once, by POST, with the matching verified address.

## Tables

`users`, `workspaces`, `memberships`, `invitations`, `activity_logs`, `deliveries`, `attachments` and `settings`. Invitation tokens are stored as a SHA-256 digest for lookup and encrypted with the `APP_KEY` so the email can be rebuilt on retry. Deliveries store the recipient, kind and subject, never the message body.

## Email outbox

`Outbox::record()` writes a delivery with a unique `event_key`. `Outbox::attempt()` claims it with a lease, rebuilds the message from current state (a revoked invitation is cancelled, not sent), and records success or a short error code. Failures back off exponentially and stop after five tries. SMTP can accept a message just before a process dies, so the outbox can send twice in rare cases; each attempt carries a stable Message-ID.

## Installer

`Installation::state()` is `installed` when the flag file exists or the database holds an `installed_at` setting, so a lost flag file never reopens setup. The installer refuses to run without a 32+ byte secret in a private file, compares it in constant time, rate-limits attempts, runs read-only checks, refuses non-empty databases, writes `.env` atomically, journals each step for safe resumption and deletes the secret when done.

## Adding a product feature

1. Add a migration with `workspace_id` and indexes for common filters.
2. Add a model, an action per use case and a policy method on `WorkspacePolicy` or a new policy.
3. Put routes inside the `w/{ws}` group and load records through the workspace.
4. Add feature tests for the happy path, a role that is refused (403) and a cross-workspace replay (404).
5. Add new tables to the isolation test and check that `starter:backup` picks them up (it backs up every table that is not a framework table).

## DocSpace

| Piece | Where |
| --- | --- |
| Tables | `collections`, `categories`, `articles`, `article_revisions`, `article_recoveries`, `article_feedback`, `search_misses`; `workspaces.help_slug`, `help_title`, `help_cache_version` |
| Abilities | `docs.write` (member), `docs.publish`, `docs.library`, `docs.feedback` (manager) in `DocSpaceServiceProvider` |
| Use cases | `app/Actions/Docs`: `CreateArticle`, `SaveDraft`, `PublishRevision`, `PlaceArticle`, `SaveCollection`, `SaveCategory`, `RecordVote` |
| Rendering | `App\Support\Docs\MarkdownRenderer`, the only path from Markdown to HTML (preview and publication) |
| Public read model | `App\Support\Docs\HelpCenter` with `HelpCache` |

**Two pointers.** An article has `draft_revision_id` and `published_revision_id`. Revisions are immutable rows numbered per article; `(article_id, version)` is unique. Saving locks the article row and checks the version the editor loaded, so concurrent saves produce one winner and one recovery copy (tested with two processes on MariaDB).

**One visibility rule.** `Article::scopePubliclyVisible()` requires a published article with a published revision in a public category of a public, unarchived collection in that help center. Reader pages, navigation, search, the sitemap and voting all use it, and they read only the published revision.

**Cache.** Public pages are cached under `help_cache_version`. Publishing, archiving, moving, visibility changes and help center settings bump it, so every cached page, navigation tree and sitemap expires together.

**Safe Markdown.** CommonMark escapes raw HTML and drops unsafe links; a listener assigns unique heading ids and builds the table of contents from the parsed tree; `symfony/html-sanitizer` then allows only listed elements, attributes and URL schemes (`http`, `https`, `mailto`, relative). Public pages also send a nonce-based content security policy.
