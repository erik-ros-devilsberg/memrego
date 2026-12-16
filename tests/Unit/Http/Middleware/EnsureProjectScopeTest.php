<?php

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\EnsureProjectScope;
use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Unit tests for the project-scope gate in isolation — the middleware is invoked
 * directly with a hand-built request and a `$next` closure. No HTTP kernel.
 *
 * The gate admits the request iff the URL's {project} is one of the token's
 * projects; there is no wildcard, and the token's abilities grant nothing.
 */
class EnsureProjectScopeTest extends TestCase
{
    use RefreshDatabase;

    /** @param  list<Project>|null  $scope */
    private function request(?Project $project, ?array $scope): Request
    {
        $request = Request::create('/x', 'GET');

        $route = new Route(['GET'], '/x/{project}', []);
        $route->bind($request);
        if ($project !== null) {
            $route->setParameter('project', $project);
        }
        $request->setRouteResolver(fn () => $route);

        if ($scope !== null) {
            $user = User::factory()->create();
            $user->withAccessToken(AgentToken::mint($user, 'agent', $scope)->accessToken);
            $request->setUserResolver(fn () => $user);
        }

        return $request;
    }

    private function project(string $slug): Project
    {
        return Project::factory()->create(['slug' => $slug]);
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
        $project = $this->project('devilsberg-os');
        $request = $this->request($project, [$project]);

        $this->assertTrue($this->pass($request));
    }

    public function test_one_of_several_scopes_passes(): void
    {
        $project = $this->project('beta');
        $request = $this->request($project, [$this->project('alpha'), $project, $this->project('gamma')]);

        $this->assertTrue($this->pass($request));
    }

    public function test_project_out_of_scope_is_refused(): void
    {
        $request = $this->request($this->project('devilsberg-os'), [$this->project('other')]);

        $this->assertAbortsWith(403, $request);
    }

    public function test_abilities_grant_nothing(): void
    {
        // Only the token's project rows count: no wildcard, no old-style scope.
        $project = $this->project('devilsberg-os');
        $request = $this->request($project, []);
        $request->user()->currentAccessToken()->forceFill(['abilities' => ['*', 'project:'.$project->id, 'project:devilsberg-os']])->save();

        $this->assertAbortsWith(403, $request);
    }

    public function test_missing_token_aborts_401(): void
    {
        $request = $this->request($this->project('devilsberg-os'), scope: null);
        $request->setUserResolver(fn () => new User); // authenticated, but carries no token

        $this->assertAbortsWith(401, $request);
    }

    public function test_no_user_at_all_aborts_401(): void
    {
        $request = $this->request($this->project('devilsberg-os'), scope: null);

        $this->assertAbortsWith(401, $request);
    }

    public function test_missing_project_binding_aborts_403(): void
    {
        $request = $this->request(null, [$this->project('devilsberg-os')]);

        $this->assertAbortsWith(403, $request);
    }

    public function test_empty_scope_list_is_refused(): void
    {
        $request = $this->request($this->project('devilsberg-os'), []);

        $this->assertAbortsWith(403, $request);
    }
}
