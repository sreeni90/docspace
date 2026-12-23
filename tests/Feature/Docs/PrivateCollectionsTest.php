<?php

namespace Tests\Feature\Docs;

use App\Actions\Workspaces\AcceptInvitation;
use App\Actions\Workspaces\InviteMember;
use App\Actions\Workspaces\RevokeMembership;
use App\Enums\Role;
use App\Models\ArticleFeedback;
use App\Models\Membership;
use App\Models\SearchMiss;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDocs;
use Tests\TestCase;

/** Private collections: readable in the help center by signed-in members and readers only. */
class PrivateCollectionsTest extends TestCase
{
    use BuildsDocs, RefreshDatabase;

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = $this->helpCenter('acme-help', ['slug' => 'acme']);
        $public = $this->collection($this->workspace, 'Installation');
        $this->publishedArticle($this->workspace, $this->category($this->workspace, $public, 'Getting started'), 'Install guide', 'Upload the files.');
        $runbooks = $this->collection($this->workspace, 'Runbooks', 'private', 1);
        $this->publishedArticle($this->workspace, $this->category($this->workspace, $runbooks, 'On call'), 'Restart the queue', 'Run the restart script on the primary.');
        $this->publishedArticle($this->workspace, $this->category($this->workspace, $public, 'Staff notes', 'private', 1), 'Refund rules', 'Refunds over 500 need a second approver.');
    }

    private function reader(): User
    {
        return $this->memberOf($this->workspace, Role::Reader);
    }

    public function test_visitors_never_see_private_collections_or_categories(): void
    {
        $this->get(route('help.home', 'acme-help'))->assertOk()
            ->assertSee('Install guide')->assertDontSee('Runbooks')->assertDontSee('Restart the queue')->assertDontSee('Refund rules')
            ->assertSee('Team sign in');
        $this->get(route('help.article', ['acme-help', 'restart-the-queue']))->assertNotFound();
        $this->get(route('help.article', ['acme-help', 'refund-rules']))->assertNotFound();
        $this->get(route('help.collection', ['acme-help', 'runbooks']))->assertNotFound();
        $this->get(route('help.search', ['acme-help', 'q' => 'restart']))->assertOk()->assertDontSee('Restart the queue');
        $this->get(route('help.search', ['acme-help', 'q' => 'second approver']))->assertOk()->assertDontSee('Refund rules');
        $this->post(route('help.vote', ['acme-help', 'restart-the-queue']), ['revision_id' => 1, 'helpful' => 1])->assertNotFound();
    }

    public function test_members_and_readers_read_private_guides_on_uncached_unindexed_pages(): void
    {
        foreach ([$this->memberOf($this->workspace), $this->reader(), $this->workspace->owner] as $user) {
            $this->actingAs($user);
            $this->get(route('help.home', 'acme-help'))->assertOk()
                ->assertSee('Runbooks')->assertSee('Restart the queue')->assertSee('Refund rules')->assertSee('Team only')
                ->assertSee('Signed in as')->assertDontSee('Team sign in');

            $page = $this->get(route('help.article', ['acme-help', 'restart-the-queue']))->assertOk()
                ->assertSee('Run the restart script')->assertSee('Only signed-in members and readers')
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
            $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
            $this->assertSame('noindex, nofollow', $page->headers->get('X-Robots-Tag'));

            $this->get(route('help.collection', ['acme-help', 'runbooks']))->assertOk()->assertSee('Restart the queue');
            $this->get(route('help.search', ['acme-help', 'q' => 'second approver']))->assertOk()->assertSee('Refund rules');
            $this->post('/logout');
        }
    }

    public function test_the_sitemap_lists_public_guides_only_even_for_members(): void
    {
        $this->actingAs($this->workspace->owner)->get(route('help.sitemap', 'acme-help'))->assertOk()
            ->assertSee('install-guide')->assertDontSee('restart-the-queue')->assertDontSee('refund-rules');
    }

    public function test_cached_team_pages_never_reach_visitors(): void
    {
        $this->actingAs($this->memberOf($this->workspace));
        $this->get(route('help.home', 'acme-help'))->assertSee('Runbooks');
        $this->get(route('help.article', ['acme-help', 'restart-the-queue']))->assertOk();
        $this->post('/logout');

        $this->get(route('help.home', 'acme-help'))->assertOk()->assertDontSee('Runbooks');
        $this->get(route('help.article', ['acme-help', 'restart-the-queue']))->assertNotFound();
    }

    public function test_people_outside_the_workspace_and_removed_members_get_404(): void
    {
        $other = $this->helpCenter('other-help', ['slug' => 'other']);
        $outsider = $this->memberOf($other, Role::Manager);
        $this->actingAs($outsider)->get(route('help.article', ['acme-help', 'restart-the-queue']))->assertNotFound();
        $this->get(route('help.home', 'acme-help'))->assertOk()->assertDontSee('Runbooks')->assertDontSee('Team sign in');

        $reader = $this->reader();
        $this->actingAs($reader)->get(route('help.article', ['acme-help', 'restart-the-queue']))->assertOk();
        $membership = Membership::query()->where('user_id', $reader->id)->firstOrFail();
        app(RevokeMembership::class)->handle($this->workspace->owner, $this->workspace, $membership->id);
        $this->get(route('help.article', ['acme-help', 'restart-the-queue']))->assertNotFound();
    }

    public function test_readers_have_no_workspace_screens(): void
    {
        $reader = $this->reader();
        $article = $this->workspace->articles()->firstOrFail();
        $this->actingAs($reader);

        $this->get(route('dashboard'))->assertRedirect(route('workspaces.show', 'acme'));
        $this->get(route('workspaces.show', 'acme'))->assertRedirect(route('help.home', 'acme-help'));
        foreach ([
            route('docs.library', 'acme'), route('docs.feedback', 'acme'), route('workspaces.members', 'acme'),
            route('workspaces.settings', 'acme'), route('files.index', 'acme'), route('activity.index', 'acme'),
            route('activity.export', 'acme'), route('docs.articles.edit', ['acme', $article->id]),
        ] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('docs.articles.store', 'acme'), ['category_id' => $article->category_id, 'title' => 'Mine'])->assertForbidden();
        $this->put(route('docs.articles.draft', ['acme', $article->id]), ['base_version' => 2, 'title' => 'x', 'markdown' => 'x'])->assertForbidden();
        $this->post(route('docs.collections.store', 'acme'), ['title' => 'Mine', 'visibility' => 'public'])->assertForbidden();

        $this->workspace->forceFill(['help_slug' => null])->save();
        $this->get(route('workspaces.show', 'acme'))->assertOk()->assertSee('The help center is offline');
    }

    public function test_an_invited_reader_joins_with_the_reader_role(): void
    {
        $invitation = app(InviteMember::class)->handle($this->workspace->owner, $this->workspace, 'reader@example.org', 'reader');
        $this->assertSame('reader', $invitation->role);
        $user = User::factory()->create(['email' => 'reader@example.org']);

        app(AcceptInvitation::class)->handle($user, $invitation->id);

        $this->assertSame(Role::Reader, $this->workspace->fresh()->roleOf($user));
        $this->actingAs($user)->get(route('help.article', ['acme-help', 'restart-the-queue']))->assertOk();
    }

    public function test_team_sign_in_returns_to_the_help_center_page(): void
    {
        $this->get(route('help.sign-in', ['acme-help', 'return' => '/help/acme-help/a/restart-the-queue']))->assertRedirect(route('login'));
        $this->assertSame(url('/help/acme-help/a/restart-the-queue'), session('url.intended'));

        foreach (['//evil.example/help/acme-help', 'https://evil.example', '/help/other-help', '/help/acme-helper/a/x', '/dashboard'] as $bad) {
            $this->get(route('help.sign-in', ['acme-help', 'return' => $bad]))->assertRedirect(route('login'));
            $this->assertSame(route('help.home', 'acme-help'), session('url.intended'));
        }

        $reader = $this->reader();
        $this->get(route('help.sign-in', ['acme-help', 'return' => '/help/acme-help/a/restart-the-queue']));
        $this->post(route('login.store'), ['email' => $reader->email, 'password' => 'password'])
            ->assertRedirect(url('/help/acme-help/a/restart-the-queue'));

        $this->get(route('help.sign-in', ['acme-help', 'return' => '/help/acme-help/c/runbooks']))->assertRedirect(url('/help/acme-help/c/runbooks'));
    }

    public function test_members_vote_on_private_guides_and_their_searches_are_not_recorded(): void
    {
        $article = $this->workspace->articles()->where('slug', 'restart-the-queue')->firstOrFail();
        $this->actingAs($this->memberOf($this->workspace))
            ->post(route('help.vote', ['acme-help', 'restart-the-queue']), ['revision_id' => $article->published_revision_id, 'helpful' => 1])
            ->assertStatus(303);
        $this->assertSame(1, (int) ArticleFeedback::query()->where('article_id', $article->id)->sum('count'));

        $this->get(route('help.search', ['acme-help', 'q' => 'nothing matches this']))->assertOk();
        $this->assertSame(0, SearchMiss::query()->count());
    }
}
