<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Submission;
use Illuminate\Support\Arr;

/**
 * Per-field authorization for a submission update, shared by the human and agent
 * submission controllers so both surfaces apply the same split: `triage` for the
 * status and the covering story (product owner), `update` for the content
 * (submitter or product owner). A payload that mixes both needs both; an empty
 * one still needs `update`, so it is never an unchecked write.
 */
trait AuthorizesSubmissionFields
{
    /**
     * @param  array<string, mixed>  $fields
     */
    protected function authorizeSubmissionFields(Submission $submission, array $fields): void
    {
        $triageFields = ['status', 'user_story_id'];

        $triaging = Arr::only($fields, $triageFields) !== [];

        if ($triaging) {
            $this->authorize('triage', $submission);
        }

        if (! $triaging || Arr::except($fields, $triageFields) !== []) {
            $this->authorize('update', $submission);
        }
    }
}
