<?php

namespace App\Models;

use App\Enums\TipoMovimientoStock;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MovimientoStock extends Model
{
    use BelongsToTenant, HasFactory;

    public $timestamps = false;

    protected $table = 'movimientos_stock';

    protected $fillable = [
        'tenant_id',
        'producto_id',
        'tipo',
        'cantidad',
        'stock_resultante',
        'costo_unitario_momento',
        'origen_type',
        'origen_id',
        'motivo',
        'created_by',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoMovimientoStock::class,
            'cantidad' => 'decimal:2',
            'stock_resultante' => 'decimal:2',
            'costo_unitario_momento' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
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
