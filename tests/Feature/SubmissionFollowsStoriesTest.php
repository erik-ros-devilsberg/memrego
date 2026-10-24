<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Submission::followStories: a request with a story is `done` while that story
 * is done, and `promoted` otherwise. Requests without a story are never touched.
 * It returns the requests that changed, for the caller's notification.
 */
class SubmissionFollowsStoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_requests_follow_their_story_status(): void
    {
        $project = Project::factory()->create();
        $done = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::DONE]);
        $open = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::IN_SPRINT]);
        $shipped = Submission::factory()->create([
            'project_id' => $project->id,
            'user_story_id' => $done->id,
            'status' => SubmissionStatus::PROMOTED,
        ]);
        $reopened = Submission::factory()->create([
            'project_id' => $project->id,
            'user_story_id' => $open->id,
            'status' => SubmissionStatus::DONE,
        ]);

        Submission::followStories([$done->id, $open->id]);

        $this->assertSame(SubmissionStatus::DONE, $shipped->fresh()->status);
        $this->assertSame(SubmissionStatus::PROMOTED, $reopened->fresh()->status);
    }

    public function test_only_the_given_stories_and_linked_requests_are_touched(): void
    {
        $project = Project::factory()->create();
        $done = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::DONE]);
        $other = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::DONE]);
        $untouchedLink = Submission::factory()->create([
            'project_id' => $project->id,
            'user_story_id' => $other->id,
            'status' => SubmissionStatus::PROMOTED,
        ]);
        $declined = Submission::factory()->create([
            'project_id' => $project->id,
            'status' => SubmissionStatus::DECLINED,
        ]);

        Submission::followStories([$done->id]);

        $this->assertSame(SubmissionStatus::PROMOTED, $untouchedLink->fresh()->status);
        $this->assertSame(SubmissionStatus::DECLINED, $declined->fresh()->status);
    }

    public function test_an_empty_set_runs_no_queries(): void
    {
        DB::enableQueryLog();
        Submission::followStories([]);

        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_it_returns_each_request_that_followed(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::DONE]);
        $first = Submission::factory()->create(['project_id' => $project->id, 'user_story_id' => $story->id, 'status' => SubmissionStatus::PROMOTED]);
        $second = Submission::factory()->create(['project_id' => $project->id, 'user_story_id' => $story->id, 'status' => SubmissionStatus::PROMOTED]);

        $followed = Submission::followStories([$story->id]);

        $this->assertSame([$first->id, $second->id], $followed->modelKeys());
    }

    public function test_a_request_already_in_line_is_not_saved_or_returned(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::IN_SPRINT]);
        $request = Submission::factory()->create(['project_id' => $project->id, 'user_story_id' => $story->id, 'status' => SubmissionStatus::PROMOTED]);
        $before = $request->fresh()->updated_at;
        $this->travel(5)->minutes();

        $this->assertTrue(Submission::followStories([$story->id])->isEmpty());
        $this->assertEquals($before, $request->fresh()->updated_at);
    }
}
