<?php

namespace Tests\Feature\Api\StoryComments;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The story payload carries `comment_count` on every surface that returns a
 * story (index, show, and the vote response), so the SPA's cached list never
 * loses the count when a story is folded back in.
 */
class CommentCountTest extends TestCase
{
    use RefreshDatabase;
    use StoryCommentHelpers;

    public function test_story_index_carries_comment_count_for_every_story(): void
    {
        $project = Project::factory()->create();
        $commented = $this->story($project);
        $quiet = $this->story($project);
        $member = $this->member('stakeholder', $project);
        $this->commentBy($member, $commented);
        $this->commentBy($member, $commented);

        $rows = collect($this->actingAs($member)
            ->getJson(route('projects.stories.index', ['project' => $project->slug]))
            ->assertOk()
            ->json('data'));

        $this->assertSame(2, $rows->firstWhere('slug', $commented->slug)['comment_count']);
        $this->assertSame(0, $rows->firstWhere('slug', $quiet->slug)['comment_count']);
    }

    public function test_engagement_queries_do_not_grow_with_the_number_of_stories(): void
    {
        $project = Project::factory()->create();
        $member = $this->member('stakeholder', $project);
        $this->commentBy($member, $this->story($project));

        // Count only the queries touching the vote/comment tables. (The story
        // `can` block still costs queries per row — a known, separate issue.)
        $engagementQueriesFor = function () use ($member, $project): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($member)
                ->getJson(route('projects.stories.index', ['project' => $project->slug]))
                ->assertOk();
            DB::disableQueryLog();

            return collect(DB::getQueryLog())
                ->filter(fn ($q) => preg_match('/story_votes|story_comments/', $q['query']))
                ->count();
        };

        $withOne = $engagementQueriesFor();
        foreach (range(1, 5) as $i) {
            $this->commentBy($member, $this->story($project));
        }
        $withSix = $engagementQueriesFor();

        // Counts are sub-selects on the stories query and the viewer's own vote
        // is one batched eager load, so six stories cost exactly what one does.
        $this->assertSame($withOne, $withSix);
    }

    public function test_comment_count_follows_adds_and_deletes(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member('stakeholder', $project);
        $show = route('projects.stories.show', ['project' => $project->slug, 'story' => $story->slug]);

        $this->actingAs($member)->postJson(route('api.projects.stories.comments.store', $this->params($project, $story)), ['body' => 'One'])->assertCreated();
        $id = $this->actingAs($member)->postJson(route('api.projects.stories.comments.store', $this->params($project, $story)), ['body' => 'Two'])
            ->assertCreated()->json('data.id');
        $this->actingAs($member)->getJson($show)->assertJsonPath('data.comment_count', 2);

        $this->actingAs($member)
            ->deleteJson(route('api.projects.stories.comments.destroy', $this->params($project, $story) + ['comment' => $id]))
            ->assertNoContent();
        $this->actingAs($member)->getJson($show)->assertJsonPath('data.comment_count', 1);
    }

    public function test_story_show_carries_comment_count(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member('stakeholder', $project);
        $this->commentBy($member, $story);

        $this->actingAs($member)
            ->getJson(route('projects.stories.show', ['project' => $project->slug, 'story' => $story->slug]))
            ->assertOk()
            ->assertJsonPath('data.comment_count', 1);
    }

    public function test_vote_response_keeps_comment_count(): void
    {
        $project = Project::factory()->create();
        $story = $this->story($project);
        $member = $this->member('stakeholder', $project);
        $this->commentBy($member, $story);

        $this->actingAs($member)
            ->putJson(route('api.projects.stories.vote', $this->params($project, $story)), ['direction' => 'up'])
            ->assertOk()
            ->assertJsonPath('data.comment_count', 1);
    }
}
