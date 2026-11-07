<?php

namespace App\Policies;

use App\Models\Installation;
use App\Models\User;

class InstallationPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        // System admins (`is_admin = true`) run the installation.
        return $user->is_admin ? true : null;
    }

    /**
     * Anyone signed in reads the brand; the shell shows it to everyone anyway.
     */
    public function view(User $user, Installation $installation): bool
    {
        return true;
    }

    /**
     * Anyone signed in licenses it, by a code or a (mocked) payment: paying is
     * not an admin's job. Removing a license is an update.
     */
    public function license(User $user, Installation $installation): bool
    {
        return true;
    }

    /**
     * Only an admin changes it (via `before()`).
     */
    public function update(User $user, Installation $installation): bool
    {
        return false;
    }
}
