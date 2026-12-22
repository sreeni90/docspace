<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Docs\MarkdownRenderer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * DocSpace abilities. Writers are members; managers control publishing,
 * navigation, the help center address and feedback. Each check reloads the
 * membership, so a removed writer loses access on the next request.
 */
class DocSpaceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(MarkdownRenderer::class);
    }

    public function boot(): void
    {
        $atLeast = fn (Role $role) => fn (User $user, Workspace $workspace) => $workspace->roleOf($user)?->atLeast($role) ?? false;

        Gate::define('docs.write', $atLeast(Role::Member));
        Gate::define('docs.publish', $atLeast(Role::Manager));
        Gate::define('docs.library', $atLeast(Role::Manager));
        Gate::define('docs.feedback', $atLeast(Role::Manager));

        RateLimiter::for('help-search', fn (Request $request) => Limit::perMinute(30)->by('help-search|'.$request->ip()));
        RateLimiter::for('help-vote', fn (Request $request) => [
            Limit::perMinute(10)->by('help-vote|'.$request->ip()),
            Limit::perDay(200)->by('help-vote-day|'.$request->ip()),
        ]);
    }
}
