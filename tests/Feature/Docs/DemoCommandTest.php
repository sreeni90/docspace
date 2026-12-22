<?php

namespace Tests\Feature\Docs;

use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The handbook demo script, end to end. */
class DemoCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_script(): void
    {
        $workspace = Workspace::factory()->create(['slug' => 'acme']);

        $this->artisan('docspace:demo', ['workspace' => 'acme', '--help-slug' => 'acme-help'])->assertSuccessful();
        $this->artisan('docspace:demo', ['workspace' => 'acme'])->assertFailed();

        $this->get('/help/acme-help')->assertOk()->assertSeeInOrder(['Installation', 'Install on shared hosting', 'Upgrade to a new version', 'Billing']);
        $this->get('/help/acme-help/a/install-on-shared-hosting')->assertOk()->assertSee('href="#requirements"', false)->assertSee('href="#setup"', false);
        $this->get('/help/acme-help/search?q=draft+note')->assertOk()->assertSee('No published article matches');

        $article = $workspace->articles()->where('slug', 'install-on-shared-hosting')->firstOrFail();
        $this->actingAs($workspace->owner)->post(route('docs.articles.publish', [$workspace->slug, $article->id]), ['revision_id' => $article->draft_revision_id])->assertStatus(303);
        auth()->logout();

        $this->get('/help/acme-help/search?q=draft+note')->assertOk()->assertSee('Install on shared hosting');
        $this->post('/help/acme-help/a/install-on-shared-hosting/vote', ['revision_id' => $article->fresh()->published_revision_id, 'helpful' => 1])->assertStatus(303);
        $this->assertSame(1, (int) $article->feedback()->sum('count'));
    }
}
