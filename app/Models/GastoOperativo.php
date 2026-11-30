<?php

namespace App\Models;

use App\Enums\EstadoGastoOperativo;
use App\Enums\MetodoPago;
use App\Enums\TasaIva;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GastoOperativo extends Model
{
    use Auditable, BelongsToTenant, HasAttachments, HasFactory;

    protected $table = 'gastos_operativos';

    protected $fillable = [
        'tenant_id',
        'categoria_gasto_id',
        'proveedor_id',
        'sesion_caja_id',
        'fecha_gasto',
        'nro_comprobante',
        'descripcion',
        'tasa_iva',
        'monto_total',
        'monto_iva_credito',
        'monto_neto_sin_iva',
        'metodo_pago',
        'estado',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_gasto' => 'date',
            'monto_total' => 'decimal:2',
            'monto_iva_credito' => 'decimal:2',
            'monto_neto_sin_iva' => 'decimal:2',
            'tasa_iva' => TasaIva::class,
            'metodo_pago' => MetodoPago::class,
            'estado' => EstadoGastoOperativo::class,
        ];
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaGasto::class, 'categoria_gasto_id');
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function sesionCaja(): BelongsTo
    {
        return $this->belongsTo(SesionCaja::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
