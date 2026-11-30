<?php

namespace App\Policies;

use App\Models\Presupuesto;
use App\Models\User;

class PresupuestoPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Presupuesto $presupuesto): bool
    {
        return (int) $user->tenant_id === (int) $presupuesto->tenant_id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin', 'jefe_taller', 'cajero', 'vendedor');
    }

    public function update(User $user, Presupuesto $presupuesto): bool
    {
        return (int) $user->tenant_id === (int) $presupuesto->tenant_id
            && $user->hasRole('admin', 'jefe_taller', 'cajero', 'vendedor');
    }

    public function delete(User $user, Presupuesto $presupuesto): bool
    {
        return (int) $user->tenant_id === (int) $presupuesto->tenant_id
            && $user->hasRole('admin', 'jefe_taller');
    }

    public function convert(User $user, Presupuesto $presupuesto): bool
    {
        return (int) $user->tenant_id === (int) $presupuesto->tenant_id
            && $user->hasRole('admin', 'jefe_taller', 'cajero', 'vendedor');
    }
}
