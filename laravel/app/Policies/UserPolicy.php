<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy extends AdminPolicy
{
    /** Nobody deletes their own account, so the site always keeps an administrator. */
    public function delete(User $user, ?User $target = null): bool
    {
        return $user->isAdmin() && $user->id !== $target?->id;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
