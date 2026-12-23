<?php

namespace App\Console\Commands;

use App\Actions\Docs\CreateArticle;
use App\Actions\Docs\ManageVersions;
use App\Actions\Docs\PublishRevision;
use App\Actions\Docs\SaveCategory;
use App\Actions\Docs\SaveCollection;
use App\Actions\Docs\SaveDraft;
use App\Actions\Docs\SaveLabelTranslations;
use App\Actions\Docs\StartEdition;
use App\Models\Workspace;
use App\Support\Docs\HelpCache;
use Illuminate\Console\Command;

/**
 * Fills a workspace with the synthetic demo from the handbook: an
 * installation collection and a guide with two headings, published, plus a
 * private draft edit that search must not find. It also shows the 0.2.0
 * features: a private collection for the team, a Spanish translation and an
 * earlier version (1.x) kept before the upgrade guide changed.
 */
class DemoCommand extends Command
{
    protected $signature = 'docspace:demo {workspace : Workspace slug} {--help-slug= : Public help center address (default: the workspace slug)}';

    protected $description = 'Add synthetic demo content to a workspace and open its help center';

    public function handle(SaveCollection $collections, SaveCategory $categories, CreateArticle $create, SaveDraft $save, PublishRevision $publish, StartEdition $editions, SaveLabelTranslations $labels, ManageVersions $versions): int
    {
        $workspace = Workspace::query()->where('slug', $this->argument('workspace'))->first();
        if (! $workspace) {
            $this->error('No workspace with that slug.');

            return self::FAILURE;
        }
        if ($workspace->docCollections()->exists()) {
            $this->error('This workspace already has collections. The demo only fills an empty library.');

            return self::FAILURE;
        }

        $owner = $workspace->owner;
        $workspace->forceFill(['help_slug' => $this->option('help-slug') ?: $workspace->slug])->save();
        HelpCache::bump($workspace);

        $install = $collections->handle($owner, $workspace, ['title' => 'Installation', 'description' => 'Set up the product on your own server.', 'visibility' => 'public', 'position' => 0]);
        $start = $categories->handle($owner, $workspace, $install, ['title' => 'Getting started', 'visibility' => 'public', 'position' => 0]);
        $billing = $collections->handle($owner, $workspace, ['title' => 'Billing', 'visibility' => 'public', 'position' => 1]);
        $invoices = $categories->handle($owner, $workspace, $billing, ['title' => 'Invoices', 'visibility' => 'public', 'position' => 0]);

        $guides = [
            [$start, 'Install on shared hosting', 'Requirements and the five-minute setup.', "## Requirements\n\n- PHP 8.3 or 8.4\n- MySQL 8.4 or MariaDB 10.11\n\n## Setup\n\n1. Upload the release ZIP.\n2. Open `/install` and follow the steps.\n"],
            [$start, 'Upgrade to a new version', 'Back up, replace the files, run migrations.', "## Before you start\n\nTake a backup with `php artisan starter:backup`.\n\n## Upgrade\n\nReplace the files and run `php artisan migrate --force`.\n"],
            [$invoices, 'Download an invoice', 'Where to find past invoices.', "## Download\n\nOpen **Billing**, then **Invoices**, and choose **Download**.\n"],
        ];
        foreach ($guides as [$category, $title, $description, $markdown]) {
            $article = $create->handle($owner, $workspace, $category, $title);
            $revision = $save->handle($owner, $article, $article->latestVersion(), ['title' => $title, 'meta_description' => $description, 'markdown' => $markdown]);
            $publish->handle($owner, $workspace, $article->refresh(), $revision);
        }

        // A collection only signed-in members and readers see.
        $runbooks = $collections->handle($owner, $workspace, ['title' => 'Team runbooks', 'description' => 'For the support team only.', 'visibility' => 'private', 'position' => 2]);
        $onCall = $categories->handle($owner, $workspace, $runbooks, ['title' => 'On call', 'visibility' => 'public', 'position' => 0]);
        $runbook = $create->handle($owner, $workspace, $onCall, 'Restore a customer backup');
        $revision = $save->handle($owner, $runbook, $runbook->latestVersion(), ['title' => 'Restore a customer backup', 'markdown' => "## Steps\n\n1. Confirm the request in the ticket.\n2. Run `php artisan starter:restore` on a staging copy first.\n"]);
        $publish->handle($owner, $workspace, $runbook->refresh(), $revision);

        // Spanish: a translated guide and collection name. Other guides fall back to English.
        $first = $workspace->articles()->orderBy('id')->first();
        $workspace->forceFill(['help_locale' => 'en', 'help_locales' => ['es'], 'help_version_label' => '2.x'])->save();
        $spanish = $editions->handle($owner, $workspace, $first, null, 'es');
        $revision = $save->handle($owner, $first, $first->latestVersion($spanish), ['title' => 'Instalar en un alojamiento compartido', 'meta_description' => 'Requisitos y la instalación en cinco minutos.', 'markdown' => "## Requisitos\n\n- PHP 8.3 u 8.4\n- MySQL 8.4 o MariaDB 10.11\n\n## Instalación\n\n1. Sube el ZIP de la versión.\n2. Abre `/install` y sigue los pasos.\n"], $spanish);
        $publish->handle($owner, $workspace, $first, $revision);
        $labels->handle($owner, $workspace, $install, ['es' => ['title' => 'Instalación', 'description' => 'Instala el producto en tu propio servidor.']], [$start->id => ['es' => 'Primeros pasos']]);

        // Version 1.x keeps today's guides; the upgrade guide then changes for 2.x.
        $versions->keepCurrentAs($owner, $workspace, '1.x');
        $upgrade = $workspace->articles()->where('slug', 'upgrade-to-a-new-version')->firstOrFail();
        $revision = $save->handle($owner, $upgrade, $upgrade->latestVersion(), ['title' => 'Upgrade to a new version', 'meta_description' => 'Back up, replace the files, run migrations.', 'markdown' => $guides[1][3]."\nFrom 2.x on, open **Installation** in the app and choose **Check for updates** instead.\n"]);
        $publish->handle($owner, $workspace, $upgrade->refresh(), $revision);

        // A private edit: visible in the editor, never in search until published.
        $save->handle($owner, $first, $first->latestVersion(), ['title' => 'Install on shared hosting', 'meta_description' => 'Requirements and the five-minute setup.', 'markdown' => $guides[0][3]."\n\nDraft note: PHP 8.2 support ends soon.\n"]);

        $this->info('Demo content added. Public help center: '.route('help.home', $workspace->help_slug));

        return self::SUCCESS;
    }
}
