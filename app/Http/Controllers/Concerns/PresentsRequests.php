<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Resources\DashboardSubmissionResource;
use App\Models\Submission;
use Illuminate\Http\Request;

/**
 * The dashboard's read shape of a request (DashboardSubmissionResource), one
 * row everywhere it is returned: the requests endpoints and every story write
 * that changed the story's requests, so the SPA's store takes either.
 */
trait PresentsRequests
{
    /**
     * @return array<string, mixed>
     */
    protected function presentRequest(Request $request, Submission $submission): array
    {
        // A single request read or write hydrates here; a list hydrates once
        // with Submission::withRowFor().
        $viewer = $this->actor($request);
        if (! $submission->hasRow()) {
            $submission->loadRowFor($viewer->id);
        }

        return (new DashboardSubmissionResource($submission, $viewer))->resolve($request);
    }
}
