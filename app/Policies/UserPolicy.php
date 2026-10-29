<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        // System admins (`is_admin = true`) manage every account.
        return $user->is_admin ? true : null;
    }

    /**
     * The list of every account is the admin's alone (via `before()`).
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * A user deletes their own account; only an admin deletes someone else's.
     */
    public function delete(User $user, User $target): bool
    {
        return $user->id === $target->id;
    }
}
