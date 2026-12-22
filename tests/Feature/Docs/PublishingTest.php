<?php

namespace Tests\Feature\Docs;

use App\Actions\Docs\SaveDraft;
use App\Enums\Role;
use App\Models\Article;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDocs;
use Tests\TestCase;

/** A05-03: reader pages from one published revision; archiving removes public projections (A05-T02, A05-T04). */
class PublishingTest extends TestCase
{
    use BuildsDocs, RefreshDatabase;

    public function test_only_managers_publish_and_publishing_switches_the_pointer(): void
    {
        $workspace = $this->helpCenter();
        $article = $this->draftArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install', 'Steps');
        $route = route('docs.articles.publish', [$workspace->slug, $article->id]);

        $this->actingAs($this->memberOf($workspace))->post($route, ['revision_id' => $article->draft_revision_id])->assertForbidden();
        $this->assertNull($article->fresh()->published_revision_id);

        $this->actingAs($this->memberOf($workspace, Role::Manager))->post($route, ['revision_id' => $article->draft_revision_id])->assertStatus(303);
        $article->refresh();
        $this->assertSame([Article::PUBLISHED, $article->draft_revision_id], [$article->state, $article->published_revision_id]);
        $this->assertNotNull($article->published_at);
    }

    public function test_an_empty_revision_cannot_be_published(): void
    {
        $workspace = $this->helpCenter();
        $article = $this->draftArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install');

        $this->actingAs($workspace->owner)->post(route('docs.articles.publish', [$workspace->slug, $article->id]), ['revision_id' => $article->draft_revision_id])
            ->assertSessionHasErrors('revision');
        $this->assertNull($article->fresh()->published_revision_id);
    }

    public function test_a_revision_of_another_article_cannot_be_published(): void
    {
        $workspace = $this->helpCenter();
        $category = $this->category($workspace, $this->collection($workspace));
        $mine = $this->draftArticle($workspace, $category, 'Mine', 'Mine');
        $other = $this->draftArticle($workspace, $category, 'Other', 'Private plan');

        $this->actingAs($workspace->owner)->post(route('docs.articles.publish', [$workspace->slug, $mine->id]), ['revision_id' => $other->draft_revision_id])->assertNotFound();
        $this->assertNull($mine->fresh()->published_revision_id);
    }

    /** A05-03 completion condition: headings, metadata and navigation come from one revision. */
    public function test_the_reader_page_uses_one_revision_for_title_metadata_headings_and_toc(): void
    {
        $workspace = $this->helpCenter();
        $category = $this->category($workspace, $this->collection($workspace, 'Installation'), 'Getting started');
        $article = $this->publishedArticle($workspace, $category, 'Install on PHP 8.2', "## Requirements\n\nPHP 8.2\n\n### Extensions\n\nmbstring", 'Old description');
        app(SaveDraft::class)->handle($workspace->owner, $article, $article->latestVersion(), ['title' => 'Install on PHP 8.3', 'meta_description' => 'New description', 'markdown' => "## Server\n\nPHP 8.3"]);

        $response = $this->get(route('help.article', ['acme-help', $article->slug]))->assertOk();
        $response->assertSee('<title>Install on PHP 8.2 · Acme Help</title>', false)
            ->assertSee('<meta name="description" content="Old description">', false)
            ->assertSee('<h1 class="mb-2 text-3xl font-semibold break-words">Install on PHP 8.2</h1>', false)
            ->assertSee('<h2 id="requirements">', false)
            ->assertSee('href="#requirements"', false)->assertSee('href="#extensions"', false)
            ->assertSeeInOrder(['Help center', 'Installation', 'Getting started'])
            ->assertDontSee('Install on PHP 8.3')->assertDontSee('New description')->assertDontSee('id="server"', false);

        $this->publish($workspace, $article->fresh());
        $this->get(route('help.article', ['acme-help', $article->slug]))->assertOk()
            ->assertSee('<title>Install on PHP 8.3 · Acme Help</title>', false)->assertSee('New description')->assertSee('href="#server"', false)
            ->assertDontSee('Install on PHP 8.2')->assertDontSee('href="#requirements"', false);
        $this->get(route('help.home', 'acme-help'))->assertSee('Install on PHP 8.3')->assertDontSee('Install on PHP 8.2');
    }

    public function test_reader_pages_send_a_strict_content_security_policy(): void
    {
        $workspace = $this->helpCenter();
        $article = $this->publishedArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install', 'Text');

        $csp = $this->get(route('help.article', ['acme-help', $article->slug]))->assertOk()->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self' 'nonce-", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
    }

    /** A05-T02 */
    public function test_published_markdown_renders_no_executable_author_content(): void
    {
        $workspace = $this->helpCenter();
        $article = $this->publishedArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install', implode("\n\n", [
            '<script>document.title="pwned"</script>',
            '<img src=x onerror="alert(1)">',
            '[Click](javascript:alert(2)) [Data](data:text/html,<script>alert(3)</script>)',
            '<a href="javascript:alert(4)">raw link</a> <iframe src="https://evil.example"></iframe>',
        ]));

        $html = $this->get(route('help.article', ['acme-help', $article->slug]))->assertOk()->getContent();
        $body = substr($html, strpos($html, '<div class="doc-content">'));
        $body = substr($body, 0, strpos($body, '<section id="feedback"'));

        $this->assertDoesNotMatchRegularExpression('/<(script|iframe|object|embed)\b/i', $body);
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $body);
        $this->assertStringNotContainsStringIgnoringCase('href="javascript', $body);
        $this->assertStringNotContainsStringIgnoringCase('href="data', $body);
        $this->assertStringContainsString('&lt;script&gt;', $body);
    }

    public function test_hidden_parents_drafts_and_archived_articles_are_not_public(): void
    {
        $workspace = $this->helpCenter();
        $public = $this->collection($workspace, 'Public');
        $privateCollection = $this->collection($workspace, 'Internal', 'private');
        $publicCategory = $this->category($workspace, $public, 'Open');
        $privateCategory = $this->category($workspace, $public, 'Staff only', 'private');

        $visible = $this->publishedArticle($workspace, $publicCategory, 'Visible', 'Hello');
        $inPrivateCategory = $this->publishedArticle($workspace, $privateCategory, 'Staff guide', 'Hidden');
        $inPrivateCollection = $this->publishedArticle($workspace, $this->category($workspace, $privateCollection, 'Ops'), 'Runbook', 'Hidden');
        $draft = $this->draftArticle($workspace, $publicCategory, 'Not yet', 'Draft');
        $archived = $this->publishedArticle($workspace, $publicCategory, 'Retired', 'Old');
        $this->actingAs($workspace->owner)->post(route('docs.articles.archive', [$workspace->slug, $archived->id]), ['archived' => 1])->assertStatus(303);
        auth()->logout();

        $this->get(route('help.article', ['acme-help', $visible->slug]))->assertOk();
        foreach ([$inPrivateCategory, $inPrivateCollection, $draft, $archived] as $hidden) {
            $this->get(route('help.article', ['acme-help', $hidden->slug]))->assertNotFound();
        }
        $this->get(route('help.home', 'acme-help'))->assertOk()->assertSee('Visible')
            ->assertDontSee('Staff guide')->assertDontSee('Runbook')->assertDontSee('Not yet')->assertDontSee('Retired')->assertDontSee('Internal');
        $this->get(route('help.collection', ['acme-help', $privateCollection->slug]))->assertNotFound();
        $this->get(route('help.home', 'no-such-site'))->assertNotFound();
    }

    /** A05-T04: archiving a collection removes its articles from reads, search and the sitemap. */
    public function test_archiving_a_collection_removes_its_articles_everywhere(): void
    {
        $workspace = $this->helpCenter();
        $collection = $this->collection($workspace, 'Installation');
        $category = $this->category($workspace, $collection);
        $one = $this->publishedArticle($workspace, $category, 'Install on shared hosting', 'Upload the ZIP');
        $two = $this->publishedArticle($workspace, $category, 'Upgrade guide', 'Back up first');
        $keep = $this->publishedArticle($workspace, $this->category($workspace, $this->collection($workspace, 'Billing'), 'Invoices'), 'Download invoices', 'Upload receipts');

        // Warm every cached projection first.
        $this->get(route('help.article', ['acme-help', $one->slug]))->assertOk();
        $this->get(route('help.search', ['acme-help', 'q' => 'upload']))->assertSee('Install on shared hosting');
        $this->get(route('help.sitemap', 'acme-help'))->assertSee('/a/'.$one->slug, false);
        $this->get(route('help.home', 'acme-help'))->assertSee('Upgrade guide');

        $this->actingAs($workspace->owner)->post(route('docs.collections.archive', [$workspace->slug, $collection->id]), ['archived' => 1])->assertStatus(303);
        auth()->logout();

        $this->get(route('help.article', ['acme-help', $one->slug]))->assertNotFound();
        $this->get(route('help.article', ['acme-help', $two->slug]))->assertNotFound();
        $this->get(route('help.search', ['acme-help', 'q' => 'upload']))->assertOk()->assertDontSee('Install on shared hosting')->assertSee('Download invoices');
        $this->get(route('help.search', ['acme-help', 'q' => 'back up']))->assertOk()->assertDontSee('Upgrade guide');
        $sitemap = $this->get(route('help.sitemap', 'acme-help'))->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $sitemap->assertDontSee('/a/'.$one->slug, false)->assertDontSee('/a/'.$two->slug, false)->assertSee('/a/'.$keep->slug, false);
        $this->get(route('help.home', 'acme-help'))->assertDontSee('Upgrade guide')->assertSee('Download invoices');
        $this->assertSame(Article::PUBLISHED, $one->fresh()->state, 'The articles themselves are untouched and return with the collection.');

        $this->actingAs($workspace->owner)->post(route('docs.collections.archive', [$workspace->slug, $collection->id]), ['archived' => 0])->assertStatus(303);
        auth()->logout();
        $this->get(route('help.article', ['acme-help', $one->slug]))->assertOk();
    }

    public function test_making_a_category_private_invalidates_cached_pages(): void
    {
        $workspace = $this->helpCenter();
        $collection = $this->collection($workspace);
        $category = $this->category($workspace, $collection, 'Open');
        $article = $this->publishedArticle($workspace, $category, 'Guide', 'Text');
        $this->get(route('help.article', ['acme-help', $article->slug]))->assertOk();

        $this->actingAs($workspace->owner)->put(route('docs.categories.update', [$workspace->slug, $category->id]), ['title' => 'Open', 'visibility' => 'private'])->assertStatus(303);
        auth()->logout();

        $this->get(route('help.article', ['acme-help', $article->slug]))->assertNotFound();
    }

    public function test_archived_articles_are_restored_as_drafts(): void
    {
        $workspace = $this->helpCenter();
        $article = $this->publishedArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Guide', 'Text');
        $this->actingAs($workspace->owner);

        $this->post(route('docs.articles.archive', [$workspace->slug, $article->id]), ['archived' => 1])->assertStatus(303);
        $this->post(route('docs.articles.publish', [$workspace->slug, $article->id]), ['revision_id' => $article->draft_revision_id])->assertSessionHasErrors('revision');
        $this->post(route('docs.articles.archive', [$workspace->slug, $article->id]), ['archived' => 0])->assertStatus(303);

        $article->refresh();
        $this->assertSame([Article::DRAFT, null], [$article->state, $article->published_revision_id]);
        $this->post(route('docs.articles.publish', [$workspace->slug, $article->id]), ['revision_id' => $article->draft_revision_id])->assertStatus(303);
        $this->assertTrue($article->fresh()->isPublished());
    }
}
