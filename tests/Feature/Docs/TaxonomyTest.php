<?php

namespace Tests\Feature\Docs;

use App\Enums\Role;
use App\Models\Category;
use App\Models\DocCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDocs;
use Tests\TestCase;

/** A05-01: collections, categories and positions; moves keep public links (A05-T06). */
class TaxonomyTest extends TestCase
{
    use BuildsDocs, RefreshDatabase;

    public function test_managers_build_collections_and_categories_and_members_cannot(): void
    {
        $workspace = $this->helpCenter();
        $manager = $this->memberOf($workspace, Role::Manager);
        $member = $this->memberOf($workspace);

        $this->actingAs($member)->post(route('docs.collections.store', $workspace->slug), ['title' => 'Nope', 'visibility' => 'public'])->assertForbidden();
        $this->assertSame(0, DocCollection::query()->count());

        $this->actingAs($manager)->post(route('docs.collections.store', $workspace->slug), ['title' => 'Installation', 'visibility' => 'public', 'position' => 2])
            ->assertStatus(303)->assertRedirect(route('docs.library', $workspace->slug));
        $collection = DocCollection::query()->sole();
        $this->assertSame(['installation', 2, $workspace->id], [$collection->slug, $collection->position, $collection->workspace_id]);

        // Slugs stay unique inside the workspace.
        $this->post(route('docs.collections.store', $workspace->slug), ['title' => 'Installation', 'visibility' => 'private'])->assertStatus(303);
        $this->assertSame(['installation', 'installation-2'], DocCollection::query()->orderBy('id')->pluck('slug')->all());

        $this->actingAs($member)->post(route('docs.categories.store', [$workspace->slug, $collection->id]), ['title' => 'Nope', 'visibility' => 'public'])->assertForbidden();
        $this->actingAs($manager)->post(route('docs.categories.store', [$workspace->slug, $collection->id]), ['title' => 'Requirements', 'visibility' => 'public'])->assertStatus(303);
        $category = Category::query()->sole();
        $this->assertSame([$collection->id, 'requirements'], [$category->collection_id, $category->slug]);

        $this->put(route('docs.categories.update', [$workspace->slug, $category->id]), ['title' => 'System requirements', 'slug' => 'system', 'position' => 5, 'visibility' => 'private'])->assertStatus(303);
        $this->assertSame(['System requirements', 'system', 5, 'private'], [$category->fresh()->title, $category->fresh()->slug, $category->fresh()->position, $category->fresh()->visibility]);

        $this->actingAs($member)->get(route('docs.library', $workspace->slug))->assertOk()->assertSee('Installation')->assertSee('System requirements')->assertDontSee('Create collection');
        $this->actingAs($manager)->get(route('docs.library', $workspace->slug))->assertOk()->assertSee('Create collection');
    }

    public function test_navigation_follows_positions(): void
    {
        $workspace = $this->helpCenter();
        $second = $this->collection($workspace, 'Billing', position: 2);
        $first = $this->collection($workspace, 'Installation', position: 1);
        $category = $this->category($workspace, $first);
        $this->category($workspace, $second, 'Invoices');
        $b = $this->publishedArticle($workspace, $category, 'Upgrade', 'Body B');
        $a = $this->publishedArticle($workspace, $category, 'Install', 'Body A');
        $this->publishedArticle($workspace, $workspace->categories()->where('title', 'Invoices')->first(), 'Refunds', 'Body R');
        $this->actingAs($workspace->owner)->put(route('docs.articles.place', [$workspace->slug, $a->id]), ['category_id' => $category->id, 'position' => 0])->assertStatus(303);

        $this->get(route('help.home', 'acme-help'))->assertOk()->assertSeeInOrder(['Installation', 'Install', 'Upgrade', 'Billing', 'Refunds']);
        $this->get(route('help.article', ['acme-help', 'install']))->assertSee('Next: Upgrade');
        $this->get(route('help.article', ['acme-help', $b->slug]))->assertSee('Previous: Install');
    }

    /** A05-T06 */
    public function test_moving_an_article_keeps_its_url_and_updates_breadcrumbs(): void
    {
        $workspace = $this->helpCenter();
        $install = $this->collection($workspace, 'Installation');
        $from = $this->category($workspace, $install, 'Getting started');
        $billing = $this->collection($workspace, 'Billing');
        $to = $this->category($workspace, $billing, 'Payments');
        $article = $this->publishedArticle($workspace, $from, 'Change your card', 'Steps.');
        $url = route('help.article', ['acme-help', $article->slug]);

        $this->get($url)->assertOk()->assertSee('Getting started')->assertSee('Installation');

        $this->actingAs($workspace->owner)->put(route('docs.articles.place', [$workspace->slug, $article->id]), ['category_id' => $to->id, 'position' => 3])->assertStatus(303);
        auth()->logout();

        $this->assertSame($url, route('help.article', ['acme-help', $article->fresh()->slug]));
        $this->get($url)->assertOk()->assertSee('Payments')->assertSee('Billing')->assertDontSee('Getting started');
    }

    public function test_the_address_is_locked_after_first_publication_and_unique_in_the_workspace(): void
    {
        $workspace = $this->helpCenter();
        $category = $this->category($workspace, $this->collection($workspace));
        $taken = $this->draftArticle($workspace, $category, 'Taken');
        $draft = $this->draftArticle($workspace, $category, 'Draft', 'Body');
        $route = route('docs.articles.place', [$workspace->slug, $draft->id]);
        $this->actingAs($workspace->owner);

        $this->put($route, ['category_id' => $category->id, 'position' => 0, 'slug' => 'taken'])->assertSessionHasErrors('slug');
        $this->put($route, ['category_id' => $category->id, 'position' => 0, 'slug' => 'New Address'])->assertStatus(303);
        $this->assertSame('new-address', $draft->fresh()->slug);

        $this->publish($workspace, $draft->fresh());
        $this->put($route, ['category_id' => $category->id, 'position' => 0, 'slug' => 'changed'])->assertSessionHasErrors('slug');
        $this->assertSame('new-address', $draft->fresh()->slug);
        $this->assertSame('taken', $taken->fresh()->slug);

        // The same title in another category still gets its own address.
        $again = $this->draftArticle($workspace, $this->category($workspace, $this->collection($workspace, 'Other')), 'Taken');
        $this->assertSame('taken-2', $again->slug);
    }

    public function test_members_cannot_move_articles_or_change_the_help_center(): void
    {
        $workspace = $this->helpCenter();
        $category = $this->category($workspace, $this->collection($workspace));
        $article = $this->draftArticle($workspace, $category, 'Guide');
        $member = $this->memberOf($workspace);

        $this->actingAs($member)->put(route('docs.articles.place', [$workspace->slug, $article->id]), ['category_id' => $category->id, 'position' => 9])->assertForbidden();
        $this->put(route('docs.settings', $workspace->slug), ['help_slug' => 'mine'])->assertForbidden();
        $this->assertSame([0 + $article->position, 'acme-help'], [$article->fresh()->position, $workspace->fresh()->help_slug]);
    }

    public function test_managers_set_and_clear_the_help_center_address(): void
    {
        $workspace = $this->helpCenter();
        $other = $this->helpCenter('taken-help');
        $this->publishedArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Guide', 'Text');
        $this->actingAs($workspace->owner);

        $this->put(route('docs.settings', $workspace->slug), ['help_slug' => 'Taken Help'])->assertSessionHasErrors('help_slug');
        $this->put(route('docs.settings', $workspace->slug), ['help_slug' => 'Acme Docs', 'help_title' => 'Acme Docs'])->assertStatus(303);
        $this->assertSame('acme-docs', $workspace->fresh()->help_slug);
        auth()->logout();
        $this->get(route('help.article', ['acme-docs', 'guide']))->assertOk()->assertSee('Acme Docs');
        $this->get(route('help.article', ['acme-help', 'guide']))->assertNotFound();

        $this->actingAs($workspace->owner)->put(route('docs.settings', $workspace->slug), ['help_slug' => ''])->assertStatus(303);
        auth()->logout();
        $this->get(route('help.home', 'acme-docs'))->assertNotFound();
        $this->assertSame('taken-help', $other->fresh()->help_slug);
    }

    public function test_a_library_form_error_shows_only_in_the_form_that_was_sent(): void
    {
        $workspace = $this->helpCenter();
        $manager = $this->memberOf($workspace, Role::Manager);
        $this->actingAs($manager)->post(route('docs.collections.store', $workspace->slug), ['title' => 'Installation', 'visibility' => 'public'])->assertStatus(303);
        $collection = DocCollection::query()->sole();
        $this->post(route('docs.categories.store', [$workspace->slug, $collection->id]), ['title' => 'Requirements', 'visibility' => 'public'])->assertStatus(303);
        $category = Category::query()->sole();

        $html = $this->from(route('docs.library', $workspace->slug))->followingRedirects()
            ->put(route('docs.categories.update', [$workspace->slug, $category->id]), ['title' => '', 'visibility' => 'public'])
            ->assertOk()->getContent();

        // The category's own form shows the error and stays open; the other title fields do not.
        $this->assertStringContainsString('id="cat-title-'.$category->id.'-error"', $html);
        $this->assertSame(1, substr_count($html, 'aria-invalid="true"'));
        $this->assertMatchesRegularExpression('/<details class="mt-2"\s+open\s*>\s*<summary[^>]*>Edit category/', $html);
        // Other forms keep their saved values instead of the sent input.
        $this->assertMatchesRegularExpression('/id="col-title-'.$collection->id.'"[^>]*value="Installation"/s', $html);
    }
}
