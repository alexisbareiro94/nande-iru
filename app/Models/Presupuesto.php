<?php

namespace App\Models;

use App\Enums\EstadoPresupuesto;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Presupuesto extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'presupuestos';

    protected $fillable = [
        'tenant_id',
        'numero_presupuesto',
        'cliente_id',
        'nombre_cliente',
        'telefono_cliente',
        'email_cliente',
        'vehiculo_id',
        'vehiculo_info',
        'vendedor_id',
        'created_by',
        'fecha_emision',
        'dias_validez',
        'fecha_vencimiento',
        'estado',
        'orden_id',
        'subtotal_bruto',
        'descuento_total',
        'total_gravado_10',
        'total_iva_10',
        'total_gravado_5',
        'total_iva_5',
        'total_exento',
        'total_neto_sin_iva',
        'total_general',
        'observaciones',
        'converted_at',
        'converted_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_emision' => 'date',
            'fecha_vencimiento' => 'date',
            'converted_at' => 'datetime',
            'estado' => EstadoPresupuesto::class,
            'dias_validez' => 'integer',
            'subtotal_bruto' => 'decimal:2',
            'descuento_total' => 'decimal:2',
            'total_gravado_10' => 'decimal:2',
            'total_iva_10' => 'decimal:2',
            'total_gravado_5' => 'decimal:2',
            'total_iva_5' => 'decimal:2',
            'total_exento' => 'decimal:2',
            'total_neto_sin_iva' => 'decimal:2',
            'total_general' => 'decimal:2',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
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

    public function convertedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'converted_by');
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PresupuestoItem::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
