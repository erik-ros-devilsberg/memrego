<?php

namespace Tests\Feature\Access;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\Repository;
use App\Models\Roadmap;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\Submission;
use App\Models\SubmissionImage;
use App\Models\User;
use App\Models\UserStory;
use App\Models\WorkPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Access as a whole, apart from the tests written per feature: every API route,
 * for each role (admin, product owner, developer, stakeholder, non-member), on
 * both surfaces (a session, an agent token of that person), against the answer
 * pinned in `authorisation-matrix.php`. Each request runs in its own rolled-back
 * transaction, so a delete by one role never hides the item from the next.
 *
 * An answer is `ok` (any 2xx) or the status itself. A write is sent with a
 * valid body (`body()`), so who may write shows as `ok` against 403 or 404; a
 * `422` left is about state (approving a running sprint, accepting an open
 * story) or a file upload the matrix does not send (request images, the logo).
 * Throttling is off: it is not access control, and one case sends ten requests.
 *
 * To record the answers after a deliberate change, run this test with
 * MATRIX_RECORD=1: it writes what it saw to the matrix file instead of
 * asserting, and the diff shows what moved. Review that diff: it is the point.
 */
class AuthorisationMatrixTest extends TestCase
{
    use RefreshDatabase;

    public const ROLES = ['admin', 'product-owner', 'developer', 'stakeholder', 'outsider'];

    private const MATRIX = __DIR__.'/authorisation-matrix.php';

    private const IMAGE = 'requests/x.webp';

    /** @var array<string, User> */
    private array $people = [];

    /** @var array<string, string> plain agent tokens, by role */
    private array $tokens = [];

    /** @var array<string, int|string> */
    private array $ids = [];

    /**
     * Every API route as `METHOD uri` (the first method that is not HEAD).
     *
     * @param  iterable<Route>  $routes
     * @return list<string>
     */
    public static function keysOf(iterable $routes): array
    {
        $keys = [];
        foreach ($routes as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            $method = collect($route->methods())->first(fn (string $m) => $m !== 'HEAD');
            $keys[] = "{$method} {$route->uri()}";
        }
        sort($keys);

        return array_values(array_unique($keys));
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function matrix(): array
    {
        return is_file(self::MATRIX) ? require self::MATRIX : [];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake(config('filesystems.request_images.disk'));
        $this->withoutMiddleware(ThrottleRequests::class);

        $project = Project::factory()->create();
        $this->people['admin'] = User::factory()->create(['is_admin' => true]);
        foreach (['product-owner', 'developer', 'stakeholder'] as $role) {
            $this->people[$role] = User::factory()->create(['is_admin' => false]);
            $project->users()->attach($this->people[$role]->id, ['role' => $role]);
        }
        $this->people['outsider'] = User::factory()->create(['is_admin' => false]);
        foreach (self::ROLES as $role) {
            $this->tokens[$role] = $this->people[$role]->createToken("{$role}-agent", ["project:{$project->id}"])->plainTextToken;
        }

        $developer = $this->people['developer'];
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $sprint = Sprint::factory()->create(['project_id' => $project->id, 'status' => SprintStatus::IN_PROGRESS]);
        $workPackage = WorkPackage::factory()->create(['sprint_id' => $sprint->id, 'assignee_id' => $developer->id]);
        $submission = Submission::factory()->create(['project_id' => $project->id, 'user_id' => $this->people['stakeholder']->id]);
        $roadmap = Roadmap::factory()->create(['project_id' => $project->id]);
        $milestone = Milestone::factory()->create(['roadmap_id' => $roadmap->id]);
        $image = $submission->images()->create(['path' => self::IMAGE, 'width' => 1, 'height' => 1, 'size' => 1]);
        $comment = ['user_id' => $developer->id, 'body' => 'A developer wrote this'];
        // Where a request can move to: a project every member here is on too.
        $elsewhere = Project::factory()->create();
        foreach (['product-owner', 'developer', 'stakeholder'] as $role) {
            $elsewhere->users()->attach($this->people[$role]->id, ['role' => $role]);
        }

        $this->ids = [
            'project' => $project->slug,
            'story' => $story->slug,
            'sprint' => $sprint->slug,
            'workPackage' => $workPackage->id,
            'submission' => $submission->id,
            'roadmap' => $roadmap->id,
            'milestone' => $milestone->id,
            // A member's row (members routes) and an account (users routes): the stakeholder.
            'user' => $this->people['stakeholder']->id,
            // The developer's own agent token.
            'token' => $developer->tokens()->firstOrFail()->id,
            'repository' => Repository::factory()->create(['project_id' => $project->id])->id,
            'image' => $image->id,
            'stories/comment' => $story->comments()->create($comment)->id,
            'submissions/comment' => $submission->comments()->create($comment)->id,
            'roadmaps/comment' => $roadmap->comments()->create($comment)->id,
            'milestones/comment' => $milestone->comments()->create($comment)->id,
            'work-packages/comment' => $workPackage->comments()->create($comment)->id,
            'story_id' => $story->id,
            'developer_id' => $developer->id,
            'elsewhere' => $elsewhere->slug,
        ];
    }

    /**
     * A valid body for a write, so the answer is about who may write.
     *
     * @return array<string, mixed>
     */
    private function body(string $method, string $uri): array
    {
        $path = (string) preg_replace('#^api/(agent/v1/)?#', '', $uri);
        $ids = $this->ids;

        return match (true) {
            $method === 'POST' && $path === 'projects' => ['slug' => 'new-one', 'name' => 'New one'],
            $path === 'installation' => ['palette' => []],
            $path === 'installation/license' => ['code' => 'not-a-code'],
            $path === 'colour-mode' => ['colour_mode' => 'dark'],
            str_ends_with($path, '/chat') => ['body' => 'Hello'],
            str_ends_with($path, '/comments') => ['body' => 'A comment'],
            str_contains($path, '/comments/') => ['body' => 'Edited'],
            $method === 'POST' && str_ends_with($path, '/members') => ['email' => 'new@example.com', 'role' => 'stakeholder'],
            str_contains($path, '/members/') => ['role' => 'developer'],
            $method === 'POST' && str_ends_with($path, '/repositories') => ['name' => 'web', 'url' => 'git@example.com:web.git'],
            $method === 'POST' && str_ends_with($path, '/roadmaps') => ['name' => 'Plan B'],
            $method === 'POST' && str_ends_with($path, '/milestones') => ['title' => 'Beta'],
            str_ends_with($path, '/milestones/order') => ['ids' => [$ids['milestone']]],
            $method === 'POST' && str_ends_with($path, '/sprints') => ['slug' => 'next-one', 'name' => 'Next', 'start_date' => '2026-12-01', 'end_date' => '2026-12-05'],
            $method === 'POST' && str_ends_with($path, '/work-packages') => ['title' => 'Do it'],
            $method === 'POST' && str_ends_with($path, '/stories') => ['slug' => '900-new', 'title' => 'New'],
            $method === 'POST' && str_ends_with($path, '/submissions') => ['type' => 'bug', 'title' => 'Broken'],
            str_ends_with($path, '/submissions/delete') => ['ids' => [$ids['submission']]],
            $method === 'POST' && str_ends_with($path, '/tokens') => ['name' => 'agent', 'password' => 'password'],
            str_contains($path, '/tokens/') => ['human_sends_to_review' => true],
            str_ends_with($path, '/definition-of-done') || str_ends_with($path, '/module-tags') => ['items' => ['One']],
            str_ends_with($path, '/sprint') => ['sprint' => $ids['sprint']],
            str_ends_with($path, '/project') => ['project' => $ids['elsewhere']],
            str_ends_with($path, '/story') && $method === 'PUT' => ['user_story_id' => $ids['story_id']],
            str_ends_with($path, '/vote') && $method === 'PUT' => ['direction' => 'up'],
            str_ends_with($path, '/assignee') => ['user_id' => $ids['developer_id']],
            default => [],
        };
    }

    public function test_every_route_has_an_entry_and_no_entry_outlives_its_route(): void
    {
        $routes = self::keysOf(RouteFacade::getRoutes()->getRoutes());
        $pinned = array_keys(self::matrix());

        $this->assertSame([], array_values(array_diff($routes, $pinned)), 'A route without an entry in the authorisation matrix: record it (MATRIX_RECORD=1) and review who gets what.');
        $this->assertSame([], array_values(array_diff($pinned, $routes)), 'An entry in the authorisation matrix for a route that is gone: record again to drop it.');
    }

    public function test_each_role_gets_the_pinned_answer_on_both_surfaces(): void
    {
        $matrix = self::matrix();
        $seen = [];
        $moved = [];
        foreach (self::keysOf(RouteFacade::getRoutes()->getRoutes()) as $key) {
            [$method, $uri] = explode(' ', $key, 2);
            $url = $this->url($uri);
            foreach (['session', 'token'] as $surface) {
                $answers = [];
                foreach (self::ROLES as $role) {
                    $answers[] = $this->answer($surface, $role, $method, $uri, $url);
                }
                $seen[$key][$surface] = implode(' ', $answers);
            }
            if (! isset($matrix[$key])) {
                $moved[] = "{$key}: no entry in the matrix; record it and review who gets what.";
            } elseif ($matrix[$key] !== $seen[$key]) {
                $moved[] = "{$key}: pinned ".json_encode($matrix[$key]).', now '.json_encode($seen[$key]);
            }
        }

        if (getenv('MATRIX_RECORD')) {
            $this->record($seen);
            $this->addToAssertionCount(1);

            return;
        }

        $this->assertSame([], $moved, 'Who gets what moved (columns: '.implode(', ', self::ROLES).').');
    }

    /**
     * @param  array<string, array<string, string>>  $seen
     */
    private function record(array $seen): void
    {
        ksort($seen);
        $lines = ["<?php\n", '// Who gets what, per API route. Columns: '.implode(', ', self::ROLES).'.', '// Pinned by AuthorisationMatrixTest; record with MATRIX_RECORD=1, then review the diff.', 'return ['];
        foreach ($seen as $key => $surfaces) {
            $lines[] = "    '{$key}' => ['session' => '{$surfaces['session']}', 'token' => '{$surfaces['token']}'],";
        }
        $lines[] = "];\n";
        file_put_contents(self::MATRIX, implode("\n", $lines));
    }

    private function answer(string $surface, string $role, string $method, string $uri, string $url): string
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->defaultHeaders = [];

        // A delete earlier in the sweep takes the image's file; the rollback brings only its row back.
        SubmissionImage::disk()->put(self::IMAGE, 'webp');
        DB::beginTransaction();
        try {
            $request = $surface === 'session'
                ? $this->actingAs($this->people[$role])
                : $this->withHeader('Authorization', 'Bearer '.$this->tokens[$role]);
            $status = $request->json($method, $url, in_array($method, ['GET', 'DELETE'], true) ? [] : $this->body($method, $uri))->getStatusCode();
        } finally {
            DB::rollBack();
        }

        return $status >= 200 && $status < 300 ? 'ok' : (string) $status;
    }

    private function url(string $uri): string
    {
        return '/'.preg_replace_callback('/\{(\w+)(?::\w*)?\??\}/', function (array $match) use ($uri) {
            if ($match[1] === 'comment') {
                preg_match('#([\w-]+)/\{\w+(?::\w*)?\}/comments/\{comment#', $uri, $owner);

                return (string) $this->ids["{$owner[1]}/comment"];
            }

            return (string) $this->ids[$match[1]];
        }, $uri);
    }
}
