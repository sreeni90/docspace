<?php

namespace Tests\Feature\Docs;

use App\Enums\Role;
use App\Models\Article;
use App\Models\ArticleRecovery;
use App\Support\Docs\MarkdownRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDocs;
use Tests\TestCase;

/** A05-02: the revision editor, previews and optimistic saves (A05-T05). */
class EditorTest extends TestCase
{
    use BuildsDocs, RefreshDatabase;

    public function test_members_start_private_drafts_in_active_categories_only(): void
    {
        $workspace = $this->helpCenter();
        $active = $this->category($workspace, $this->collection($workspace, 'Installation'));
        $archivedCollection = $this->collection($workspace, 'Old');
        $archived = $this->category($workspace, $archivedCollection, 'Legacy');
        $archivedCollection->forceFill(['archived_at' => now()])->save();
        $member = $this->memberOf($workspace);

        $this->actingAs($member)->post(route('docs.articles.store', $workspace->slug), ['category_id' => $archived->id, 'title' => 'X'])->assertSessionHasErrorsIn('newArticle', 'category_id');
        $this->post(route('docs.articles.store', $workspace->slug), ['category_id' => $active->id, 'title' => 'Install on shared hosting'])->assertStatus(303);

        $article = Article::query()->sole();
        $this->assertSame([Article::DRAFT, null, 'install-on-shared-hosting', $member->id], [$article->state, $article->published_revision_id, $article->slug, $article->created_by]);
        $this->assertSame(1, $article->latestVersion());
        auth()->logout();
        $this->get(route('help.article', ['acme-help', $article->slug]))->assertNotFound();
    }

    public function test_saving_creates_a_new_version_and_shows_who_edited_last(): void
    {
        $workspace = $this->helpCenter();
        $article = $this->draftArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install');
        $writer = $this->memberOf($workspace, userState: ['name' => 'Priya Writer']);

        $this->actingAs($writer)->put(route('docs.articles.draft', [$workspace->slug, $article->id]), [
            'base_version' => 1, 'title' => 'Install DocSpace', 'meta_description' => 'Requirements and steps', 'markdown' => "## Requirements\n\nPHP 8.3",
        ])->assertStatus(303)->assertSessionHas('status', 'Draft saved as version 2.');

        $article->refresh();
        $draft = $article->draftRevision;
        $this->assertSame([2, 'Install DocSpace', 'Requirements and steps', $writer->id], [$draft->version, $draft->title, $draft->meta_description, $draft->author_id]);
        $this->assertStringContainsString('id="requirements"', $draft->safe_html);

        $this->get(route('docs.articles.edit', [$workspace->slug, $article->id]))->assertOk()
            ->assertSee('last edited by Priya Writer')->assertSee('name="base_version" value="2"', false);
    }

    /** A05-02 completion condition: previews use the same safe renderer as publication. */
    public function test_the_preview_uses_the_publication_renderer_and_saves_nothing(): void
    {
        $workspace = $this->helpCenter();
        $article = $this->draftArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install');
        $markdown = "## Setup\n\n<script>alert(1)</script> [x](javascript:alert(1))\n\n## Setup";
        $expected = (new MarkdownRenderer)->render($markdown)->html;

        $response = $this->actingAs($this->memberOf($workspace))->post(route('docs.articles.preview', [$workspace->slug, $article->id]), [
            'base_version' => 1, 'title' => 'Install', 'markdown' => $markdown,
        ])->assertOk();

        $response->assertSee($expected, false)->assertDontSee('<script>alert(1)</script>', false);
        $this->assertSame(1, $article->latestVersion());

        $this->actingAs($workspace->owner)->put(route('docs.articles.draft', [$workspace->slug, $article->id]), ['base_version' => 1, 'title' => 'Install', 'markdown' => $markdown]);
        $this->post(route('docs.articles.publish', [$workspace->slug, $article->id]), ['revision_id' => $article->fresh()->draft_revision_id])->assertStatus(303);
        auth()->logout();
        $this->get(route('help.article', ['acme-help', $article->slug]))->assertOk()->assertSee($expected, false);
    }

    /** A05-T05: two open editor tabs. The stale save gets 409 and its text is kept. */
    public function test_a_stale_save_gets_409_and_keeps_a_recovery_copy(): void
    {
        $workspace = $this->helpCenter();
        $article = $this->draftArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install', 'Original');
        $first = $this->memberOf($workspace);
        $second = $this->memberOf($workspace);
        $route = route('docs.articles.draft', [$workspace->slug, $article->id]);

        // Both tabs loaded version 2.
        $this->actingAs($first)->put($route, ['base_version' => 2, 'title' => 'Install', 'markdown' => 'Tab one wins'])->assertStatus(303);

        $response = $this->actingAs($second)->put($route, ['base_version' => 2, 'title' => 'Install (tab two)', 'markdown' => 'Tab two text']);
        $response->assertStatus(409)->assertSee('Someone saved a newer version')->assertSee('Tab two text')->assertSee('Tab one wins');

        $article->refresh();
        $this->assertSame(3, $article->latestVersion());
        $this->assertSame('Tab one wins', $article->draftRevision->markdown);
        $recovery = ArticleRecovery::query()->sole();
        $this->assertSame([$article->id, $second->id, 2, 'Install (tab two)', 'Tab two text'], [$recovery->article_id, $recovery->author_id, $recovery->base_version, $recovery->title, $recovery->markdown]);

        // JSON clients get the same answer.
        $this->putJson($route, ['base_version' => 2, 'title' => 'Again', 'markdown' => 'Again'])->assertStatus(409)->assertJson(['current_version' => 3]);
        $this->assertSame(2, ArticleRecovery::query()->count());

        // The kept copy can be loaded back and saved on top of the newest version.
        $this->get(route('docs.articles.edit', [$workspace->slug, $article->id]).'?recovery='.$recovery->id)->assertOk()
            ->assertSee('Tab two text')->assertSee('name="base_version" value="3"', false);
        $this->put($route, ['base_version' => 3, 'title' => 'Install', 'markdown' => "Tab one wins\n\nTab two text"])->assertStatus(303);
        $this->assertSame(4, $article->fresh()->latestVersion());
    }

    public function test_drafts_never_change_the_live_page(): void
    {
        $workspace = $this->helpCenter();
        $article = $this->publishedArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install', 'PHP 8.2 is required.');
        $this->editDraft($article, 'Install (new)', 'PHP 8.3 is required.');

        $this->get(route('help.article', ['acme-help', $article->slug]))->assertOk()->assertSee('PHP 8.2 is required.')->assertDontSee('PHP 8.3')->assertDontSee('Install (new)');
        $this->assertTrue($article->fresh()->hasUnpublishedChanges());
    }

    public function test_input_limits_are_enforced(): void
    {
        $workspace = $this->helpCenter();
        $article = $this->draftArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install');

        $this->actingAs($workspace->owner)->put(route('docs.articles.draft', [$workspace->slug, $article->id]), [
            'base_version' => 1, 'title' => '', 'meta_description' => str_repeat('a', 301), 'markdown' => str_repeat('a', MarkdownRenderer::MAX_LENGTH + 1),
        ])->assertSessionHasErrors(['title', 'meta_description', 'markdown']);
        $this->assertSame(1, $article->latestVersion());
    }

    public function test_recovery_copies_of_another_article_are_not_found(): void
    {
        $workspace = $this->helpCenter();
        $category = $this->category($workspace, $this->collection($workspace));
        $one = $this->draftArticle($workspace, $category, 'One');
        $two = $this->draftArticle($workspace, $category, 'Two');
        $recovery = ArticleRecovery::query()->create(['article_id' => $two->id, 'author_id' => $workspace->owner_user_id, 'base_version' => 1, 'title' => 'Secret', 'markdown' => 'Secret text']);

        $this->actingAs($this->memberOf($workspace, Role::Member))->get(route('docs.articles.edit', [$workspace->slug, $one->id]).'?recovery='.$recovery->id)->assertNotFound();
    }
}
