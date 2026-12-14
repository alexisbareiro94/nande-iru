<?php

namespace App\Models;

use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\OrigenOrden;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Orden extends Model
{
    use Auditable, BelongsToTenant, HasAttachments, HasFactory;

    protected $table = 'ordenes';

    protected $fillable = [
        'tenant_id',
        'numero_orden',
        'cliente_id',
        'cliente_facturacion_id',
        'vehiculo_id',
        'vendedor_id',
        'origen',
        'fecha_emision',
        'estado_operativo',
        'estado_pago',
        'estado_facturacion',
        'acumulado_facturacion_at',
        'subtotal_bruto',
        'descuento_total',
        'total_gravado_10',
        'total_iva_10',
        'total_gravado_5',
        'total_iva_5',
        'total_exento',
        'total_neto_sin_iva',
        'total_general',
        'costo_total_historico',
        'monto_pagado',
        'saldo_pendiente',
        'observaciones',
        'created_by',
        'anulacion_motivo',
        'anulado_by',
        'anulado_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_emision' => 'datetime',
            'acumulado_facturacion_at' => 'datetime',
            'anulado_at' => 'datetime',
            'origen' => OrigenOrden::class,
            'estado_operativo' => EstadoOperativoOrden::class,
            'estado_pago' => EstadoPagoOrden::class,
            'estado_facturacion' => EstadoFacturacion::class,
            'subtotal_bruto' => 'decimal:2',
            'descuento_total' => 'decimal:2',
            'total_gravado_10' => 'decimal:2',
            'total_iva_10' => 'decimal:2',
            'total_gravado_5' => 'decimal:2',
            'total_iva_5' => 'decimal:2',
            'total_exento' => 'decimal:2',
            'total_neto_sin_iva' => 'decimal:2',
            'total_general' => 'decimal:2',
            'costo_total_historico' => 'decimal:2',
            'monto_pagado' => 'decimal:2',
            'saldo_pendiente' => 'decimal:2',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function clienteFacturacion(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_facturacion_id');
    }

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class);
    }

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'vendedor_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function anulador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulado_by');
    }

    public function ordenTrabajo(): HasOne
    {
        return $this->hasOne(OrdenTrabajo::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrdenItem::class);
    }

    public function facturas(): BelongsToMany
    {
        return $this->belongsToMany(Factura::class, 'factura_ordenes')
            ->withPivot('monto_facturado', 'created_at');
    }

    public function facturaOrdenes(): HasMany
    {
        return $this->hasMany(FacturaOrden::class);
    }

    public function imputaciones(): HasMany
    {
        return $this->hasMany(CobroImputacion::class);
    }
}
