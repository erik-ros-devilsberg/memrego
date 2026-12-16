<?php

namespace Tests\Feature\Api\StoryComments;

use App\Models\Project;
use App\Models\StoryComment;
use App\Models\User;
use App\Models\UserStory;
use App\Support\AgentToken;

/**
 * Shared fixtures for the story-comment controller tests, split by action.
 */
trait StoryCommentHelpers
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

    private function story(Project $project): UserStory
    {
        return UserStory::factory()->create(['project_id' => $project->id]);
    }

    private function commentBy(User $author, UserStory $story, string $body = 'A thought'): StoryComment
    {
        return $story->comments()->create(['user_id' => $author->id, 'body' => $body]);
    }

    /**
     * @return array<string, string|int>
     */
    private function params(Project $project, UserStory $story, ?StoryComment $comment = null): array
    {
        return array_filter([
            'project' => $project->slug,
            'story' => $story->slug,
            'comment' => $comment?->id,
        ]);
    }

    private function bearer(User $user, Project $project): string
    {
        return AgentToken::mint($user, 'agent', [$project])->plainTextToken;
    }
}
