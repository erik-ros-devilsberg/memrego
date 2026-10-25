<?php

namespace Tests\Feature\Api\WorkPackages;

use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\WorkPackage;
use App\Models\WorkPackageComment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Comments on a work package, on the human surface: whoever sees the sprint reads
 * them, product owners and developers add them, the author or a product owner
 * deletes one. A comment is a change to its work package (its count moves).
 */
class CommentsTest extends TestCase
{
    use RefreshDatabase;
    use WorkPackageHelpers;

    private function url(Project $project, Sprint $sprint, WorkPackage $workPackage, ?WorkPackageComment $comment = null): string
    {
        return $comment
            ? route('api.projects.sprints.work-packages.comments.destroy', $this->params($project, $sprint, $workPackage) + ['comment' => $comment->id])
            : route('api.projects.sprints.work-packages.comments.index', $this->params($project, $sprint, $workPackage));
    }

    private function comment(WorkPackage $workPackage, int $userId, string $body = 'Note'): WorkPackageComment
    {
        return $workPackage->comments()->create(['user_id' => $userId, 'body' => $body]);
    }

    public function test_a_developer_adds_a_comment_and_the_work_package_counts_it(): void
    {
        Event::fake([ProjectChanged::class]);
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);
        $dev = $this->member('developer', $project);

        $this->actingAs($dev)->postJson($this->url($project, $sprint, $workPackage), ['body' => 'The endpoint takes a slug.'])
            ->assertCreated()
            ->assertJsonPath('data.body', 'The endpoint takes a slug.')
            ->assertJsonPath('data.author.id', $dev->id)
            ->assertJsonPath('data.can.delete', true)
            ->assertJsonPath('work_package.comment_count', 1);

        Event::assertDispatched(ProjectChanged::class);
    }

    public function test_comments_list_oldest_first(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);
        $dev = $this->member('developer', $project);
        $this->comment($workPackage, $dev->id, 'First');
        $this->comment($workPackage, $dev->id, 'Second');

        $this->actingAs($dev)->getJson($this->url($project, $sprint, $workPackage))
            ->assertOk()
            ->assertJsonPath('data.0.body', 'First')
            ->assertJsonPath('data.1.body', 'Second');
    }

    public function test_a_blank_comment_is_refused(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);

        $this->actingAs($this->member('developer', $project))->postJson($this->url($project, $sprint, $workPackage), ['body' => '  '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');
    }

    public function test_a_stakeholder_neither_reads_nor_adds(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);
        $stakeholder = $this->member('stakeholder', $project);

        $this->actingAs($stakeholder)->getJson($this->url($project, $sprint, $workPackage))->assertForbidden();
        $this->actingAs($stakeholder)->postJson($this->url($project, $sprint, $workPackage), ['body' => 'Hi'])->assertForbidden();
    }

    public function test_a_non_member_gets_404(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);

        $this->actingAs($this->outsider())->getJson($this->url($project, $sprint, $workPackage))->assertNotFound();
    }

    public function test_unauthenticated_gets_401(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);

        $this->getJson($this->url($project, $sprint, $this->workPackage($sprint)))->assertUnauthorized();
    }

    public function test_the_author_deletes_their_comment(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);
        $dev = $this->member('developer', $project);
        $comment = $this->comment($workPackage, $dev->id);

        $this->actingAs($dev)->deleteJson($this->url($project, $sprint, $workPackage, $comment))
            ->assertOk()
            ->assertJsonPath('work_package.comment_count', 0);

        $this->assertModelMissing($comment);
    }

    public function test_a_product_owner_deletes_any_comment_another_developer_does_not(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);
        $comment = $this->comment($workPackage, $this->member('developer', $project)->id);

        $this->actingAs($this->member('developer', $project))->deleteJson($this->url($project, $sprint, $workPackage, $comment))->assertForbidden();
        $this->actingAs($this->member('product-owner', $project))->deleteJson($this->url($project, $sprint, $workPackage, $comment))->assertOk();
    }

    public function test_a_comment_of_another_work_package_is_404(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);
        $dev = $this->member('developer', $project);
        $foreign = $this->comment($this->workPackage($sprint), $dev->id);

        $this->actingAs($dev)->deleteJson($this->url($project, $sprint, $workPackage, $foreign))->assertNotFound();
    }

    public function test_the_work_package_row_carries_its_comment_count(): void
    {
        $project = Project::factory()->create();
        $sprint = $this->sprint($project);
        $workPackage = $this->workPackage($sprint);
        $dev = $this->member('developer', $project);
        $this->comment($workPackage, $dev->id);

        $this->actingAs($dev)->getJson(route('api.projects.sprints.work-packages.index', $this->params($project, $sprint)))
            ->assertJsonPath('data.0.comment_count', 1);
    }
}
