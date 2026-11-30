<?php

namespace App\Policies;

use App\Models\Auditoria;
use App\Models\User;

class AuditoriaPolicy
{
    /**
     * Determine whether the user can view any audit logs.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Determine whether the user can view the specific audit log.
     */
    public function view(User $user, Auditoria $auditoria): bool
    {
        return $user->isAdmin() && (int) $user->tenant_id === (int) $auditoria->tenant_id;
    }
}
