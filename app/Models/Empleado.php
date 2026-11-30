<?php

namespace App\Models;

use App\Enums\CargoEmpleado;
use App\Enums\ModalidadPagoEmpleado;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Empleado extends Model
{
    use Auditable, BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'nombre_completo',
        'documento_ci',
        'telefono',
        'cargo',
        'modalidad_pago',
        'salario_base',
        'porcentaje_comision',
        'fecha_ingreso',
        'activo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cargo' => CargoEmpleado::class,
            'modalidad_pago' => ModalidadPagoEmpleado::class,
            'salario_base' => 'decimal:2',
            'porcentaje_comision' => 'decimal:2',
            'fecha_ingreso' => 'date',
            'activo' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function liquidaciones(): HasMany
    {
        return $this->hasMany(LiquidacionSalario::class);
    }

    public function ordenesTrabajo(): HasMany
    {
        return $this->hasMany(OrdenTrabajo::class, 'tecnico_principal_id');
    }

    public function serviciosEjecutados(): HasMany
    {
        return $this->hasMany(OrdenItem::class, 'tecnico_ejecutor_id');
    }

    public function ordenesComoVendedor(): HasMany
    {
        return $this->hasMany(Orden::class, 'vendedor_id');
    }
}
