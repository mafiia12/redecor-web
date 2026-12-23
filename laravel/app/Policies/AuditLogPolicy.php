<?php

namespace App\Policies;

use App\Models\User;

class AuditLogPolicy extends RegisterPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user): bool
    {
        return $user->isAdmin();
    }
}
