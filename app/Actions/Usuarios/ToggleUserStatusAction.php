<?php

namespace App\Actions\Usuarios;

use App\Models\User;
use DomainException;

class ToggleUserStatusAction
{
    public function execute(User $user, ?User $currentUser = null): User
    {
        if ($currentUser && $currentUser->id === $user->id) {
            throw new DomainException('No puedes desactivar tu propia cuenta de usuario.');
        }

        $user->update([
            'activo' => ! $user->activo,
        ]);

        return $user;
    }
}
