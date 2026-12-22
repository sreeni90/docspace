<?php

namespace Tests\Feature\Docs;

use App\Actions\Workspaces\RevokeMembership;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\ArticleRevision;
use App\Models\Category;
use App\Models\DocCollection;
use App\Models\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDocs;
use Tests\TestCase;

/** S-T02, S-T03 and S-T04 for the DocSpace routes. */
class DocsIsolationTest extends TestCase
{
    use BuildsDocs, RefreshDatabase;

    /** S-T02 */
    public function test_replayed_requests_against_another_workspace_return_404_and_change_nothing(): void
    {
        $mine = $this->helpCenter('mine', ['slug' => 'acme']);
        $theirs = $this->helpCenter('theirs', ['slug' => 'acme-2']);
        $myCategory = $this->category($mine, $this->collection($mine));
        $collection = $this->collection($theirs, 'Their collection');
        $category = $this->category($theirs, $collection, 'Their category');
        $article = $this->publishedArticle($theirs, $category, 'Their article', 'Their text');
        $me = $this->memberOf($mine, Role::Manager);

        $before = [
            'revisions' => ArticleRevision::query()->count(),
            'article' => $article->fresh()->only(['state', 'category_id', 'position', 'slug', 'published_revision_id']),
            'collection' => $collection->fresh()->only(['title', 'archived_at', 'visibility']),
            'category' => $category->fresh()->only(['title', 'visibility']),
            'logs' => ActivityLog::query()->where('workspace_id', $theirs->id)->count(),
            'help' => $theirs->fresh()->only(['help_slug', 'help_cache_version']),
        ];

        $this->actingAs($me);
        foreach ([$theirs->slug, $mine->slug] as $ws) {
            $this->get(route('docs.articles.edit', [$ws, $article->id]))->assertNotFound();
            $this->put(route('docs.articles.draft', [$ws, $article->id]), ['base_version' => 2, 'title' => 'Hacked', 'markdown' => 'Hacked'])->assertNotFound();
            $this->post(route('docs.articles.preview', [$ws, $article->id]), ['base_version' => 2, 'title' => 'x'])->assertNotFound();
            $this->post(route('docs.articles.publish', [$ws, $article->id]), ['revision_id' => $article->published_revision_id])->assertNotFound();
            $this->post(route('docs.articles.archive', [$ws, $article->id]), ['archived' => 1])->assertNotFound();
            $this->put(route('docs.articles.place', [$ws, $article->id]), ['category_id' => $myCategory->id, 'position' => 1])->assertNotFound();
            $this->put(route('docs.collections.update', [$ws, $collection->id]), ['title' => 'Hacked', 'visibility' => 'private'])->assertNotFound();
            $this->post(route('docs.collections.archive', [$ws, $collection->id]), ['archived' => 1])->assertNotFound();
            $this->post(route('docs.categories.store', [$ws, $collection->id]), ['title' => 'Hacked', 'visibility' => 'public'])->assertNotFound();
            $this->put(route('docs.categories.update', [$ws, $category->id]), ['title' => 'Hacked', 'visibility' => 'private'])->assertNotFound();
        }
        $this->get(route('docs.library', $theirs->slug))->assertNotFound();
        $this->get(route('docs.feedback', $theirs->slug))->assertNotFound();
        $this->put(route('docs.settings', $theirs->slug), ['help_slug' => 'stolen'])->assertNotFound();

        // My own article cannot be moved into their category, and I cannot write into it.
        $mineArticle = $this->draftArticle($mine, $myCategory, 'Mine', 'Mine');
        $this->put(route('docs.articles.place', [$mine->slug, $mineArticle->id]), ['category_id' => $category->id, 'position' => 1])->assertSessionHasErrors('category_id');
        $this->post(route('docs.articles.store', $mine->slug), ['category_id' => $category->id, 'title' => 'Sneaky'])->assertSessionHasErrorsIn('newArticle', 'category_id');
        $this->assertSame($myCategory->id, $mineArticle->fresh()->category_id);
        $this->assertSame(0, Article::query()->where('category_id', $category->id)->whereKeyNot($article->id)->count());

        $this->assertSame($before, [
            'revisions' => ArticleRevision::query()->count() - 2, // the two revisions of my own new article
            'article' => $article->fresh()->only(['state', 'category_id', 'position', 'slug', 'published_revision_id']),
            'collection' => $collection->fresh()->only(['title', 'archived_at', 'visibility']),
            'category' => $category->fresh()->only(['title', 'visibility']),
            'logs' => ActivityLog::query()->where('workspace_id', $theirs->id)->count(),
            'help' => $theirs->fresh()->only(['help_slug', 'help_cache_version']),
        ]);
        $this->assertSame(1, Category::query()->where('collection_id', $collection->id)->count());
    }

    /** S-T03: a writer removed while the editor is open loses access on the next action. */
    public function test_a_removed_writer_loses_access_on_the_next_request(): void
    {
        $workspace = $this->helpCenter();
        $article = $this->draftArticle($workspace, $this->category($workspace, $this->collection($workspace)), 'Install', 'Text');
        $writer = $this->memberOf($workspace);

        $this->actingAs($writer)->get(route('docs.articles.edit', [$workspace->slug, $article->id]))->assertOk();

        $membership = Membership::query()->where('workspace_id', $workspace->id)->where('user_id', $writer->id)->sole();
        app(RevokeMembership::class)->handle($workspace->owner, $workspace, $membership->id);

        $this->put(route('docs.articles.draft', [$workspace->slug, $article->id]), ['base_version' => 2, 'title' => 'Late', 'markdown' => 'Late edit'])->assertNotFound();
        $this->get(route('docs.library', $workspace->slug))->assertNotFound();
        $this->assertSame(2, $article->fresh()->latestVersion());
    }

    /** S-T04: hidden fields cannot change state, pointers, authorship or ownership. */
    public function test_extra_fields_are_ignored(): void
    {
        $workspace = $this->helpCenter();
        $other = $this->helpCenter('other');
        $category = $this->category($workspace, $this->collection($workspace));
        $article = $this->draftArticle($workspace, $category, 'Install', 'Text');
        $writer = $this->memberOf($workspace);

        $this->actingAs($writer)->put(route('docs.articles.draft', [$workspace->slug, $article->id]), [
            'base_version' => 2, 'title' => 'Install', 'markdown' => 'New',
            'state' => 'published', 'published_revision_id' => $article->draft_revision_id, 'author_id' => $workspace->owner_user_id,
            'workspace_id' => $other->id, 'version' => 99, 'safe_html' => '<script>x</script>', 'role' => 'manager',
        ])->assertStatus(303);

        $article->refresh();
        $this->assertSame([Article::DRAFT, null, $workspace->id], [$article->state, $article->published_revision_id, $article->workspace_id]);
        $this->assertSame([3, $writer->id], [$article->draftRevision->version, $article->draftRevision->author_id]);
        $this->assertStringNotContainsString('<script>', $article->draftRevision->safe_html);
        $this->assertSame(Role::Member->value, Membership::query()->where('user_id', $writer->id)->value('role'));

        $this->actingAs($workspace->owner)->post(route('docs.collections.store', $workspace->slug), [
            'title' => 'New', 'visibility' => 'public', 'workspace_id' => $other->id, 'archived_at' => now()->toDateTimeString(),
        ])->assertStatus(303);
        $created = DocCollection::query()->where('title', 'New')->sole();
        $this->assertSame([$workspace->id, null], [$created->workspace_id, $created->archived_at]);

        $this->put(route('docs.settings', $workspace->slug), ['help_slug' => 'acme-help', 'help_cache_version' => 1])->assertStatus(303);
        $this->assertGreaterThan(1, $workspace->fresh()->help_cache_version);
    }
}
