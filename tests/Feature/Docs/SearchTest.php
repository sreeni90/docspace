<?php

namespace Tests\Feature\Docs;

use App\Models\SearchMiss;
use App\Support\Docs\HelpCenter;
use App\Support\Docs\HelpContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDocs;
use Tests\TestCase;

/** A05-04: scoped, database-backed search over published revisions (A05-T01). */
class SearchTest extends TestCase
{
    use BuildsDocs, RefreshDatabase;

    /** A05-T01 */
    public function test_a_phrase_that_exists_only_in_a_draft_is_never_found(): void
    {
        $workspace = $this->helpCenter();
        $category = $this->category($workspace, $this->collection($workspace));
        $article = $this->publishedArticle($workspace, $category, 'Install', 'Run the installer.');
        $this->editDraft($article, 'Install', 'Run the installer. Use the internal bypass zebrafinch.');
        $this->draftArticle($workspace, $category, 'Zebrafinch secrets', 'zebrafinch everywhere');

        $response = $this->get(route('help.search', ['acme-help', 'q' => 'zebrafinch']))->assertOk();
        $response->assertSee('No published article matches your search.')->assertDontSee('Zebrafinch secrets');
        $this->assertStringNotContainsStringIgnoringCase('zebrafinch</', $response->getContent());
        $this->assertSame(0, substr_count(strtolower(strip_tags($response->getContent())), 'internal bypass'));

        // The live text is still found, and its snippet comes from the published revision only.
        $this->get(route('help.search', ['acme-help', 'q' => 'installer']))->assertOk()->assertSee('Run the installer.')->assertDontSee('zebrafinch');

        // After publication the phrase appears.
        $this->publish($workspace, $article->fresh());
        $this->get(route('help.search', ['acme-help', 'q' => 'zebrafinch']))->assertSee('internal bypass zebrafinch');
    }

    /** A05-04 completion condition */
    public function test_published_title_matches_come_before_body_matches(): void
    {
        $workspace = $this->helpCenter();
        $category = $this->category($workspace, $this->collection($workspace));
        $this->publishedArticle($workspace, $category, 'Getting started', 'Before you start, configure backups.');
        $this->publishedArticle($workspace, $category, 'All about restores', 'Restore from your backups folder.');
        $this->publishedArticle($workspace, $category, 'Backups', 'How copies are made.');
        $this->publishedArticle($workspace, $category, 'Unrelated', 'Nothing here.');

        $results = app(HelpCenter::class)->search(HelpContext::visitor($workspace), 'backups');
        $this->assertSame(['Backups', 'All about restores', 'Getting started'], $results->getCollection()->pluck('title')->all());
        $this->assertSame([true, false, false], $results->getCollection()->pluck('title_match')->all());

        $this->get(route('help.search', ['acme-help', 'q' => 'backups']))->assertOk()->assertSeeInOrder(['Backups', 'All about restores', 'Getting started'])->assertSee('3 results');
    }

    public function test_search_is_scoped_to_the_selected_help_center(): void
    {
        $mine = $this->helpCenter('mine');
        $theirs = $this->helpCenter('theirs');
        $this->publishedArticle($mine, $this->category($mine, $this->collection($mine)), 'Our guide', 'Shared word lighthouse');
        $this->publishedArticle($theirs, $this->category($theirs, $this->collection($theirs)), 'Their guide', 'Shared word lighthouse');

        $this->get(route('help.search', ['mine', 'q' => 'lighthouse']))->assertSee('Our guide')->assertDontSee('Their guide')->assertSee('1 result');
        $this->get(route('help.search', ['theirs', 'q' => 'lighthouse']))->assertSee('Their guide')->assertDontSee('Our guide');
        $this->get(route('help.article', ['mine', 'their-guide']))->assertNotFound();
    }

    public function test_like_wildcards_match_only_themselves(): void
    {
        $workspace = $this->helpCenter();
        $category = $this->category($workspace, $this->collection($workspace));
        $this->publishedArticle($workspace, $category, 'Discounts', 'Save 50% today');
        $this->publishedArticle($workspace, $category, 'Other', 'Nothing about money');

        $this->get(route('help.search', ['acme-help', 'q' => '50%']))->assertSee('Discounts')->assertDontSee('Nothing about money')->assertSee('1 result');
        $this->get(route('help.search', ['acme-help', 'q' => '%%']))->assertSee('No published article matches');
        $this->get(route('help.search', ['acme-help', 'q' => '5_']))->assertSee('No published article matches');
    }

    public function test_long_queries_are_limited_results_paginate_and_empty_states_link_to_categories(): void
    {
        $workspace = $this->helpCenter();
        $category = $this->category($workspace, $this->collection($workspace));
        foreach (range(1, 12) as $i) {
            $this->publishedArticle($workspace, $category, "Guide $i", 'common words');
        }

        $this->get(route('help.search', ['acme-help', 'q' => 'common']))->assertSee('12 results')->assertSee('page=2', false);
        $this->get(route('help.search', ['acme-help', 'q' => 'common', 'page' => 2]))->assertOk()->assertSee('Guide 9');
        $this->get(route('help.search', ['acme-help', 'q' => str_repeat('a', 201)]))->assertSessionHasErrors('q');
        $this->get(route('help.search', ['acme-help', 'q' => 'x']))->assertOk()->assertSee('Type at least two characters')->assertSee(route('help.home', 'acme-help'));
        $this->get(route('help.search', ['acme-help', 'q' => 'nothing-matches']))->assertOk()->assertSee('Browse all categories');
    }

    public function test_no_result_queries_are_stored_only_after_masking_personal_details(): void
    {
        $workspace = $this->helpCenter();
        $this->publishedArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install', 'Text');

        $this->get(route('help.search', ['acme-help', 'q' => 'refund for jane@example.com order 99812']));
        $this->get(route('help.search', ['acme-help', 'q' => 'Refund for bob@example.org order 12345']));
        $this->get(route('help.search', ['acme-help', 'q' => 'install']));

        $miss = SearchMiss::query()->sole();
        $this->assertSame(['refund for [email] order [number]', 2], [$miss->query, $miss->count]);

        $this->actingAs($workspace->owner)->get(route('docs.feedback', $workspace->slug))->assertOk()->assertSee('refund for [email] order [number]')->assertDontSee('jane@example.com');
    }

    public function test_search_is_rate_limited(): void
    {
        $workspace = $this->helpCenter();
        foreach (range(1, 30) as $i) {
            $this->get(route('help.search', ['acme-help', 'q' => 'abc']))->assertOk();
        }
        $this->get(route('help.search', ['acme-help', 'q' => 'abc']))->assertStatus(429);
    }
}
