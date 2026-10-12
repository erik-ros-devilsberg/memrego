<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// A product owner clears requests in bulk (once a batch is done) from the
// dashboard: one call with the ids, all on the project, or nothing happens.
class SubmissionBulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::factory()->create();
    }

    private function member(string $role): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function deleteMany(User $as, array $ids)
    {
        return $this->actingAs($as)->postJson(route('api.projects.submissions.destroy-many', $this->project), ['ids' => $ids]);
    }

    public function test_a_product_owner_deletes_several_requests_at_once(): void
    {
        $owner = $this->member('product-owner');
        [$a, $b, $keep] = Submission::factory()->count(3)->create(['project_id' => $this->project->id]);

        $this->deleteMany($owner, [$a->id, $b->id])->assertNoContent();

        $this->assertModelMissing($a);
        $this->assertModelMissing($b);
        $this->assertModelExists($keep);
    }

    public function test_an_admin_may_too(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $s = Submission::factory()->create(['project_id' => $this->project->id]);

        $this->deleteMany($admin, [$s->id])->assertNoContent();
        $this->assertModelMissing($s);
    }

    public function test_developers_and_stakeholders_may_not(): void
    {
        $s = Submission::factory()->create(['project_id' => $this->project->id]);

        foreach (['developer', 'stakeholder'] as $role) {
            $this->deleteMany($this->member($role), [$s->id])->assertForbidden();
        }
        $this->assertModelExists($s);
    }

    public function test_a_request_from_another_project_refuses_the_whole_batch(): void
    {
        $owner = $this->member('product-owner');
        $mine = Submission::factory()->create(['project_id' => $this->project->id]);
        $theirs = Submission::factory()->create();

        $this->deleteMany($owner, [$mine->id, $theirs->id])->assertUnprocessable()->assertJsonValidationErrors('ids.1');

        $this->assertModelExists($mine);
        $this->assertModelExists($theirs);
    }

    public function test_ids_are_required(): void
    {
        $this->deleteMany($this->member('product-owner'), [])->assertUnprocessable()->assertJsonValidationErrors('ids');
    }

    public function test_a_signed_out_visitor_gets_401(): void
    {
        $this->postJson(route('api.projects.submissions.destroy-many', $this->project), ['ids' => [1]])->assertUnauthorized();
    }

    public function test_the_index_says_who_may_delete_in_bulk(): void
    {
        $this->actingAs($this->member('product-owner'))->getJson("/api/projects/{$this->project->slug}/submissions")
            ->assertJsonPath('meta.can_delete', true);
        $this->actingAs($this->member('developer'))->getJson("/api/projects/{$this->project->slug}/submissions")
            ->assertJsonPath('meta.can_delete', false);
    }
}
