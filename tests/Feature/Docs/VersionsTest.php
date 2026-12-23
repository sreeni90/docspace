<?php

namespace Tests\Feature\Docs;

use App\Actions\Docs\ManageVersions;
use App\Actions\Docs\PublishRevision;
use App\Actions\Docs\SaveDraft;
use App\Actions\Docs\StaleDraft;
use App\Actions\Docs\StartEdition;
use App\Actions\Workspaces\DeleteWorkspace;
use App\Enums\Role;
use App\Models\Article;
use App\Models\ArticleEdition;
use App\Models\ArticleFeedback;
use App\Models\ArticleRevision;
use App\Models\HelpVersion;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDocs;
use Tests\TestCase;

/** Earlier versions and the public version picker. */
class VersionsTest extends TestCase
{
    use BuildsDocs, RefreshDatabase;

    private Workspace $workspace;

    private Article $install;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->helpCenter('acme-help', ['slug' => 'acme']);
        $this->workspace->forceFill(['help_version_label' => '3.x'])->save();
        $category = $this->category($this->workspace, $this->collection($this->workspace));
        $this->install = $this->publishedArticle($this->workspace, $category, 'Install guide', 'You need PHP 8.2 and the legacy installer.');
    }

    private function keep(string $label = '2.x'): HelpVersion
    {
        return app(ManageVersions::class)->keepCurrentAs($this->workspace->owner, $this->workspace->refresh(), $label);
    }

    private function republish(Article $article, string $markdown): Article
    {
        $this->editDraft($article, $article->draftRevision->title, $markdown);

        return $this->publish($this->workspace, $article->refresh());
    }

    public function test_keeping_a_version_freezes_its_guides_while_the_latest_moves_on(): void
    {
        $version = $this->keep();
        $this->assertSame('2-x', $version->slug);
        $this->republish($this->install, 'You need PHP 8.3 and the browser installer.');

        $this->get(route('help.article', ['acme-help', 'install-guide']))->assertOk()
            ->assertSee('PHP 8.3')->assertDontSee('PHP 8.2')
            ->assertSee('<label for="help-version">Version</label>', false)->assertSee('3.x (latest)');
        $this->get(route('help.article', ['acme-help', 'install-guide', 'v' => '2-x']))->assertOk()
            ->assertSee('PHP 8.2')->assertDontSee('PHP 8.3')
            ->assertSee('You are reading the guides for version 2.x')
            ->assertSee('<link rel="canonical" href="'.route('help.article', ['acme-help', 'install-guide']).'">', false);

        $this->get(route('help.search', ['acme-help', 'q' => 'legacy installer', 'v' => '2-x']))->assertOk()->assertSee('Install guide');
        $this->get(route('help.search', ['acme-help', 'q' => 'legacy installer']))->assertOk()->assertDontSee('Install guide');
        $this->get(route('help.search', ['acme-help', 'q' => 'browser installer', 'v' => '2-x']))->assertOk()->assertDontSee('Install guide');

        $this->get(route('help.sitemap', 'acme-help'))->assertOk()->assertDontSee('v=2-x');
    }

    public function test_an_earlier_version_shows_only_the_guides_it_holds(): void
    {
        $this->keep();
        $new = $this->publishedArticle($this->workspace, $this->install->category, 'Single sign-on', 'Connect your identity provider.');

        $this->get(route('help.home', ['acme-help', 'v' => '2-x']))->assertOk()->assertSee('Install guide')->assertDontSee('Single sign-on');
        $this->get(route('help.article', ['acme-help', $new->slug, 'v' => '2-x']))->assertNotFound();
        $this->get(route('help.search', ['acme-help', 'q' => 'identity', 'v' => '2-x']))->assertOk()->assertDontSee('Single sign-on');
        $this->get(route('help.article', ['acme-help', $new->slug]))->assertOk()->assertSee('2.x (not in this version)');

        // The picker keeps the reader on the guide when the version has it, otherwise opens that version's home.
        $this->get(route('help.switch', ['acme-help', 'v' => '2-x', 'from' => 'a:install-guide']))
            ->assertRedirect(route('help.article', ['acme-help', 'install-guide', 'v' => '2-x']));
        $this->get(route('help.switch', ['acme-help', 'v' => '2-x', 'from' => 'a:'.$new->slug]))
            ->assertRedirect(route('help.home', ['acme-help', 'v' => '2-x']))
            ->assertSessionHas('help_status', 'That guide is not part of version 2.x. Here are the guides it has.');
        $this->get(route('help.switch', ['acme-help', 'from' => 'a:'.$new->slug]))->assertRedirect(route('help.article', ['acme-help', $new->slug]));
        $this->get(route('help.switch', ['acme-help', 'v' => '2-x', 'from' => 's:install']))->assertRedirect(route('help.search', ['acme-help', 'q' => 'install', 'v' => '2-x']));
        $this->get(route('help.home', ['acme-help', 'v' => 'no-such-version']))->assertNotFound();
        $this->get(route('help.switch', ['acme-help', 'v' => 'no-such-version']))->assertNotFound();
    }

    public function test_writers_fix_an_earlier_version_without_touching_the_latest(): void
    {
        $version = $this->keep();
        $edition = ArticleEdition::query()->where('version_id', $version->id)->firstOrFail();
        $member = $this->memberOf($this->workspace);
        $manager = $this->memberOf($this->workspace, Role::Manager);

        $this->actingAs($member)->get(route('docs.articles.edit', ['acme', $this->install->id, 'edition' => $edition->id]))->assertOk()
            ->assertSee('Editing <strong>Version 2.x</strong>', false)->assertSee('name="edition_id" value="'.$edition->id.'"', false);

        // Saving the latest version does not make the 2.x editor stale, and the other way round.
        $base = $this->install->latestVersion($edition);
        $this->editDraft($this->install, 'Install guide', 'Latest draft');
        $this->put(route('docs.articles.draft', ['acme', $this->install->id]), ['base_version' => $base, 'edition_id' => $edition->id, 'title' => 'Install guide', 'markdown' => 'You need PHP 8.2.1 and the legacy installer.'])
            ->assertRedirect(route('docs.articles.edit', ['acme', $this->install->id, 'edition' => $edition->id]));
        $this->assertSame('Latest draft', $this->install->fresh()->draftRevision->markdown);

        $draft = $edition->fresh()->draftRevision;
        $this->post(route('docs.articles.publish', ['acme', $this->install->id]), ['revision_id' => $draft->id])->assertForbidden();
        $this->actingAs($manager)->post(route('docs.articles.publish', ['acme', $this->install->id]), ['revision_id' => $draft->id])->assertStatus(303);
        $this->post('/logout');

        $this->get(route('help.article', ['acme-help', 'install-guide', 'v' => '2-x']))->assertSee('PHP 8.2.1');
        $this->get(route('help.article', ['acme-help', 'install-guide']))->assertSee('PHP 8.2 and')->assertDontSee('PHP 8.2.1')->assertDontSee('Latest draft');

        $this->actingAs($manager)->post(route('docs.articles.editions.unpublish', ['acme', $this->install->id, $edition->id]))->assertStatus(303);
        $this->post('/logout');
        $this->get(route('help.article', ['acme-help', 'install-guide', 'v' => '2-x']))->assertNotFound();
    }

    public function test_a_stale_save_of_an_edition_returns_409_and_keeps_a_copy_for_that_edition(): void
    {
        $version = $this->keep();
        $edition = ArticleEdition::query()->where('version_id', $version->id)->firstOrFail();
        $base = $this->install->latestVersion($edition);
        app(SaveDraft::class)->handle($this->workspace->owner, $this->install, $base, ['title' => 'Install guide', 'markdown' => 'First tab'], $edition);

        try {
            app(SaveDraft::class)->handle($this->workspace->owner, $this->install, $base, ['title' => 'Install guide', 'markdown' => 'Second tab'], $edition);
            $this->fail('The stale save should have been refused.');
        } catch (StaleDraft $stale) {
            $this->assertSame($edition->id, (int) $stale->recovery->edition_id);
        }

        $this->actingAs($this->workspace->owner)
            ->putJson(route('docs.articles.draft', ['acme', $this->install->id]), ['base_version' => $base, 'edition_id' => $edition->id, 'title' => 'x', 'markdown' => 'Third tab'])
            ->assertStatus(409);
        $recovery = $this->install->recoveries()->reorder()->oldest('id')->firstOrFail();
        $this->get(route('docs.articles.edit', ['acme', $this->install->id, 'edition' => $edition->id, 'recovery' => $recovery->id]))->assertOk()->assertSee('Second tab');
        $this->get(route('docs.articles.edit', ['acme', $this->install->id, 'recovery' => $recovery->id]))->assertNotFound();
    }

    public function test_a_guide_written_after_the_version_can_be_added_to_it(): void
    {
        $version = $this->keep();
        $new = $this->publishedArticle($this->workspace, $this->install->category, 'Single sign-on', 'Connect your identity provider.');

        $this->actingAs($this->memberOf($this->workspace))
            ->post(route('docs.articles.editions.store', ['acme', $new->id]), ['version_id' => $version->id])->assertStatus(303);
        $edition = $new->editions()->firstOrFail();
        $this->assertSame('Connect your identity provider.', $edition->draftRevision->markdown);
        $this->assertNull($edition->published_revision_id);
        $this->get(route('docs.articles.edit', ['acme', $new->id, 'edition' => $edition->id]))->assertOk()->assertDontSee('Add to version 2.x');

        app(PublishRevision::class)->handle($this->workspace->owner, $this->workspace, $new, $edition->draftRevision);
        $this->post('/logout');
        $this->get(route('help.article', ['acme-help', $new->slug, 'v' => '2-x']))->assertOk();

        // Another workspace's version cannot be used.
        $other = $this->helpCenter('other-help', ['slug' => 'other']);
        $theirs = app(ManageVersions::class)->keepCurrentAs($other->owner, $other, '1.x');
        $this->actingAs($this->workspace->owner)->post(route('docs.articles.editions.store', ['acme', $new->id]), ['version_id' => $theirs->id])->assertNotFound();
        $this->post(route('docs.articles.editions.store', ['acme', $new->id]), [])->assertStatus(422);
    }

    public function test_votes_count_against_the_revision_of_the_version_read(): void
    {
        $version = $this->keep();
        $this->republish($this->install, 'You need PHP 8.3.');
        $edition = ArticleEdition::query()->where('version_id', $version->id)->firstOrFail();

        $this->post(route('help.vote', ['acme-help', 'install-guide']), ['revision_id' => $this->install->fresh()->published_revision_id, 'helpful' => 1, 'v' => '2-x'])
            ->assertSessionHas('help_status', 'This guide was updated while you were reading. Please read the new version before voting.');
        $this->post(route('help.vote', ['acme-help', 'install-guide']), ['revision_id' => $edition->published_revision_id, 'helpful' => 0, 'v' => '2-x'])
            ->assertRedirect(route('help.article', ['acme-help', 'install-guide', 'v' => '2-x']).'#feedback');
        $this->assertSame($edition->published_revision_id, (int) ArticleFeedback::query()->sole()->revision_id);
    }

    public function test_archiving_and_privacy_apply_to_every_version(): void
    {
        $runbooks = $this->collection($this->workspace, 'Runbooks', 'private', 1);
        $this->publishedArticle($this->workspace, $this->category($this->workspace, $runbooks, 'On call'), 'Restart the queue', 'Run the script.');
        $this->keep();

        $this->get(route('help.article', ['acme-help', 'restart-the-queue', 'v' => '2-x']))->assertNotFound();
        $this->actingAs($this->memberOf($this->workspace, Role::Reader))->get(route('help.article', ['acme-help', 'restart-the-queue', 'v' => '2-x']))->assertOk();
        $this->post('/logout');

        app(PublishRevision::class)->archive($this->workspace->owner, $this->workspace, $this->install, true);
        $this->get(route('help.article', ['acme-help', 'install-guide', 'v' => '2-x']))->assertNotFound();
    }

    public function test_managers_rename_and_delete_versions(): void
    {
        $member = $this->memberOf($this->workspace);
        $this->actingAs($member)->post(route('docs.versions.store', 'acme'), ['label' => '2.x'])->assertForbidden();
        $this->post('/logout');

        $this->actingAs($this->workspace->owner)->get(route('docs.library', 'acme'))->assertOk()->assertSee('Keep today');
        $this->post(route('docs.versions.store', 'acme'), ['label' => '2.x'])->assertRedirect(route('docs.library', 'acme').'#versions');
        $this->post(route('docs.versions.store', 'acme'), ['label' => '2.x'])->assertSessionHasErrors('label', null, 'newVersion');
        $this->post(route('docs.versions.store', 'acme'), ['label' => '3.x'])->assertSessionHasErrors('label', null, 'newVersion');
        $version = HelpVersion::query()->sole();
        $this->get(route('docs.library', 'acme'))->assertSee('1 guide');

        $this->put(route('docs.versions.update', ['acme', $version->id]), ['label' => '2.9'])->assertStatus(303);
        $this->assertSame(['2-x', '2.9'], [$version->fresh()->slug, $version->fresh()->label]);
        $this->post('/logout');
        $this->get(route('help.article', ['acme-help', 'install-guide', 'v' => '2-x']))->assertOk()->assertSee('version 2.9');

        $edition = ArticleEdition::query()->sole();
        $this->post(route('help.vote', ['acme-help', 'install-guide']), ['revision_id' => $edition->published_revision_id, 'helpful' => 1, 'v' => '2-x']);
        $this->actingAs($this->workspace->owner)->delete(route('docs.versions.destroy', ['acme', $version->id]), ['confirm_label' => '2.x'])
            ->assertSessionHasErrors('confirm_label', null, 'version'.$version->id);
        $this->delete(route('docs.versions.destroy', ['acme', $version->id]), ['confirm_label' => '2.9'])->assertStatus(303);
        $this->assertSame(0, ArticleEdition::query()->count());
        $this->assertSame(0, ArticleFeedback::query()->count());
        $this->assertSame(0, ArticleRevision::query()->whereNotNull('edition_id')->count());
        $this->post('/logout');
        $this->get(route('help.article', ['acme-help', 'install-guide', 'v' => '2-x']))->assertNotFound();
        $this->get(route('help.article', ['acme-help', 'install-guide']))->assertOk()->assertDontSee('help-version');
    }

    public function test_workspaces_with_versions_can_still_be_deleted(): void
    {
        $this->keep();
        app(StartEdition::class)->handle($this->workspace->owner, $this->workspace, $this->install, HelpVersion::query()->sole(), null);

        app(DeleteWorkspace::class)->handle($this->workspace->owner, $this->workspace);

        $this->assertSame(0, ArticleEdition::query()->count());
        $this->assertSame(0, HelpVersion::query()->count());
        $this->assertSame(0, ArticleRevision::query()->count());
    }
}
