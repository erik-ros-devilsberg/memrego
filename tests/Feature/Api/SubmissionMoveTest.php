<?php

namespace Tests\Feature\Api;

use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\User;
use App\Models\UserStory;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Moving a request filed in the wrong project to the right one: the submitter
 * or a product owner (an admin counts as one), only to a project they are a
 * member of, only while no story is attached. Human surface only.
 */
class SubmissionMoveTest extends TestCase
{
    use RefreshDatabase;

    private Project $source;

    private Project $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = Project::factory()->create();
        $this->target = Project::factory()->create();
    }

    private function member(string $role, Project ...$projects): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        foreach ($projects as $project) {
            $project->users()->attach($user->id, ['role' => $role]);
        }

        return $user;
    }

    private function request(User $submitter): Submission
    {
        return Submission::factory()->create(['project_id' => $this->source->id, 'user_id' => $submitter->id]);
    }

    private function move(User $user, Submission $request, ?string $target = null)
    {
        return $this->actingAs($user)->putJson(
            route('api.projects.submissions.move', [$this->source, $request]),
            ['project' => $target ?? $this->target->slug],
        );
    }

    public function test_the_submitter_moves_their_request_to_a_project_they_belong_to(): void
    {
        $submitter = $this->member('stakeholder', $this->source, $this->target);
        $request = $this->request($submitter);

        $this->move($submitter, $request)
            ->assertOk()
            ->assertJsonPath('data.id', $request->id)
            ->assertJsonPath('data.project_id', $this->target->id);

        $this->assertSame($this->target->id, $request->fresh()->project_id);
    }

    public function test_a_product_owner_of_the_source_moves_anyones_request(): void
    {
        $submitter = $this->member('stakeholder', $this->source);
        $owner = $this->member('product-owner', $this->source, $this->target);
        $request = $this->request($submitter);

        $this->move($owner, $request)->assertOk();
        $this->assertSame($this->target->id, $request->fresh()->project_id);
    }

    public function test_an_admin_moves_a_request(): void
    {
        $submitter = $this->member('stakeholder', $this->source);
        $admin = User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
        $request = $this->request($submitter);

        $this->move($admin, $request)->assertOk();
        $this->assertSame($this->target->id, $request->fresh()->project_id);
    }

    public function test_another_member_cannot_move_it(): void
    {
        $submitter = $this->member('stakeholder', $this->source);
        $developer = $this->member('developer', $this->source, $this->target);
        $request = $this->request($submitter);

        $this->move($developer, $request)->assertForbidden();
        $this->assertSame($this->source->id, $request->fresh()->project_id);
    }

    public function test_the_mover_must_be_a_member_of_the_target(): void
    {
        $submitter = $this->member('stakeholder', $this->source);
        $request = $this->request($submitter);

        $this->move($submitter, $request)->assertForbidden();
        $this->assertSame($this->source->id, $request->fresh()->project_id);
    }

    public function test_the_target_must_be_another_existing_project(): void
    {
        $submitter = $this->member('stakeholder', $this->source, $this->target);
        $request = $this->request($submitter);

        $this->move($submitter, $request, $this->source->slug)->assertUnprocessable()->assertJsonValidationErrors('project');
        $this->move($submitter, $request, 'no-such-project')->assertUnprocessable()->assertJsonValidationErrors('project');
    }

    public function test_a_request_with_a_story_attached_stays(): void
    {
        $owner = $this->member('product-owner', $this->source, $this->target);
        $story = UserStory::factory()->create(['project_id' => $this->source->id]);
        $request = Submission::factory()->create([
            'project_id' => $this->source->id, 'user_id' => $owner->id,
            'user_story_id' => $story->id, 'status' => SubmissionStatus::PROMOTED,
        ]);

        $this->move($owner, $request)->assertUnprocessable()->assertJsonValidationErrors('project');
        $this->assertSame($this->source->id, $request->fresh()->project_id);
    }

    public function test_the_request_says_who_may_move_it(): void
    {
        $submitter = $this->member('stakeholder', $this->source);
        $developer = $this->member('developer', $this->source);
        $request = $this->request($submitter);
        $show = fn (User $u) => $this->actingAs($u)->getJson("/api/projects/{$this->source->slug}/submissions/{$request->id}")->assertOk()->json('data.can.move');

        $this->assertTrue($show($submitter));
        $this->assertFalse($show($developer));

        $story = UserStory::factory()->create(['project_id' => $this->source->id]);
        $request->update(['user_story_id' => $story->id, 'status' => SubmissionStatus::PROMOTED]);
        $this->assertFalse($show($submitter));
    }

    /** What one user was told, as [project, type, id, deleted] rows across every notification. */
    private function toldTo(User $user): array
    {
        return Event::dispatched(ProjectChanged::class)
            ->map(fn ($call) => $call[0])
            ->filter(fn (ProjectChanged $e) => collect($e->broadcastOn())->contains(fn ($c) => $c->name === "private-user.{$user->id}"))
            ->flatMap(fn (ProjectChanged $e) => collect($e->broadcastWith()['changes'])
                ->map(fn ($c) => [$e->broadcastWith()['project'], $c['type'], $c['id'], $c['deleted']]))
            ->values()->all();
    }

    public function test_the_source_is_told_it_is_gone_and_the_target_that_it_arrived(): void
    {
        $owner = $this->member('product-owner', $this->source, $this->target);
        $sourceOnly = $this->member('developer', $this->source);
        $targetOnly = $this->member('developer', $this->target);
        $request = $this->request($owner);
        Event::fake([ProjectChanged::class]);

        $this->move($owner, $request)->assertOk();

        $this->assertSame([[$this->source->slug, 'request', $request->id, true]], $this->toldTo($sourceOnly));
        $this->assertSame([[$this->target->slug, 'request', $request->id, false]], $this->toldTo($targetOnly));
        $this->assertCount(2, $this->toldTo($owner));
    }

    public function test_the_request_keeps_what_it_is(): void
    {
        Storage::fake('local');
        $submitter = $this->member('stakeholder', $this->source, $this->target);
        $request = Submission::factory()->bug()->create([
            'project_id' => $this->source->id, 'user_id' => $submitter->id,
            'title' => 'It breaks', 'body' => 'On save.', 'status' => SubmissionStatus::DECLINED, 'decline_reason' => 'Not here',
        ]);
        $this->actingAs($submitter)->post(route('api.projects.submissions.images.store', [$this->source, $request]),
            ['image' => UploadedFile::fake()->image('shot.png', 80, 60)], ['Accept' => 'application/json'])->assertCreated();
        $image = $request->images()->firstOrFail();

        $this->move($submitter, $request)
            ->assertOk()
            ->assertJsonPath('data.type', 'bug')
            ->assertJsonPath('data.title', 'It breaks')
            ->assertJsonPath('data.body', 'On save.')
            ->assertJsonPath('data.status', SubmissionStatus::DECLINED)
            ->assertJsonPath('data.user_id', $submitter->id)
            ->assertJsonPath('data.images.0.id', $image->id)
            ->assertJsonPath('data.images.0.url', route('api.projects.submissions.images.show', [$this->target, $request, $image]));

        Storage::disk('local')->assertExists($image->path);
        $this->actingAs($submitter)->get(route('api.projects.submissions.images.show', [$this->target, $request, $image]))->assertOk();
        $this->actingAs($submitter)->get(route('api.projects.submissions.images.show', [$this->source, $request, $image]))->assertNotFound();
    }

    public function test_the_agent_surface_has_no_move_route(): void
    {
        $owner = $this->member('product-owner', $this->source, $this->target);
        $request = $this->request($owner);
        $token = AgentToken::mint($owner, 'agent', [$this->source])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson("/api/agent/v1/projects/{$this->source->slug}/submissions/{$request->id}/project", ['project' => $this->target->slug])
            ->assertNotFound();
    }
}
