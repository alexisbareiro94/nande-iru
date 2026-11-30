<?php

namespace App\Models;

use App\Enums\RolUsuario;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use BelongsToTenant, HasFactory, Notifiable;

    protected $fillable = [
        'tenant_id',
        'name',
        'username',
        'email',
        'password',
        'rol',
        'activo',
        'ultimo_acceso_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'ultimo_acceso_at' => 'datetime',
            'password' => 'hashed',
            'rol' => RolUsuario::class,
            'activo' => 'boolean',
        ];
    }

    public function empleado(): HasOne
    {
        return $this->hasOne(Empleado::class);
    }

    public function isAdmin(): bool
    {
        return $this->rol === RolUsuario::Admin;
    }

    public function isCajero(): bool
    {
        return $this->rol === RolUsuario::Cajero;
    }

    public function isJefeTaller(): bool
    {
        return $this->rol === RolUsuario::JefeTaller;
    }

    public function isVendedor(): bool
    {
        return $this->rol === RolUsuario::Vendedor;
    }

    public function isLectura(): bool
    {
        return $this->rol === RolUsuario::Lectura;
    }

    public function canMutateOperationalCatalogs(): bool
    {
        return $this->isAdmin() || $this->isJefeTaller();
    }

    public function hasRole(RolUsuario|string ...$roles): bool
    {
        $currentRole = $this->rol instanceof RolUsuario ? $this->rol->value : (string) $this->rol;

        foreach ($roles as $role) {
            $expectedRole = $role instanceof RolUsuario ? $role->value : (string) $role;
            if ($currentRole === $expectedRole) {
                return true;
            }
        }

        return false;
    }
}
