<?php

namespace App\Models;

use App\Enums\TipoCliente;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Cliente extends Model
{
    use Auditable, BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'nombre_razon_social',
        'tipo_cliente',
        'ruc_ci',
        'telefono',
        'email',
        'direccion',
        'permite_cuenta_corriente',
        'limite_credito',
        'saldo_pendiente_cache',
        'notas',
        'activo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo_cliente' => TipoCliente::class,
            'permite_cuenta_corriente' => 'boolean',
            'limite_credito' => 'decimal:2',
            'saldo_pendiente_cache' => 'decimal:2',
            'activo' => 'boolean',
        ];
    }

    public function vehiculos(): HasMany
    {
        return $this->hasMany(Vehiculo::class, 'cliente_id');
    }

    public function vehiculosAtendidos(): HasMany
    {
        return $this->hasMany(Vehiculo::class, 'mecanico_id');
    }

    public function ordenes(): HasMany
    {
        return $this->hasMany(Orden::class);
    }

    public function ordenesFacturacion(): HasMany
    {
        return $this->hasMany(Orden::class, 'cliente_facturacion_id');
    }

    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class);
    }

    public function cobros(): HasMany
    {
        return $this->hasMany(Cobro::class);
    }
}
