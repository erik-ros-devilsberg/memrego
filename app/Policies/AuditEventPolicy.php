<?php

namespace App\Policies;

use App\Models\User;

/**
 * The audit trail is the admin's alone, and read only: there is no ability
 * to change or delete an event.
 */
class AuditEventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_admin;
    }
}
