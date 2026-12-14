<?php

namespace App\Models;

use App\Enums\EstadoSesionCaja;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SesionCaja extends Model
{
    use Auditable, BelongsToTenant, HasFactory;

    protected $table = 'sesiones_caja';

    protected $fillable = [
        'tenant_id',
        'caja_id',
        'cajero_user_id',
        'fecha_apertura',
        'fecha_cierre',
        'monto_apertura_efectivo',
        'total_ingresos_efectivo',
        'total_ingresos_otros',
        'total_egresos_efectivo',
        'total_egresos_otros',
        'saldo_esperado_efectivo',
        'saldo_declarado_cierre',
        'diferencia_arqueo',
        'estado',
        'observaciones',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_apertura' => 'datetime',
            'fecha_cierre' => 'datetime',
            'monto_apertura_efectivo' => 'decimal:2',
            'total_ingresos_efectivo' => 'decimal:2',
            'total_ingresos_otros' => 'decimal:2',
            'total_egresos_efectivo' => 'decimal:2',
            'total_egresos_otros' => 'decimal:2',
            'saldo_esperado_efectivo' => 'decimal:2',
            'saldo_declarado_cierre' => 'decimal:2',
            'diferencia_arqueo' => 'decimal:2',
            'estado' => EstadoSesionCaja::class,
        ];
    }

    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class);
    }

    public function cajero(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cajero_user_id');
    }

    public function cobros(): HasMany
    {
        return $this->hasMany(Cobro::class);
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoCaja::class);
    }

    public function gastos(): HasMany
    {
        return $this->hasMany(GastoOperativo::class);
    }

    public function liquidaciones(): HasMany
    {
        return $this->hasMany(LiquidacionSalario::class);
    }
}
