<?php

namespace App\Models;

use App\Enums\MetodoPago;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MovimientoCaja extends Model
{
    use BelongsToTenant, HasFactory;

    public $timestamps = false;

    protected $table = 'movimientos_caja';

    protected $fillable = [
        'tenant_id',
        'sesion_caja_id',
        'tipo',
        'categoria_movimiento',
        'metodo_pago',
        'monto',
        'concepto',
        'origen_type',
        'origen_id',
        'created_by',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'metodo_pago' => MetodoPago::class,
            'created_at' => 'datetime',
        ];
    }

    public function sesionCaja(): BelongsTo
    {
        return $this->belongsTo(SesionCaja::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function origen(): MorphTo
    {
        return $this->morphTo();
    }
}
