<?php

namespace App\Models;

use App\Enums\TasaIva;
use App\Enums\TipoItem;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PresupuestoItem extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'presupuesto_items';

    protected $fillable = [
        'tenant_id',
        'presupuesto_id',
        'tipo_item',
        'producto_id',
        'catalogo_servicio_id',
        'descripcion',
        'cantidad',
        'precio_unitario_con_iva',
        'descuento_monto',
        'precio_final_unitario',
        'tasa_iva',
        'subtotal_bruto',
        'subtotal_iva',
        'subtotal_neto_sin_iva',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo_item' => TipoItem::class,
            'tasa_iva' => TasaIva::class,
            'cantidad' => 'decimal:2',
            'precio_unitario_con_iva' => 'decimal:2',
            'descuento_monto' => 'decimal:2',
            'precio_final_unitario' => 'decimal:2',
            'subtotal_bruto' => 'decimal:2',
            'subtotal_iva' => 'decimal:2',
            'subtotal_neto_sin_iva' => 'decimal:2',
        ];
    }

    public function presupuesto(): BelongsTo
    {
        return $this->belongsTo(Presupuesto::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(CatalogoServicio::class, 'catalogo_servicio_id');
    }

    public function catalogoServicio(): BelongsTo
    {
        return $this->belongsTo(CatalogoServicio::class, 'catalogo_servicio_id');
    }
}
