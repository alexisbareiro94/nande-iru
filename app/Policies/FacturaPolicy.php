<?php

namespace App\Policies;

use App\Models\Factura;
use App\Models\User;

class FacturaPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isCajero();
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Factura $factura): bool
    {
        return (int) $user->tenant_id === (int) $factura->tenant_id
            && ($user->isAdmin() || $user->isCajero());
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isCajero();
    }

    /**
     * Determine whether the user can consolidate pending orders into an invoice.
     */
    public function consolidate(User $user): bool
    {
        return $user->isAdmin() || $user->isCajero();
    }

    /**
     * Determine whether the user can void/cancel an invoice. Only Admin can void tax invoices.
     */
    public function void(User $user, Factura $factura): bool
    {
        return (int) $user->tenant_id === (int) $factura->tenant_id
            && $user->isAdmin();
    }
}
