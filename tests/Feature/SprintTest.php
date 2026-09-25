<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintStatus;
use App\Models\User;
use App\Models\UserStory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SprintTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_creates_a_sprint_with_a_proposed_default(): void
    {
        $sprint = Sprint::factory()->create();

        $this->assertDatabaseHas('sprints', ['id' => $sprint->id]);
        $this->assertSame(SprintStatus::PROPOSED, $sprint->status);
    }

    public function test_acceptance_criteria_casts_to_an_array(): void
    {
        $sprint = Sprint::factory()->create([
            'acceptance_criteria' => [['text' => 'A criterion', 'done' => false]],
        ]);

        $fresh = $sprint->fresh();
        $this->assertIsArray($fresh->acceptance_criteria);
        $this->assertSame('A criterion', $fresh->acceptance_criteria[0]['text']);
    }

    public function test_relations_resolve(): void
    {
        $project = Project::factory()->create();
        $shaper = User::factory()->create();
        $approver = User::factory()->create();
        $signer = User::factory()->create();
        $sprint = Sprint::factory()->create([
            'project_id' => $project->id,
            'shaped_by' => $shaper->id,
            'approved_by' => $approver->id,
            'signed_off_by' => $signer->id,
        ]);
        $story = UserStory::factory()->create(['project_id' => $project->id]);
        $sprint->stories()->attach($story->id);

        $this->assertTrue($sprint->project->is($project));
        $this->assertTrue($sprint->shapedBy->is($shaper));
        $this->assertTrue($sprint->approvedBy->is($approver));
        $this->assertTrue($sprint->signedOffBy->is($signer));
        $this->assertTrue($sprint->stories->contains($story));
    }

    public function test_signed_off_at_casts_to_a_datetime(): void
    {
        $sprint = Sprint::factory()->create(['signed_off_at' => '2026-09-25 12:00:00']);

        $this->assertInstanceOf(\DateTimeInterface::class, $sprint->fresh()->signed_off_at);
    }

    public function test_deleting_the_signer_keeps_the_sprint(): void
    {
        $signer = User::factory()->create();
        $sprint = Sprint::factory()->create(['signed_off_by' => $signer->id]);

        $signer->delete();

        $this->assertNull($sprint->fresh()->signed_off_by);
    }
}
