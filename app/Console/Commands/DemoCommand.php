<?php

namespace App\Console\Commands;

use App\Actions\Docs\CreateArticle;
use App\Actions\Docs\PublishRevision;
use App\Actions\Docs\SaveCategory;
use App\Actions\Docs\SaveCollection;
use App\Actions\Docs\SaveDraft;
use App\Models\Workspace;
use App\Support\Docs\HelpCache;
use Illuminate\Console\Command;

/**
 * Fills a workspace with the synthetic demo from the handbook: an
 * installation collection and a guide with two headings, published, plus a
 * private draft edit that search must not find.
 */
class DemoCommand extends Command
{
    protected $signature = 'docspace:demo {workspace : Workspace slug} {--help-slug= : Public help center address (default: the workspace slug)}';

    protected $description = 'Add synthetic demo content to a workspace and open its help center';

    public function handle(SaveCollection $collections, SaveCategory $categories, CreateArticle $create, SaveDraft $save, PublishRevision $publish): int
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

        // A private edit: visible in the editor, never in search until published.
        $first = $workspace->articles()->orderBy('id')->first();
        $save->handle($owner, $first, $first->latestVersion(), ['title' => 'Install on shared hosting', 'meta_description' => 'Requirements and the five-minute setup.', 'markdown' => $guides[0][3]."\n\nDraft note: PHP 8.2 support ends soon.\n"]);

        $this->info('Demo content added. Public help center: '.route('help.home', $workspace->help_slug));

        return self::SUCCESS;
    }
}
