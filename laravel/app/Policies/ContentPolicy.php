<?php

namespace App\Policies;

use App\Models\User;

/** Site content: everyone in the panel can look, editors and administrators can change. */
class ContentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->canEdit();
    }

    public function update(User $user): bool
    {
        return $user->canEdit();
    }

    public function delete(User $user): bool
    {
        return $user->canEdit();
    }

    public function deleteAny(User $user): bool
    {
        return $user->canEdit();
    }

    public function reorder(User $user): bool
    {
        return $user->canEdit();
    }

    public function replicate(User $user): bool
    {
        return false;
    }

    public function restore(User $user): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
