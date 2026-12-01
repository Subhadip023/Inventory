<?php

namespace App\Policies;

use App\Models\User;

/**
 * Rules for managing user accounts from the /users screens.
 *
 * - Superadmin can manage everyone except deleting another superadmin.
 * - A regular user can manage themselves and the users they added.
 * - Nobody but a superadmin can touch a superadmin account.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return true; // the listing itself is scoped in the controller
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, User $target): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }
        if ($target->isSuperAdmin()) {
            return false;
        }

        return $user->id === $target->id || (int) $target->added_by === $user->id;
    }

    public function delete(User $user, User $target): bool
    {
        if ($target->isSuperAdmin() || $user->id === $target->id) {
            return false; // self-deletion goes through /profile with password confirmation
        }
        if ($user->isSuperAdmin()) {
            return true;
        }

        return (int) $target->added_by === $user->id;
    }
}
