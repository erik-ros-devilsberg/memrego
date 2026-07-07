<?php

namespace Tests\Unit\Models;

use App\Models\SubmissionStatus;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests for the Submission lifecycle status value set. No DB, no HTTP.
 *
 * The dashboard is capture-only (always files as `new`); triage to `promoted` or
 * `declined` is an agent-surface power. There is no transition guard here — the
 * only rule is membership in a fixed set.
 */
class SubmissionStatusTest extends TestCase
{
    public function test_all_returns_exactly_the_three_known_statuses(): void
    {
        $this->assertSame(['new', 'promoted', 'declined'], SubmissionStatus::all());
    }

    public function test_constants_match_their_string_values(): void
    {
        $this->assertSame('new', SubmissionStatus::NEW);
        $this->assertSame('promoted', SubmissionStatus::PROMOTED);
        $this->assertSame('declined', SubmissionStatus::DECLINED);
    }

    public function test_all_has_no_duplicates(): void
    {
        $all = SubmissionStatus::all();
        $this->assertSame($all, array_values(array_unique($all)));
    }
}
