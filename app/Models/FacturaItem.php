<?php

namespace App\Models;

use App\Enums\TasaIva;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacturaItem extends Model
{
    use HasFactory;

    protected $table = 'factura_items';

    protected $fillable = [
        'factura_id',
        'orden_item_id',
        'descripcion',
        'cantidad',
        'precio_unitario',
        'tasa_iva',
        'monto_exento',
        'monto_gravado_5',
        'monto_gravado_10',
        'subtotal',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:2',
            'precio_unitario' => 'decimal:2',
            'monto_exento' => 'decimal:2',
            'monto_gravado_5' => 'decimal:2',
            'monto_gravado_10' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'tasa_iva' => TasaIva::class,
        ];
    }

    public function factura(): BelongsTo
    {
        return $this->belongsTo(Factura::class);
    }

    public function ordenItem(): BelongsTo
    {
        return $this->belongsTo(OrdenItem::class);
    }
}
