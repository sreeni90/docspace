<?php

namespace Tests\Feature\Docs;

use App\Models\Workspace;
use App\Support\Backup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsDocs;
use Tests\TestCase;

/** DocSpace parts of the shared checks: S-T06, S-T08 (markup) and S-T09. */
class DocsReleaseChecksTest extends TestCase
{
    use BuildsDocs, RefreshDatabase;

    private function assertAccessibleMarkup(string $html, string $page): void
    {
        $this->assertStringContainsString('href="#main"', $html, "$page has a skip link");
        $this->assertStringContainsString('id="main"', $html, "$page has a main landmark");
        $this->assertStringContainsString('name="viewport" content="width=device-width, initial-scale=1"', $html);

        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $ids = [];
        foreach ($xpath->query('//*[@id]') as $node) {
            $ids[] = $node->getAttribute('id');
        }
        $this->assertSame(array_unique($ids), $ids, "$page has unique ids");
        foreach ($xpath->query('//input[not(@type="hidden") and not(@type="submit")] | //select | //textarea') as $control) {
            $id = $control->getAttribute('id');
            $this->assertTrue($id !== '' && $xpath->query("//label[@for='$id']")->length > 0, "$page: control {$control->getAttribute('name')} has a label");
        }
        foreach ($xpath->query('//button') as $button) {
            $this->assertNotSame('', trim($button->textContent), "$page: buttons have visible text");
        }
        $this->assertSame(1, $xpath->query('//h1')->length, "$page has one h1");
    }

    /** S-T08 markup part, with long labels. */
    public function test_docs_and_help_pages_are_labelled_with_long_titles(): void
    {
        $workspace = $this->helpCenter();
        $long = trim(str_repeat('Extraordinarily long collection title ', 3));
        $collection = $this->collection($workspace, $long);
        $category = $this->category($workspace, $collection, $long);
        $article = $this->publishedArticle($workspace, $category, trim(str_repeat('Very long article title ', 6)), "## Section\n\nText\n\n### Sub\n\nMore");
        $this->draftArticle($workspace, $category, 'Second', 'Text');

        $pages = [
            route('docs.library', $workspace->slug),
            route('docs.articles.edit', [$workspace->slug, $article->id]),
            route('docs.feedback', $workspace->slug),
        ];
        foreach ($pages as $url) {
            $html = $this->actingAs($workspace->owner)->get($url)->assertOk()->getContent();
            $this->assertAccessibleMarkup($html, $url);
            $this->assertStringContainsString('break-words', $html);
        }
        $preview = $this->post(route('docs.articles.preview', [$workspace->slug, $article->id]), ['base_version' => 2, 'title' => 'T', 'markdown' => "## A\n\nB"])->assertOk()->getContent();
        $this->assertStringContainsString('Preview (not saved)', $preview);

        auth()->logout();
        foreach ([route('help.home', 'acme-help'), route('help.collection', ['acme-help', $collection->slug]), route('help.article', ['acme-help', $article->slug]), route('help.search', ['acme-help', 'q' => 'text'])] as $url) {
            $this->assertAccessibleMarkup($this->get($url)->assertOk()->getContent(), $url);
        }
    }

    /** S-T06: DocSpace needs neither email nor cron to write, publish or serve pages. */
    public function test_publishing_and_reading_work_without_mail_or_scheduler(): void
    {
        Mail::fake();
        $workspace = $this->helpCenter();
        $article = $this->publishedArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install', 'Text');

        $this->get(route('help.article', ['acme-help', $article->slug]))->assertOk();
        Mail::assertNothingSent();
    }

    /** S-T09: a backup with articles, revisions and feedback restores into a separate database. */
    public function test_docs_data_survives_backup_and_restore(): void
    {
        $default = config('database.default');
        if ($default === 'sqlite') {
            $file = $this->privateRoot.'/restore.sqlite';
            touch($file);
            config(['database.connections.restore_target' => array_merge(config('database.connections.sqlite'), ['database' => $file])]);
        } elseif ($database = getenv('RESTORE_TEST_DB_DATABASE')) {
            config(['database.connections.restore_target' => array_merge(config('database.connections.'.$default), ['database' => $database])]);
            Schema::connection('restore_target')->dropAllTables();
        } else {
            $this->markTestSkipped('Set RESTORE_TEST_DB_DATABASE to an empty database on the same server.');
        }

        $workspace = $this->helpCenter();
        $article = $this->publishedArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install', "## Requirements\n\nPHP 8.3");
        $this->editDraft($article, 'Install', 'Unpublished edit');
        $this->post(route('help.vote', ['acme-help', $article->slug]), ['revision_id' => $article->published_revision_id, 'helpful' => 1])->assertStatus(303);

        $zip = $this->privateRoot.'/docs-backup.zip';
        $result = Backup::create($zip, 'backup-pass-123');
        foreach (['collections', 'categories', 'articles', 'article_revisions', 'article_feedback'] as $table) {
            $this->assertGreaterThan(0, $result['manifest']['tables'][$table] ?? 0, "$table is in the backup");
        }

        try {
            $restored = Backup::restore($zip, 'backup-pass-123', 'restore_target');
            $this->assertSame($result['manifest']['tables'], $restored['counts']);

            // Serve the help page from the restored database.
            Cache::flush();
            config(['database.default' => 'restore_target']);
            $this->get(route('help.article', ['acme-help', $article->slug]))->assertOk()->assertSee('PHP 8.3')->assertDontSee('Unpublished edit');
            $this->assertSame(1, (int) DB::table('article_feedback')->sum('count'));
            $this->assertNotNull(Workspace::query()->where('help_slug', 'acme-help')->first());
        } finally {
            config(['database.default' => $default]);
            if ($default !== 'sqlite') {
                Schema::connection('restore_target')->dropAllTables();
            }
            DB::purge('restore_target');
        }
    }
}
