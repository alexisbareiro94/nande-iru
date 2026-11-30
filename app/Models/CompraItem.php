<?php

namespace App\Models;

use App\Enums\TasaIva;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompraItem extends Model
{
    use HasFactory;

    protected $table = 'compra_items';

    protected $fillable = [
        'compra_id',
        'producto_id',
        'cantidad',
        'costo_unitario_compra',
        'tasa_iva',
        'subtotal',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:2',
            'costo_unitario_compra' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'tasa_iva' => TasaIva::class,
        ];
    }

    public function compra(): BelongsTo
    {
        return $this->belongsTo(Compra::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
