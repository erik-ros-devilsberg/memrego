<?php

namespace Tests\Feature\Access;

use App\Models\Project;
use App\Models\SubmissionImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The seams between projects, swept over every project route: a member or a
 * token of project A never reaches project B; an item of one project never
 * binds under another, even for someone on both; a hostile slug never reaches
 * an endpoint; and every answer on the way carries the hardening headers.
 * Each request runs in its own rolled-back transaction.
 */
class CrossProjectAccessTest extends TestCase
{
    use AccessFixture;
    use RefreshDatabase;

    /**
     * Slugs that try to step out of their segment: traversal, encoded
     * separators, a smuggled query, double encoding. (A different case of a
     * real slug finds that same item: the database compares case-insensitively.)
     */
    private const HOSTILE = ['..%2F..%2Fusers', '%2e%2e', '..', 'alpha%2Fstories', 'alpha%3Fall%3D1', '%252e%252e%252f', 'alpha%23x'];

    private User $ownerOfA;

    private string $tokenOfA;

    private User $onBoth;

    private string $tokenOnBoth;

    /** @var array<string, int|string> */
    private array $a;

    /** @var array<string, int|string> */
    private array $b;

    /** @var list<string> */
    private array $broken = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake(config('filesystems.request_images.disk'));
        $this->withoutMiddleware(ThrottleRequests::class);

        $alpha = Project::factory()->create(['slug' => 'alpha']);
        $beta = Project::factory()->create(['slug' => 'beta']);
        $this->ownerOfA = $this->member($alpha, 'product-owner');
        $this->tokenOfA = $this->ownerOfA->createToken('agent', ["project:{$alpha->id}"])->plainTextToken;
        $this->onBoth = $this->member($alpha, 'product-owner');
        $beta->users()->attach($this->onBoth->id, ['role' => 'product-owner']);
        $this->tokenOnBoth = $this->onBoth->createToken('agent', ["project:{$alpha->id}", "project:{$beta->id}"])->plainTextToken;

        $this->a = $this->stock($alpha, $this->member($alpha, 'developer'), $this->member($alpha, 'stakeholder'));
        $this->b = $this->stock($beta, $this->member($beta, 'developer'), $this->member($beta, 'stakeholder'));
    }

    public function test_a_member_or_token_of_one_project_never_reaches_another(): void
    {
        foreach ($this->projectRoutes() as [$method, $uri, $agent]) {
            $response = $agent
                ? $this->send('token', $this->tokenOfA, $method, $this->urlWith($uri, $this->b))
                : $this->send('session', $this->ownerOfA, $method, $this->urlWith($uri, $this->b));
            // The token's scope refuses (403) or the project is hidden (404): never reached.
            $this->expect($response, $agent ? [403, 404] : [404], "{$method} {$uri} (project B, as A's ".($agent ? 'token' : 'owner').')');
        }

        $this->assertSame([], $this->broken);
    }

    public function test_an_item_of_one_project_never_binds_under_another_even_for_someone_on_both(): void
    {
        foreach ($this->projectRoutes() as [$method, $uri, $agent]) {
            if (! preg_match('/\{(?!project)\w+/', $uri) || str_contains($uri, '{user}') || str_contains($uri, '{token}')) {
                continue; // nothing of the project's own in the URL but the project
            }
            // Project A in the URL, B's items under it.
            $url = $this->urlWith($uri, ['project' => $this->a['project']] + $this->b);
            $response = $agent
                ? $this->send('token', $this->tokenOnBoth, $method, $url)
                : $this->send('session', $this->onBoth, $method, $url);
            $this->expect($response, [404], "{$method} {$uri} (B's items under A, for someone on both)");
        }

        $this->assertSame([], $this->broken);
    }

    public function test_a_hostile_slug_never_reaches_an_endpoint(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        foreach ($this->projectRoutes() as [$method, $uri, $agent]) {
            foreach (['project', 'story', 'sprint'] as $slugged) {
                if (! str_contains($uri, '{'.$slugged)) {
                    continue;
                }
                foreach (self::HOSTILE as $hostile) {
                    $url = $this->urlWith($uri, [$slugged => $hostile] + $this->a);
                    $response = $agent
                        ? $this->send('token', $this->tokenOnBoth, $method, $url)
                        : $this->send('session', $admin, $method, $url);
                    $this->expect($response, [403, 404], "{$method} {$uri} with {$slugged} \"{$hostile}\"");
                }
            }
        }

        $this->assertSame([], $this->broken);
    }

    private function member(Project $project, string $role): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    /**
     * Every route under a project: method, uri, and whether it is the agent's.
     *
     * @return list<array{0: string, 1: string, 2: bool}>
     */
    private function projectRoutes(): array
    {
        $routes = [];
        foreach (self::keysOf(RouteFacade::getRoutes()->getRoutes()) as $key) {
            [$method, $uri] = explode(' ', $key, 2);
            if (str_contains($uri, '{project')) {
                $routes[] = [$method, $uri, str_starts_with($uri, 'api/agent/')];
            }
        }

        return $routes;
    }

    /**
     * @return TestResponse<Response>
     */
    private function send(string $surface, User|string $who, string $method, string $url): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        SubmissionImage::disk()->put(self::IMAGE, 'webp');
        DB::beginTransaction();
        try {
            $request = $surface === 'session' && $who instanceof User
                ? $this->actingAs($who)
                : $this->withHeader('Authorization', 'Bearer '.$who);

            return $request->json($method, $url);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * Note a wrong answer, or a missing hardening header, instead of stopping:
     * the test reports every one at once.
     *
     * @param  TestResponse<Response>  $response
     * @param  list<int>  $allowed
     */
    private function expect(TestResponse $response, array $allowed, string $what): void
    {
        $status = $response->getStatusCode();
        if (! in_array($status, $allowed, true)) {
            $this->broken[] = "{$what}: {$status}, expected ".implode(' or ', $allowed);
        }
        foreach (['X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY'] as $header => $value) {
            if ($response->headers->get($header) !== $value) {
                $this->broken[] = "{$what}: no {$header}: {$value}";
            }
        }
        if (! $response->headers->has('X-Hub-Plugin-Version')) {
            $this->broken[] = "{$what}: no X-Hub-Plugin-Version";
        }
    }
}
