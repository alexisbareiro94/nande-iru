<?php

namespace App\Models;

use App\Enums\MetodoPago;
use App\Enums\TipoLiquidacionSalario;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiquidacionSalario extends Model
{
    use Auditable, BelongsToTenant, HasFactory;

    protected $table = 'liquidaciones_salarios';

    protected $fillable = [
        'tenant_id',
        'empleado_id',
        'sesion_caja_id',
        'periodo_anio',
        'periodo_mes',
        'tipo',
        'fecha_pago',
        'monto',
        'metodo_pago',
        'observaciones',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_pago' => 'date',
            'monto' => 'decimal:2',
            'periodo_anio' => 'integer',
            'periodo_mes' => 'integer',
            'tipo' => TipoLiquidacionSalario::class,
            'metodo_pago' => MetodoPago::class,
        ];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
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
