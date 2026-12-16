<?php

namespace App\Providers;

use App\Models\Project;
use App\Policies\AgentTokenPolicy;
use App\Support\ProductionSafety;
use App\Support\TokenScope;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Production refuses to start with debug on or non-secure cookies.
        ProductionSafety::check();

        // The one password policy: every place that sets a password uses
        // Password::default(). A minimum length and nothing else; no external
        // checks.
        Password::defaults(fn () => Password::min(8));

        // Sanctum's model is not in App\Models, so its policy is not discovered.
        Gate::policy(PersonalAccessToken::class, AgentTokenPolicy::class);

        // The agent API, per token and project: a runaway agent is stopped
        // without touching its human's other tokens or this token's other
        // projects. Calls without a project the token is on (whoami, a made-up
        // slug) share the token's own budget, so a slug cannot buy a fresh one.
        RateLimiter::for('agent', function (Request $request) {
            $token = $request->user()?->currentAccessToken();
            if (! $token instanceof PersonalAccessToken) {
                return Limit::perMinute((int) config('sanctum.agent_rate_limit'))->by('ip:'.$request->ip());
            }

            $key = 'token:'.$token->id;
            $project = $request->route('project');
            if (is_string($project)) {
                // Throttling runs before the route's bindings.
                $project = Project::where('slug', $project)->first();
            }
            if ($project instanceof Project && TokenScope::covers($token, $project)) {
                $key .= ':project:'.$project->id;
            }

            return Limit::perMinute((int) config('sanctum.agent_rate_limit'))->by($key);
        });

        // The human API, per user (per IP while signed out): one user's runaway
        // tab does not slow anyone else.
        RateLimiter::for('api', function (Request $request) {
            $key = $request->user() ? 'user:'.$request->user()->getAuthIdentifier() : 'ip:'.$request->ip();

            return Limit::perMinute((int) config('limits.api_per_minute'))->by($key);
        });

        // Mail sent on request (reset links, invites): per sender and per target
        // address, so neither a flood from one place nor many senders aiming at
        // one inbox gets through.
        RateLimiter::for('mail', function (Request $request) {
            $sender = $request->user() ? 'user:'.$request->user()->getAuthIdentifier() : 'ip:'.$request->ip();
            $address = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perHour((int) config('limits.mail_per_sender_per_hour'))->by('sender:'.$sender),
                Limit::perHour((int) config('limits.mail_per_address_per_hour'))->by('address:'.$address),
            ];
        });

        // Image uploads, per user: one budget whether the upload comes through
        // the dashboard or one of the user's agent tokens. Every upload route is
        // behind auth, so the IP fallback is only a guard.
        RateLimiter::for('uploads', function (Request $request) {
            $key = $request->user() ? 'user:'.$request->user()->getAuthIdentifier() : 'ip:'.$request->ip();

            return Limit::perHour((int) config('limits.uploads_per_hour'))->by($key);
        });
    }
}
