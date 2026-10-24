<?php

namespace Tests\Feature;

use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionStatus;
use App\Models\User;
use App\Models\UserStory;
use App\Models\UserStoryStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Submission::followStories: a request with a story is `done` while that story
 * is done, and `promoted` otherwise. Requests without a story are never touched.
 * Each request is saved through the model, so its change is recorded like any other.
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

    public function test_each_request_that_follows_is_notified(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::DONE]);
        $first = Submission::factory()->create(['project_id' => $project->id, 'user_story_id' => $story->id, 'status' => SubmissionStatus::PROMOTED]);
        $second = Submission::factory()->create(['project_id' => $project->id, 'user_story_id' => $story->id, 'status' => SubmissionStatus::PROMOTED]);
        // Someone who sees the requests, so there is someone to tell.
        $project->users()->attach(User::factory()->create()->id, ['role' => 'developer']);
        Event::fake([ProjectChanged::class]);

        Submission::followStories([$story->id]);

        $notified = Event::dispatched(ProjectChanged::class)
            ->flatMap(fn ($call) => $call[0]->broadcastWith()['changes'])
            ->where('type', 'request')
            ->pluck('id')->unique()->sort()->values()->all();
        $this->assertSame([$first->id, $second->id], $notified);
    }

    public function test_a_request_already_in_line_is_not_saved_or_notified(): void
    {
        $project = Project::factory()->create();
        $story = UserStory::factory()->create(['project_id' => $project->id, 'status' => UserStoryStatus::IN_SPRINT]);
        $request = Submission::factory()->create(['project_id' => $project->id, 'user_story_id' => $story->id, 'status' => SubmissionStatus::PROMOTED]);
        $before = $request->fresh()->updated_at;
        Event::fake([ProjectChanged::class]);
        $this->travel(5)->minutes();

        Submission::followStories([$story->id]);

        Event::assertNotDispatched(ProjectChanged::class);
        $this->assertEquals($before, $request->fresh()->updated_at);
    }

    public function test_no_mass_update_or_delete_of_requests_remains_in_the_app(): void
    {
        // A query-builder write skips model events, so it is never pushed.
        // The chain stops at a call that loads models (->get()->each(...)
        // saving each one is fine).
        $massWrite = '/(Submission|static|self)::(where|whereIn|whereKey|query)\b(?:(?!->(?:get|each|first|find|pluck|cursor|lazy|chunk)\w*\()[^;])*->(update|delete|increment|decrement)\(/s';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $source = file_get_contents($file->getPathname());
            if (str_contains($file->getPathname(), 'Submission') || str_contains($source, 'Submission::')) {
                $this->assertDoesNotMatchRegularExpression(
                    $file->getFilename() === 'Submission.php' ? $massWrite : str_replace('|static|self', '', $massWrite),
                    $source,
                    $file->getPathname(),
                );
            }
        }
    }
}
