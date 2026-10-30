<?php

namespace Tests\Feature\Api\RoadmapComments;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IndexTest extends TestCase
{
    use RefreshDatabase;
    use RoadmapCommentHelpers;

    #[DataProvider('owners')]
    public function test_unauthenticated_is_refused_and_a_non_member_gets_404(string $type): void
    {
        $this->getJson($this->url($type))->assertUnauthorized();
        $this->actingAs(User::factory()->create(['is_admin' => false]))->getJson($this->url($type))->assertNotFound();
    }

    #[DataProvider('owners')]
    public function test_a_stakeholder_reads_the_comments_newest_first(string $type): void
    {
        $author = $this->member('developer');
        $this->commentBy($author, $type, 'First');
        $this->commentBy($author, $type, 'Second');

        $this->actingAs($this->member('stakeholder'))
            ->getJson($this->url($type))
            ->assertOk()
            ->assertJsonPath('data.0.body', 'Second')
            ->assertJsonPath('data.1.body', 'First')
            ->assertJsonPath('data.1.author.name', $author->name)
            ->assertJsonPath('data.1.can', ['update' => false, 'delete' => false]);
    }

    #[DataProvider('owners')]
    public function test_the_roadmap_row_carries_the_comment_counts(string $type): void
    {
        $this->commentBy($this->member('developer'), $type);

        $row = $this->actingAs($this->member('stakeholder'))
            ->getJson(route('api.projects.roadmaps.index', $this->project))
            ->assertOk()
            ->json('data.0');

        $this->assertSame($type === 'roadmap' ? 1 : 0, $row['comment_count']);
        $this->assertSame($type === 'milestone' ? 1 : 0, $row['milestones'][0]['comment_count']);
    }
}
