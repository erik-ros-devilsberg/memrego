<?php

namespace Tests\Feature\Api\RoadmapComments;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;
    use RoadmapCommentHelpers;

    #[DataProvider('owners')]
    public function test_unauthenticated_and_non_members_cannot_comment(string $type): void
    {
        $this->postJson($this->url($type), ['body' => 'Hi'])->assertUnauthorized();
        $this->actingAs(User::factory()->create(['is_admin' => false]))->postJson($this->url($type), ['body' => 'Hi'])->assertNotFound();

        $this->assertSame(0, $this->owner($type)->comments()->count());
    }

    #[DataProvider('owners')]
    public function test_a_stakeholder_comments_and_gets_the_roadmap_with_the_new_count(string $type): void
    {
        $stakeholder = $this->member('stakeholder');

        $this->actingAs($stakeholder)
            ->postJson($this->url($type), ['body' => 'Why not cloud first?'])
            ->assertCreated()
            ->assertJsonPath('data.body', 'Why not cloud first?')
            ->assertJsonPath('data.author.id', $stakeholder->id)
            ->assertJsonPath('data.can', ['update' => true, 'delete' => true])
            ->assertJsonPath('roadmap.id', $this->roadmap->id)
            ->assertJsonPath($this->countPath($type), 1);
    }

    #[DataProvider('owners')]
    public function test_a_comment_touches_its_owner(string $type): void
    {
        $before = $this->owner($type)->updated_at;
        $this->travel(2)->seconds();

        $this->actingAs($this->member('developer'))->postJson($this->url($type), ['body' => 'Hi'])->assertCreated();

        $this->assertTrue($this->owner($type)->fresh()->updated_at->gt($before));
    }

    #[DataProvider('owners')]
    public function test_the_body_is_required_and_at_most_2000_characters(string $type): void
    {
        $member = $this->member('developer');

        $this->actingAs($member)->postJson($this->url($type), ['body' => '  '])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->actingAs($member)->postJson($this->url($type), ['body' => str_repeat('a', 2001)])->assertUnprocessable()->assertJsonValidationErrors('body');
    }
}
