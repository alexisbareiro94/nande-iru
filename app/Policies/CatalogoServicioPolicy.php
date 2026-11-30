<?php

namespace App\Policies;

use App\Models\CatalogoServicio;
use App\Models\User;

class CatalogoServicioPolicy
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
    public function view(User $user, CatalogoServicio $servicio): bool
    {
        return (int) $user->tenant_id === (int) $servicio->tenant_id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->canMutateOperationalCatalogs();
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, CatalogoServicio $servicio): bool
    {
        return (int) $user->tenant_id === (int) $servicio->tenant_id
            && $user->canMutateOperationalCatalogs();
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, CatalogoServicio $servicio): bool
    {
        return (int) $user->tenant_id === (int) $servicio->tenant_id
            && $user->canMutateOperationalCatalogs();
    }
}
