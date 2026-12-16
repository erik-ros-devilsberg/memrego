<?php

namespace App\Policies;

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * An agent token as a whole, whatever projects it is on. What happens to it on
 * one project is ProjectPolicy's.
 */
class AgentTokenPolicy
{
    /**
     * Renaming it (the agent's name): its owner alone, not an admin either.
     */
    public function rename(User $user, PersonalAccessToken $token): bool
    {
        return $token->tokenable_type === User::class && $token->tokenable_id === $user->id;
    }

    /**
     * Revoking it, on every project: its owner, or an admin.
     */
    public function revoke(User $user, PersonalAccessToken $token): bool
    {
        return $user->is_admin || $this->rename($user, $token);
    }
}
