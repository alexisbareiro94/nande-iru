<?php

namespace App\Models;

use App\Enums\MetodoPago;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cobro extends Model
{
    use Auditable, BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'sesion_caja_id',
        'cliente_id',
        'numero_recibo',
        'fecha_cobro',
        'monto_total_cobrado',
        'estado',
        'metodo_devolucion',
        'referencia_devolucion',
        'anulacion_motivo',
        'anulado_by',
        'anulado_at',
        'observaciones',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_cobro' => 'datetime',
            'anulado_at' => 'datetime',
            'metodo_devolucion' => MetodoPago::class,
            'monto_total_cobrado' => 'decimal:2',
        ];
    }

    public function sesionCaja(): BelongsTo
    {
        return $this->belongsTo(SesionCaja::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function anulador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulado_by');
    }

    public function metodos(): HasMany
    {
        return $this->hasMany(CobroMetodo::class);
    }

    public function imputaciones(): HasMany
    {
        return $this->hasMany(CobroImputacion::class);
    }
}
