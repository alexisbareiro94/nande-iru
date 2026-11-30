<?php

namespace App\Models;

use App\Enums\TasaIva;
use App\Enums\TipoItem;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrdenItem extends Model
{
    use BelongsToTenant, HasAttachments, HasFactory;

    protected $table = 'orden_items';

    protected $fillable = [
        'tenant_id',
        'orden_id',
        'tipo_item',
        'producto_id',
        'catalogo_servicio_id',
        'tecnico_ejecutor_id',
        'descripcion_historica',
        'cantidad',
        'precio_unitario_con_iva',
        'descuento_monto',
        'precio_final_unitario',
        'costo_unitario_historico',
        'tasa_iva',
        'subtotal_bruto',
        'subtotal_iva',
        'subtotal_neto_sin_iva',
        'costo_total_historico',
        'utilidad_bruta_con_iva',
        'utilidad_bruta_sin_iva',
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
            'costo_unitario_historico' => 'decimal:2',
            'subtotal_bruto' => 'decimal:2',
            'subtotal_iva' => 'decimal:2',
            'subtotal_neto_sin_iva' => 'decimal:2',
            'costo_total_historico' => 'decimal:2',
            'utilidad_bruta_con_iva' => 'decimal:2',
            'utilidad_bruta_sin_iva' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Orden, $this>
     */
    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class);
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

    public function tecnicoEjecutor(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'tecnico_ejecutor_id');
    }

    public function facturaItems(): HasMany
    {
        return $this->hasMany(FacturaItem::class);
    }
}
