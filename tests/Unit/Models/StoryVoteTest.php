<?php

namespace Tests\Unit\Models;

use App\Models\StoryVote;
use Tests\TestCase;

/**
 * Pure tests for StoryVote's `direction()` helper — no DB. It maps the stored
 * signed value onto the up/down vocabulary the API and SPA speak; both branches
 * are pinned here at the source.
 */
class StoryVoteTest extends TestCase
{
    public function test_direction_reads_up_for_a_positive_vote(): void
    {
        $vote = new StoryVote(['value' => StoryVote::UP]);

        $this->assertSame('up', $vote->direction());
    }

    public function test_direction_reads_down_for_a_negative_vote(): void
    {
        $vote = new StoryVote(['value' => StoryVote::DOWN]);

        $this->assertSame('down', $vote->direction());
    }
}
