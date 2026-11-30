<?php

namespace App\Policies;

use App\Models\Orden;
use App\Models\User;

class OrdenPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Orden $orden): bool
    {
        return (int) $user->tenant_id === (int) $orden->tenant_id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isJefeTaller() || $user->isCajero() || $user->hasRole('vendedor');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Orden $orden): bool
    {
        return (int) $user->tenant_id === (int) $orden->tenant_id
            && ($user->isAdmin() || $user->isJefeTaller());
    }

    /**
     * Determine whether the user can complete a workshop work order.
     */
    public function complete(User $user, Orden $orden): bool
    {
        return (int) $user->tenant_id === (int) $orden->tenant_id
            && ($user->isAdmin() || $user->isJefeTaller());
    }

    /**
     * Determine whether the user can cancel the model.
     */
    public function cancel(User $user, Orden $orden): bool
    {
        return (int) $user->tenant_id === (int) $orden->tenant_id
            && ($user->isAdmin() || $user->isJefeTaller());
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Orden $orden): bool
    {
        return (int) $user->tenant_id === (int) $orden->tenant_id
            && $user->isAdmin();
    }
}
