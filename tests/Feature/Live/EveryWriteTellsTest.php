<?php

namespace Tests\Feature\Live;

use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\Submission;
use App\Models\SubmissionImage;
use App\Models\User;
use App\Models\UserStory;
use App\Models\WorkPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// What every write endpoint tells, as the admin (who sees everything) receives
// it: the changed items as [type, id], in order, the root first. An endpoint
// that tells nothing lists [].
class EveryWriteTellsTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $owner;

    private User $developer;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->project = Project::factory()->create();
        $this->owner = $this->member('product-owner');
        $this->developer = $this->member('developer');
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    /** Run one write and return what the admin was told, failing unless it succeeded. */
    private function tells(callable $write): array
    {
        Event::fake([ProjectChanged::class]);
        $this->travel(2)->seconds();

        $response = $write();
        $this->assertInstanceOf(TestResponse::class, $response);
        $this->assertTrue($response->isSuccessful(), $response->getContent());

        $received = Event::dispatched(ProjectChanged::class)
            ->map(fn ($call) => $call[0])
            ->filter(fn (ProjectChanged $event) => collect($event->broadcastOn())->contains(fn ($c) => $c->name === "private-user.{$this->admin->id}"))
            ->values();
        $this->assertLessThanOrEqual(1, $received->count(), 'More than one notification.');

        return $received->isEmpty()
            ? []
            : array_map(fn ($c) => [$c['type'], $c['id']], $received[0]->broadcastWith()['changes']);
    }

    private function asOwner(): static
    {
        return $this->actingAs($this->owner);
    }

    private function asAgent(): static
    {
        $token = $this->owner->createToken('agent', ["project:{$this->project->slug}"])->plainTextToken;
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    private function story(string $status = 'backlog'): UserStory
    {
        return UserStory::factory()->for($this->project)->create(['status' => $status]);
    }

    private function request(?UserStory $story = null, string $status = 'new'): Submission
    {
        return Submission::factory()->for($this->project)->create([
            'user_id' => $this->developer->id,
            'user_story_id' => $story?->id,
            'status' => $story === null ? $status : ($story->status === 'done' ? 'done' : 'promoted'),
        ]);
    }

    private function sprint(string $status, UserStory ...$stories): Sprint
    {
        $sprint = Sprint::factory()->for($this->project)->create(['status' => $status]);
        $sprint->stories()->attach(array_map(fn (UserStory $story) => $story->id, $stories));

        return $sprint;
    }

    private function workPackage(Sprint $sprint, array $attributes = []): WorkPackage
    {
        return WorkPackage::factory()->for($sprint)->create($attributes);
    }

    // Sprints, human surface

    public function test_proposing_a_sprint_tells_the_sprint(): void
    {
        $story = $this->story();

        $told = $this->tells(fn () => $this->asOwner()->postJson("/api/projects/{$this->project->slug}/sprints", [
            'slug' => 'next', 'name' => 'Next', 'start_date' => '2026-11-02', 'end_date' => '2026-11-06', 'goal' => 'g', 'stories' => [$story->slug],
        ]));

        $this->assertSame([['sprint', Sprint::where('slug', 'next')->value('id')]], $told);
    }

    public function test_editing_a_sprint_tells_the_sprint(): void
    {
        $sprint = $this->sprint('proposed');

        $this->assertSame([['sprint', $sprint->id]], $this->tells(
            fn () => $this->asOwner()->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}", ['name' => 'Renamed']),
        ));
    }

    public function test_changing_a_running_sprints_stories_tells_the_sprint(): void
    {
        $kept = $this->story('in_sprint');
        $added = $this->story();
        $sprint = $this->sprint('in_progress', $kept);

        $this->assertSame([['sprint', $sprint->id]], $this->tells(
            fn () => $this->asOwner()->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}", ['stories' => [$kept->slug, $added->slug]]),
        ));
    }

    public function test_approving_tells_the_sprint_then_its_stories(): void
    {
        $story = $this->story('shaping');
        $this->request($story);
        $sprint = $this->sprint('proposed', $story);

        $this->assertSame([['sprint', $sprint->id], ['story', $story->id]], $this->tells(
            fn () => $this->asOwner()->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}/approve"),
        ));
    }

    public function test_cancelling_tells_the_sprint_its_stories_and_the_requests_that_followed(): void
    {
        $open = $this->story('in_sprint');
        $done = $this->story('done');
        $request = $this->request($done);
        $sprint = $this->sprint('in_progress', $open, $done);

        $this->assertSame([['sprint', $sprint->id], ['story', $open->id], ['story', $done->id], ['request', $request->id]], $this->tells(
            fn () => $this->asOwner()->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}/cancel"),
        ));
    }

    public function test_cancelling_through_an_edit_tells_the_same(): void
    {
        $story = $this->story('in_sprint');
        $sprint = $this->sprint('in_progress', $story);

        $this->assertSame([['sprint', $sprint->id], ['story', $story->id]], $this->tells(
            fn () => $this->asOwner()->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}", ['status' => 'cancelled']),
        ));
    }

    public function test_closing_tells_the_sprint_then_the_stories_it_returned(): void
    {
        $accepted = $this->story('done');
        $returned = $this->story('in_sprint');
        $sprint = $this->sprint('review', $accepted, $returned);

        $this->assertSame([['sprint', $sprint->id], ['story', $returned->id]], $this->tells(
            fn () => $this->asOwner()->patchJson("/api/projects/{$this->project->slug}/sprints/{$sprint->slug}/close"),
        ));
    }

    // Sprints, agent surface

    public function test_an_agent_proposing_editing_and_deleting_a_sprint_tells_the_sprint(): void
    {
        $told = $this->tells(fn () => $this->asAgent()->postJson("/api/agent/projects/{$this->project->slug}/sprints", [
            'slug' => 'next', 'name' => 'Next', 'start_date' => '2026-11-02', 'end_date' => '2026-11-06', 'goal' => 'g',
        ]));
        $sprint = Sprint::where('slug', 'next')->firstOrFail();
        $this->assertSame([['sprint', $sprint->id]], $told);

        $this->assertSame([['sprint', $sprint->id]], $this->tells(
            fn () => $this->asAgent()->patchJson("/api/agent/projects/{$this->project->slug}/sprints/next", ['name' => 'Renamed']),
        ));
        $this->assertSame([['sprint', $sprint->id]], $this->tells(
            fn () => $this->asAgent()->deleteJson("/api/agent/projects/{$this->project->slug}/sprints/next"),
        ));
    }

    // Stories, human surface

    public function test_creating_and_editing_a_story_tells_the_story(): void
    {
        $told = $this->tells(fn () => $this->asOwner()->postJson(route('projects.stories.store', $this->project), ['slug' => '01-new', 'title' => 'New']));
        $story = UserStory::where('slug', '01-new')->firstOrFail();
        $this->assertSame([['story', $story->id]], $told);

        $this->assertSame([['story', $story->id]], $this->tells(
            fn () => $this->asOwner()->patchJson(route('projects.stories.update', [$this->project, $story]), ['title' => 'Edited']),
        ));
    }

    public function test_moving_a_story_tells_the_story_then_the_requests_that_followed(): void
    {
        $story = $this->story('done');
        $request = $this->request($story);

        $this->assertSame([['story', $story->id], ['request', $request->id]], $this->tells(
            fn () => $this->asOwner()->patchJson(route('projects.stories.update', [$this->project, $story]), ['status' => 'backlog', 'reopen' => true]),
        ));
    }

    public function test_accepting_a_story_tells_the_story_then_its_requests(): void
    {
        $story = $this->story('in_sprint');
        $request = $this->request($story);

        $this->assertSame([['story', $story->id], ['request', $request->id]], $this->tells(
            fn () => $this->asOwner()->patchJson(route('api.projects.stories.accept', [$this->project, $story])),
        ));
    }

    public function test_planning_a_story_tells_the_story(): void
    {
        $story = $this->story();
        $sprint = $this->sprint('in_progress');

        $this->assertSame([['story', $story->id]], $this->tells(
            fn () => $this->asOwner()->putJson(route('api.projects.stories.sprint', [$this->project, $story]), ['sprint' => $sprint->slug]),
        ));
    }

    public function test_archiving_a_done_story_tells_the_story_then_its_requests(): void
    {
        $story = $this->story('done');
        $request = $this->request($story);

        $this->assertSame([['story', $story->id], ['request', $request->id]], $this->tells(
            fn () => $this->asOwner()->deleteJson(route('projects.stories.destroy', [$this->project, $story])),
        ));
    }

    public function test_votes_and_comments_tell_their_story(): void
    {
        $story = $this->story();
        $votes = route('api.projects.stories.vote', [$this->project, $story]);

        $this->assertSame([['story', $story->id]], $this->tells(fn () => $this->asOwner()->putJson($votes, ['direction' => 'up'])));
        $this->assertSame([['story', $story->id]], $this->tells(fn () => $this->asOwner()->deleteJson($votes)));

        $comments = route('api.projects.stories.comments.store', [$this->project, $story]);
        $id = null;
        $this->assertSame([['story', $story->id]], $this->tells(function () use ($comments, &$id) {
            $response = $this->asOwner()->postJson($comments, ['body' => 'A thought']);
            $id = $response->json('data.id');

            return $response;
        }));
        $this->assertSame([], $this->tells(fn () => $this->asOwner()->patchJson("{$comments}/{$id}", ['body' => 'Sharper'])));
        $this->assertSame([['story', $story->id]], $this->tells(fn () => $this->asOwner()->deleteJson("{$comments}/{$id}")));
    }

    // Stories, agent surface

    public function test_an_agent_creating_moving_and_archiving_a_story_tells_the_story_then_its_requests(): void
    {
        $base = "/api/agent/projects/{$this->project->slug}/stories";
        $told = $this->tells(fn () => $this->asAgent()->postJson($base, ['slug' => '01-new', 'title' => 'New']));
        $story = UserStory::where('slug', '01-new')->firstOrFail();
        $this->assertSame([['story', $story->id]], $told);

        $story->update(['status' => 'done']);
        $request = $this->request($story);
        $this->assertSame([['story', $story->id], ['request', $request->id]], $this->tells(
            fn () => $this->asAgent()->patchJson("{$base}/01-new", ['status' => 'backlog', 'reopen' => true]),
        ));
        $this->assertSame([['story', $story->id]], $this->tells(fn () => $this->asAgent()->deleteJson("{$base}/01-new")));
    }

    // Requests, human surface

    public function test_filing_editing_and_triaging_a_request_tells_the_request(): void
    {
        $base = "/api/projects/{$this->project->slug}/submissions";
        $told = $this->tells(fn () => $this->asOwner()->postJson($base, ['type' => 'bug', 'title' => 'Broken']));
        $request = Submission::where('title', 'Broken')->firstOrFail();
        $this->assertSame([['request', $request->id]], $told);

        $story = $this->story('done');
        $calls = [
            'edit' => fn () => $this->asOwner()->patchJson("{$base}/{$request->id}", ['title' => 'Still broken']),
            'attach' => fn () => $this->asOwner()->putJson("{$base}/{$request->id}/story", ['user_story_id' => $story->id]),
            'detach' => fn () => $this->asOwner()->deleteJson("{$base}/{$request->id}/story"),
            'decline' => fn () => $this->asOwner()->postJson("{$base}/{$request->id}/decline", ['reason' => 'No']),
            'reopen' => fn () => $this->asOwner()->postJson("{$base}/{$request->id}/reopen"),
        ];
        foreach ($calls as $what => $call) {
            $this->assertSame([['request', $request->id]], $this->tells($call), $what);
        }
        $this->assertSame('new', $request->fresh()->status);
    }

    public function test_attaching_a_done_story_makes_the_request_done(): void
    {
        $request = $this->request();
        $story = $this->story('done');

        $this->tells(fn () => $this->asOwner()->putJson("/api/projects/{$this->project->slug}/submissions/{$request->id}/story", ['user_story_id' => $story->id]));

        $this->assertSame('done', $request->fresh()->status);
    }

    public function test_adding_and_removing_an_image_tells_the_request(): void
    {
        $request = $this->request();

        $this->assertSame([['request', $request->id]], $this->tells(fn () => $this->asOwner()->post(
            route('api.projects.submissions.images.store', [$this->project, $request]),
            ['image' => UploadedFile::fake()->image('shot.png', 80, 60)],
            ['Accept' => 'application/json'],
        )));
        $image = $request->images()->firstOrFail();
        $this->assertSame([['request', $request->id]], $this->tells(
            fn () => $this->asOwner()->deleteJson(route('api.projects.submissions.images.destroy', [$this->project, $request, $image])),
        ));
    }

    public function test_deleting_requests_tells_each_one(): void
    {
        $first = $this->request();
        $second = $this->request();
        SubmissionImage::create(['submission_id' => $first->id, 'path' => 'requests/a.webp', 'width' => 1, 'height' => 1, 'size' => 1]);

        $this->assertSame([['request', $first->id], ['request', $second->id]], $this->tells(
            fn () => $this->asOwner()->postJson(route('api.projects.submissions.destroy-many', $this->project), ['ids' => [$first->id, $second->id]]),
        ));
    }

    // Requests, agent surface

    public function test_an_agent_filing_triaging_and_deleting_a_request_tells_the_request(): void
    {
        $base = "/api/agent/projects/{$this->project->slug}/submissions";
        $told = $this->tells(fn () => $this->asAgent()->postJson($base, ['type' => 'bug', 'title' => 'Broken']));
        $request = Submission::where('title', 'Broken')->firstOrFail();
        $this->assertSame([['request', $request->id]], $told);

        $story = $this->story();
        $calls = [
            'edit' => fn () => $this->asAgent()->patchJson("{$base}/{$request->id}", ['title' => 'Still broken']),
            'attach' => fn () => $this->asAgent()->putJson("{$base}/{$request->id}/story", ['user_story_id' => $story->id]),
            'detach' => fn () => $this->asAgent()->deleteJson("{$base}/{$request->id}/story"),
            'decline' => fn () => $this->asAgent()->postJson("{$base}/{$request->id}/decline", ['reason' => 'No']),
            'reopen' => fn () => $this->asAgent()->postJson("{$base}/{$request->id}/reopen"),
            'add image' => fn () => $this->asAgent()->post("{$base}/{$request->id}/images", ['image' => UploadedFile::fake()->image('shot.png', 80, 60)], ['Accept' => 'application/json']),
        ];
        foreach ($calls as $what => $call) {
            $this->assertSame([['request', $request->id]], $this->tells($call), $what);
        }
        $image = $request->images()->firstOrFail();
        $this->assertSame([['request', $request->id]], $this->tells(fn () => $this->asAgent()->deleteJson("{$base}/{$request->id}/images/{$image->id}")));
        $this->assertSame([['request', $request->id]], $this->tells(fn () => $this->asAgent()->deleteJson("{$base}/{$request->id}")));
    }

    // Work packages, both surfaces

    public function test_work_package_writes_tell_only_the_work_package(): void
    {
        $sprint = $this->sprint('in_progress');
        foreach (['human' => "/api/projects/{$this->project->slug}", 'agent' => "/api/agent/projects/{$this->project->slug}"] as $surface => $base) {
            $as = fn () => $surface === 'human' ? $this->asOwner() : $this->asAgent();
            $wps = "{$base}/sprints/{$sprint->slug}/work-packages";

            $id = null;
            $told = $this->tells(function () use ($as, $wps, &$id) {
                $response = $as()->postJson($wps, ['title' => 'Build it']);
                $id = $response->json('data.id');

                return $response;
            });
            $this->assertSame([['work_package', $id]], $told, "{$surface} create");

            $this->assertSame([['work_package', $id]], $this->tells(fn () => $as()->putJson("{$wps}/{$id}/assignee", ['user_id' => $this->owner->id])), "{$surface} assign");
            $this->assertSame([['work_package', $id]], $this->tells(fn () => $as()->patchJson("{$wps}/{$id}", ['status' => 'done'])), "{$surface} update");
            $comment = null;
            $this->assertSame([['work_package', $id]], $this->tells(function () use ($as, $wps, $id, &$comment) {
                $response = $as()->postJson("{$wps}/{$id}/comments", ['body' => 'Note']);
                $comment = $response->json('data.id');

                return $response;
            }), "{$surface} comment");
            if ($surface === 'human') {
                $this->assertSame([['work_package', $id]], $this->tells(fn () => $as()->deleteJson("{$wps}/{$id}/comments/{$comment}")), 'human comment delete');
            }
            $this->assertSame([['work_package', $id]], $this->tells(fn () => $as()->deleteJson("{$wps}/{$id}")), "{$surface} delete");
        }
    }

    // Members

    public function test_removing_or_demoting_a_member_tells_the_work_packages_it_released(): void
    {
        $sprint = $this->sprint('in_progress');
        $first = $this->workPackage($sprint, ['assignee_id' => $this->developer->id, 'status' => 'in_progress']);
        $finished = $this->workPackage($sprint, ['assignee_id' => $this->developer->id, 'status' => 'done']);

        $this->assertSame([['work_package', $first->id]], $this->tells(
            fn () => $this->asOwner()->patchJson(route('api.projects.members.update', [$this->project, $this->developer]), ['role' => 'stakeholder']),
        ));

        $this->project->users()->updateExistingPivot($this->developer->id, ['role' => 'developer']);
        $second = $this->workPackage($sprint, ['assignee_id' => $this->developer->id, 'status' => 'open']);
        $this->assertSame([['work_package', $second->id]], $this->tells(
            fn () => $this->asOwner()->deleteJson(route('api.projects.members.destroy', [$this->project, $this->developer])),
        ));
        $this->assertSame($this->developer->id, $finished->fresh()->assignee_id);
    }

    public function test_adding_a_member_tells_nothing(): void
    {
        $this->assertSame([], $this->tells(
            fn () => $this->asOwner()->postJson(route('api.projects.members.store', $this->project), ['email' => 'new@example.com', 'role' => 'developer']),
        ));
    }
}
