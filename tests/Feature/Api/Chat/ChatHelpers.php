<?php

namespace Tests\Feature\Api\Chat;

use App\Models\ChatMessage;
use App\Models\Project;
use App\Models\User;
use App\Support\TokenScope;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Shared fixtures for the project chat tests: members, agent tokens and
 * messages from either.
 */
trait ChatHelpers
{
    private function member(string $role, Project $project, string $name = 'Member'): User
    {
        $user = User::factory()->create(['is_admin' => false, 'name' => $name]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    private function token(User $user, Project $project, string $name = 'agent'): PersonalAccessToken
    {
        return $user->createToken($name, [TokenScope::ability($project)])->accessToken;
    }

    /**
     * A message in the project's chat: from a person, or from an agent token.
     */
    private function said(Project $project, User|PersonalAccessToken $from, string $body): ChatMessage
    {
        return ChatMessage::create($from instanceof User
            ? ['project_id' => $project->id, 'user_id' => $from->id, 'sender' => 'human', 'body' => $body]
            : ['project_id' => $project->id, 'user_id' => $from->tokenable_id, 'token_id' => $from->id, 'agent_name' => $from->name, 'sender' => 'agent', 'body' => $body]);
    }
}
