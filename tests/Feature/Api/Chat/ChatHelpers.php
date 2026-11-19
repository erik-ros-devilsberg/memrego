<?php

namespace Tests\Feature\Api\Chat;

use App\Models\ChatMessage;
use App\Models\Project;
use App\Models\User;
use App\Support\TokenScope;
use Laravel\Sanctum\PersonalAccessToken;

trait ChatHelpers
{
    private function member(string $role, Project $project): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $project->users()->attach($user->id, ['role' => $role]);

        return $user;
    }

    /**
     * @param  list<Project>  $projects
     */
    private function token(User $user, array $projects, string $name = 'agent'): PersonalAccessToken
    {
        return $user->createToken($name, array_map(fn (Project $project) => TokenScope::ability($project), $projects))->accessToken;
    }

    private function message(Project $project, PersonalAccessToken $token, string $sender, string $body, ?string $readAt = null): ChatMessage
    {
        return ChatMessage::create([
            'project_id' => $project->id,
            'token_id' => $token->id,
            'sender' => $sender,
            'body' => $body,
            'read_at' => $readAt,
        ]);
    }
}
