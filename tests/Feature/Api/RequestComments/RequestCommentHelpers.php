<?php

namespace Tests\Feature\Api\RequestComments;

use App\Models\Project;
use App\Models\Submission;
use App\Models\SubmissionComment;
use App\Models\User;
use App\Support\AgentToken;

/**
 * Shared fixtures for the request-comment controller tests, split by action.
 */
trait RequestCommentHelpers
{
    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
    }

    private function outsider(): User
    {
        return User::factory()->create(['is_admin' => false, 'two_factor_confirmed_at' => now()]);
    }

    private function request(Project $project): Submission
    {
        return Submission::factory()->create(['project_id' => $project->id]);
    }

    private function commentBy(User $author, Submission $submission, string $body = 'A thought'): SubmissionComment
    {
        return $submission->comments()->create(['user_id' => $author->id, 'body' => $body]);
    }

    /**
     * @return array<string, string|int>
     */
    private function params(Project $project, Submission $submission, ?SubmissionComment $comment = null): array
    {
        return array_filter([
            'project' => $project->slug,
            'submission' => $submission->id,
            'comment' => $comment?->id,
        ]);
    }

    private function bearer(User $user, Project $project): string
    {
        return AgentToken::mint($user, 'agent', [$project])->plainTextToken;
    }
}
