<?php

namespace Tests\Feature\Docs;

use App\Enums\Role;
use App\Models\ArticleFeedback;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsDocs;
use Tests\TestCase;

/** A05-05: lightweight votes, tied to the revision the visitor read. */
class FeedbackTest extends TestCase
{
    use BuildsDocs, RefreshDatabase;

    public function test_a_vote_counts_against_the_revision_the_visitor_read(): void
    {
        $workspace = $this->helpCenter();
        $article = $this->publishedArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install', 'Text');
        $readRevision = $article->published_revision_id;

        $this->get(route('help.article', ['acme-help', $article->slug]))->assertSee('name="revision_id" value="'.$readRevision.'"', false);
        $this->post(route('help.vote', ['acme-help', $article->slug]), ['revision_id' => $readRevision, 'helpful' => 1])
            ->assertStatus(303)->assertSessionHas('help_status', 'Thanks for your feedback.');

        $bucket = ArticleFeedback::query()->sole();
        $this->assertSame([$article->id, $readRevision, now('UTC')->toDateString(), true, 1], [$bucket->article_id, $bucket->revision_id, $bucket->day_utc->toDateString(), $bucket->helpful, $bucket->count]);
        $this->get(route('help.article', ['acme-help', $article->slug]))->assertSee('your answer is recorded');
    }

    /** S-T05: repeating the same public request records no second vote. */
    public function test_repeating_a_vote_in_the_same_session_changes_nothing(): void
    {
        $workspace = $this->helpCenter();
        $article = $this->publishedArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install', 'Text');
        $vote = fn ($helpful) => $this->post(route('help.vote', ['acme-help', $article->slug]), ['revision_id' => $article->published_revision_id, 'helpful' => $helpful]);

        $vote(1)->assertStatus(303);
        $vote(1)->assertStatus(303);
        $vote(0)->assertStatus(303);

        $this->assertSame(1, (int) ArticleFeedback::query()->sum('count'));
        $this->assertSame(1, ArticleFeedback::query()->count());
    }

    public function test_separate_visitors_add_to_the_same_daily_bucket_and_a_new_day_starts_a_new_one(): void
    {
        $workspace = $this->helpCenter();
        $article = $this->publishedArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install', 'Text');
        $route = route('help.vote', ['acme-help', $article->slug]);
        $data = ['revision_id' => $article->published_revision_id, 'helpful' => 0];

        $this->post($route, $data)->assertStatus(303);
        $this->flushSession();
        $this->post($route, $data)->assertStatus(303);
        Carbon::setTestNow(now('UTC')->addDay());
        $this->flushSession();
        $this->post($route, $data)->assertStatus(303);
        Carbon::setTestNow();

        $this->assertSame([2, 1], ArticleFeedback::query()->orderBy('day_utc')->pluck('count')->all());
    }

    public function test_votes_for_a_revision_that_is_no_longer_live_or_for_hidden_articles_are_refused(): void
    {
        $workspace = $this->helpCenter();
        $category = $this->category($workspace, $this->collection($workspace));
        $article = $this->publishedArticle($workspace, $category, 'Install', 'Version one');
        $oldRevision = $article->published_revision_id;
        $this->publish($workspace, $this->editDraft($article, 'Install', 'Version two'));

        $this->post(route('help.vote', ['acme-help', $article->slug]), ['revision_id' => $oldRevision, 'helpful' => 1])
            ->assertStatus(303)->assertSessionHas('help_status', 'This guide was updated while you were reading. Please read the new version before voting.');
        $draft = $this->draftArticle($workspace, $category, 'Hidden', 'Draft');
        $this->post(route('help.vote', ['acme-help', $draft->slug]), ['revision_id' => $draft->draft_revision_id, 'helpful' => 1])->assertNotFound();
        $this->post(route('help.vote', ['acme-help', $article->slug]), ['revision_id' => $oldRevision, 'helpful' => 'maybe'])->assertSessionHasErrors('helpful');

        $this->assertSame(0, ArticleFeedback::query()->count());
    }

    public function test_voting_is_rate_limited(): void
    {
        $workspace = $this->helpCenter();
        $article = $this->publishedArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install', 'Text');
        foreach (range(1, 10) as $i) {
            $this->post(route('help.vote', ['acme-help', $article->slug]), ['revision_id' => $article->published_revision_id, 'helpful' => 1])->assertStatus(303);
        }
        $this->post(route('help.vote', ['acme-help', $article->slug]), ['revision_id' => $article->published_revision_id, 'helpful' => 1])->assertStatus(429);
    }

    public function test_managers_see_daily_totals_and_low_rated_versions_and_members_cannot(): void
    {
        $workspace = $this->helpCenter();
        $category = $this->category($workspace, $this->collection($workspace));
        $poor = $this->publishedArticle($workspace, $category, 'Confusing guide', 'Text');
        $good = $this->publishedArticle($workspace, $category, 'Clear guide', 'Text');
        $today = now('UTC')->toDateString();
        foreach ([[$poor, true, 1], [$poor, false, 3], [$good, true, 5]] as [$article, $helpful, $count]) {
            ArticleFeedback::query()->create(['workspace_id' => $workspace->id, 'article_id' => $article->id, 'revision_id' => $article->published_revision_id, 'day_utc' => $today, 'helpful' => $helpful, 'count' => $count]);
        }

        $this->actingAs($this->memberOf($workspace))->get(route('docs.feedback', $workspace->slug))->assertForbidden();
        $this->actingAs($this->memberOf($workspace, Role::Manager))->get(route('docs.feedback', $workspace->slug))->assertOk()
            ->assertSee($today)->assertSeeInOrder([$today, '6', '3'])
            ->assertSee('Confusing guide (v2)')->assertSee('1 of 4 helpful')->assertDontSee('Clear guide');
    }
}
