<?php

namespace Tests\Unit\Models;

use App\Models\SubmissionType;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests for the Submission type value set. No DB, no HTTP.
 *
 * A submission is either a feature request or a bug report — no other types.
 */
class SubmissionTypeTest extends TestCase
{
    public function test_all_returns_exactly_feature_and_bug(): void
    {
        $this->assertSame(['feature', 'bug'], SubmissionType::all());
    }

    public function test_constants_match_their_string_values(): void
    {
        $this->assertSame('feature', SubmissionType::FEATURE);
        $this->assertSame('bug', SubmissionType::BUG);
    }
}
