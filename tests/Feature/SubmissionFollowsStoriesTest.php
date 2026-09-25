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
}
