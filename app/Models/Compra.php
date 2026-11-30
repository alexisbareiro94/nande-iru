<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Compra extends Model
{
    use Auditable, BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'proveedor_id',
        'nro_factura_compra',
        'fecha_compra',
        'condicion_compra',
        'fecha_vencimiento',
        'estado_pago',
        'subtotal_neto',
        'monto_iva',
        'total',
        'monto_pagado',
        'saldo_pendiente',
        'estado',
        'created_by',
        'anulado_by',
        'anulado_at',
        'anulacion_motivo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_compra' => 'date',
            'fecha_vencimiento' => 'date',
            'subtotal_neto' => 'decimal:2',
            'monto_iva' => 'decimal:2',
            'total' => 'decimal:2',
            'monto_pagado' => 'decimal:2',
            'saldo_pendiente' => 'decimal:2',
            'anulado_at' => 'datetime',
        ];
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function anulador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulado_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CompraItem::class);
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(PagoProveedor::class);
    }

    public function isAnulada(): bool
    {
        return $this->estado === 'anulada';
    }

    public function isCredito(): bool
    {
        return $this->condicion_compra === 'credito';
    }

    public function isPagada(): bool
    {
        return $this->estado_pago === 'pagado';
    }
}
