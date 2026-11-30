<?php

namespace App\Policies;

use App\Models\Compra;
use App\Models\User;

class CompraPolicy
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
    public function view(User $user, Compra $compra): bool
    {
        return (int) $user->tenant_id === (int) $compra->tenant_id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->canMutateOperationalCatalogs();
    }

    /**
     * Determine whether the user can cancel the model.
     */
    public function cancel(User $user, Compra $compra): bool
    {
        return (int) $user->tenant_id === (int) $compra->tenant_id
            && $user->canMutateOperationalCatalogs()
            && $compra->estado !== 'anulada';
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Compra $compra): bool
    {
        return $this->cancel($user, $compra);
    }
}
