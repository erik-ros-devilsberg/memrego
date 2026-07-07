<?php

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\EnsureTokenAbility;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Unit tests for the token-ability matching logic in isolation — the middleware
 * is invoked directly with a hand-built request, a non-persisted token, and a
 * `$next` closure. No HTTP kernel, no database.
 *
 * Matching is exact, strict string equality
 * (`in_array($needed, $abilities, true)`), so: `read` never satisfies `write`,
 * matching is case-sensitive, and the only over-broad grant is the literal `*`.
 * These tests hammer the adversarial edges the feature test glosses over.
 *
 * Sibling story 24 covers the same rules wired end-to-end through the real
 * routes/middleware stack; this pins the decision at its source.
 */
class EnsureTokenAbilityTest extends TestCase
{
    /**
     * Build a request whose `{project}` route binding resolves to $project
     * (or is absent when $project is null), and whose authenticated user carries
     * a token with the given abilities (or no token at all when $abilities null).
     *
     * @param  list<string>|null  $abilities
     */
    private function request(?Project $project, ?array $abilities): Request
    {
        $request = Request::create('/x', 'GET');

        $route = new Route(['GET'], '/x/{project}', []);
        $route->bind($request);
        if ($project !== null) {
            $route->setParameter('project', $project);
        }
        $request->setRouteResolver(fn () => $route);

        if ($abilities !== null) {
            $user = new User;
            $user->withAccessToken(new PersonalAccessToken(['abilities' => $abilities]));
            $request->setUserResolver(fn () => $user);
        }

        return $request;
    }

    /**
     * Run the middleware and return the passed-through response, or null if it
     * aborted — recording the abort status for the caller to assert.
     */
    private function pass(Request $request, string $template): bool
    {
        $response = (new EnsureTokenAbility)->handle(
            $request,
            fn () => new Response('ok', 200),
            $template,
        );

        return $response->getStatusCode() === 200 && $response->getContent() === 'ok';
    }

    private function assertAbortsWith(int $status, Request $request, string $template): void
    {
        try {
            (new EnsureTokenAbility)->handle($request, fn () => new Response('ok'), $template);
            $this->fail("expected the middleware to abort with {$status}");
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    public function test_exact_project_scoped_ability_passes(): void
    {
        $request = $this->request(
            new Project(['slug' => 'devilsberg-os']),
            ['project:devilsberg-os:stories:read'],
        );

        $this->assertTrue($this->pass($request, 'project:stories:read'));
    }

    public function test_wildcard_ability_satisfies_any_check(): void
    {
        $request = $this->request(new Project(['slug' => 'devilsberg-os']), ['*']);

        $this->assertTrue($this->pass($request, 'project:sprints:write'));
    }

    public function test_missing_token_aborts_401(): void
    {
        // A user resolver that yields a user with no access token — the request
        // is authenticated but carries no personal access token.
        $request = $this->request(new Project(['slug' => 'devilsberg-os']), abilities: null);
        $request->setUserResolver(fn () => new User); // no withAccessToken()

        $this->assertAbortsWith(401, $request, 'project:stories:read');
    }

    public function test_no_user_at_all_aborts_401(): void
    {
        $request = $this->request(new Project(['slug' => 'devilsberg-os']), abilities: null);

        $this->assertAbortsWith(401, $request, 'project:stories:read');
    }

    public function test_read_grant_does_not_satisfy_a_write_check(): void
    {
        $request = $this->request(
            new Project(['slug' => 'devilsberg-os']),
            ['project:devilsberg-os:stories:read'],
        );

        $this->assertAbortsWith(403, $request, 'project:stories:write');
    }

    public function test_ability_for_a_different_slug_is_refused(): void
    {
        // Token scoped to kopplr-werkt, but the request is on devilsberg-os.
        $request = $this->request(
            new Project(['slug' => 'devilsberg-os']),
            ['project:kopplr-werkt:stories:read'],
        );

        $this->assertAbortsWith(403, $request, 'project:stories:read');
    }

    public function test_wrong_resource_is_refused(): void
    {
        $request = $this->request(
            new Project(['slug' => 'devilsberg-os']),
            ['project:devilsberg-os:sprints:read'],
        );

        $this->assertAbortsWith(403, $request, 'project:stories:read');
    }

    public function test_missing_project_binding_aborts_403(): void
    {
        // No `{project}` bound → the template cannot be resolved to a concrete
        // ability → refused (never silently passed).
        $request = $this->request(null, ['project:devilsberg-os:stories:read']);

        $this->assertAbortsWith(403, $request, 'project:stories:read');
    }

    public function test_matching_is_case_sensitive(): void
    {
        $request = $this->request(
            new Project(['slug' => 'devilsberg-os']),
            ['project:devilsberg-os:stories:READ'],
        );

        $this->assertAbortsWith(403, $request, 'project:stories:read');
    }

    public function test_non_project_template_matches_literally(): void
    {
        // A template without the `project:` prefix (e.g. `whoami`) is used as-is,
        // with no slug interpolation.
        $request = $this->request(null, ['whoami']);

        $this->assertTrue($this->pass($request, 'whoami'));
    }

    public function test_non_project_template_without_the_matching_grant_is_refused(): void
    {
        $request = $this->request(null, ['something-else']);

        $this->assertAbortsWith(403, $request, 'whoami');
    }

    public function test_empty_ability_list_is_refused(): void
    {
        $request = $this->request(new Project(['slug' => 'devilsberg-os']), []);

        $this->assertAbortsWith(403, $request, 'project:stories:read');
    }
}
