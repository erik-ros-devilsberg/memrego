<?php

namespace Tests\Unit\Models;

use App\Models\Submission;
use App\Models\SubmissionStatus;
use Tests\TestCase;

/**
 * Pure tests for Submission's `isNew()` helper — no DB. We build the model with
 * `new Submission([...])` rather than a factory: `isNew()` reads only `status`,
 * and a factory would persist its belongsTo defaults (project/user) to the DB,
 * which — without RefreshDatabase — would leak rows into other tests. `isNew()`
 * is the gate the policy and the agent triage surface lean on, so both branches
 * are pinned here at the source.
 */
class SubmissionTest extends TestCase
{
    public function test_is_new_is_true_for_a_new_submission(): void
    {
        $submission = new Submission(['status' => SubmissionStatus::NEW]);

        $this->assertTrue($submission->isNew());
    }

    public function test_is_new_is_false_once_promoted_or_declined(): void
    {
        $promoted = new Submission(['status' => SubmissionStatus::PROMOTED]);
        $declined = new Submission(['status' => SubmissionStatus::DECLINED]);

        $this->assertFalse($promoted->isNew());
        $this->assertFalse($declined->isNew());
    }
}
