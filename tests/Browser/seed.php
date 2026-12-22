<?php

// Demo data for the browser pass (tests/Browser/run.mjs): the built-in demo
// library plus a published guide with a long title. Run after
// `starter:install`: php tests/Browser/seed.php

use App\Actions\Docs\CreateArticle;
use App\Actions\Docs\PublishRevision;
use App\Actions\Docs\SaveDraft;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$owner = User::query()->where('email', 'owner@example.org')->firstOrFail();
$workspace = $owner->workspaces()->firstOrFail();
Artisan::call('docspace:demo', ['workspace' => $workspace->slug, '--help-slug' => 'northern-gardeners']);

$category = $workspace->categories()->orderBy('id')->firstOrFail();
$title = 'Restoring a backup of the seed catalogue onto a second server after a hosting change';
$article = app(CreateArticle::class)->handle($owner, $workspace, $category, $title);
$revision = app(SaveDraft::class)->handle($owner, $article, $article->latestVersion(), [
    'title' => $title,
    'meta_description' => 'Move the whole library, including germination notes and photos, without losing a single record.',
    'markdown' => "## Before you start\n\nYou need shell access on both servers and the backup password.\n\n## Restore\n\nRun `php artisan starter:restore /path/to/a-very-long-backup-file-name-2026-12-22-northern-hemisphere.zip` and follow the prompts.\n",
]);
app(PublishRevision::class)->handle($owner, $workspace, $article->refresh(), $revision);

echo "Seeded the demo help center.\n";
