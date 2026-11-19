<?php

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\EnsureProjectScope;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Unit tests for the project-scope gate in isolation — the middleware is invoked
 * directly with a hand-built request, a non-persisted token, and a `$next`
 * closure. No HTTP kernel, no database.
 *
 * A token carries plain `project:<id>` scopes. The gate admits the request iff
 * the URL's {project} id is named in the token; there is no wildcard, and a
 * slug scope grants nothing.
 */
class EnsureProjectScopeTest extends TestCase
{
    /** @param  list<string>|null  $abilities */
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

    private function project(int $id, string $slug): Project
    {
        $project = new Project(['slug' => $slug]);
        $project->id = $id;

        return $project;
    }

    private function pass(Request $request): bool
    {
        $response = (new EnsureProjectScope)->handle($request, fn () => new Response('ok', 200));

        return $response->getStatusCode() === 200 && $response->getContent() === 'ok';
    }

    private function assertAbortsWith(int $status, Request $request): void
    {
        try {
            (new EnsureProjectScope)->handle($request, fn () => new Response('ok'));
            $this->fail("expected the middleware to abort with {$status}");
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    public function test_project_in_scope_passes(): void
    {
        $request = $this->request($this->project(1, 'devilsberg-os'), ['project:1']);

        $this->assertTrue($this->pass($request));
    }

    public function test_one_of_several_scopes_passes(): void
    {
        $request = $this->request(
            $this->project(3, 'beta'),
            ['project:2', 'project:3', 'project:4'],
        );

        $this->assertTrue($this->pass($request));
    }

    public function test_project_out_of_scope_is_refused(): void
    {
        $request = $this->request($this->project(1, 'devilsberg-os'), ['project:5']);

        $this->assertAbortsWith(403, $request);
    }

    public function test_wildcard_is_not_special_and_is_refused(): void
    {
        // Wildcards are abolished — `*` is not a project scope.
        $request = $this->request($this->project(1, 'devilsberg-os'), ['*']);

        $this->assertAbortsWith(403, $request);
    }

    public function test_old_resource_action_ability_no_longer_grants_access(): void
    {
        $request = $this->request(
            $this->project(1, 'devilsberg-os'),
            ['project:1:stories:read'],
        );

        $this->assertAbortsWith(403, $request);
    }

    public function test_a_slug_scope_no_longer_grants_access(): void
    {
        $request = $this->request($this->project(1, 'devilsberg-os'), ['project:devilsberg-os']);

        $this->assertAbortsWith(403, $request);
    }

    public function test_missing_token_aborts_401(): void
    {
        $request = $this->request($this->project(1, 'devilsberg-os'), abilities: null);
        $request->setUserResolver(fn () => new User); // authenticated, but carries no token

        $this->assertAbortsWith(401, $request);
    }

    public function test_no_user_at_all_aborts_401(): void
    {
        $request = $this->request($this->project(1, 'devilsberg-os'), abilities: null);

        $this->assertAbortsWith(401, $request);
    }

    public function test_missing_project_binding_aborts_403(): void
    {
        $request = $this->request(null, ['project:1']);

        $this->assertAbortsWith(403, $request);
    }

    public function test_empty_scope_list_is_refused(): void
    {
        $request = $this->request($this->project(1, 'devilsberg-os'), []);

        $this->assertAbortsWith(403, $request);
    }
}
