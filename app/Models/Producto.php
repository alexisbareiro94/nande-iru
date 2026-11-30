<?php

namespace App\Models;

use App\Enums\TasaIva;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Producto extends Model
{
    use Auditable, BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'categoria_id',
        'marca_id',
        'proveedor_habitual_id',
        'codigo_sku',
        'nombre',
        'medida_cubierta',
        'especificaciones',
        'costo_unitario_actual',
        'precio_venta_sugerido',
        'tasa_iva',
        'stock_actual',
        'stock_minimo',
        'activo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'especificaciones' => 'array',
            'costo_unitario_actual' => 'decimal:2',
            'precio_venta_sugerido' => 'decimal:2',
            'stock_actual' => 'decimal:2',
            'stock_minimo' => 'decimal:2',
            'tasa_iva' => TasaIva::class,
            'activo' => 'boolean',
        ];
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function marca(): BelongsTo
    {
        return $this->belongsTo(Marca::class);
    }

    public function proveedorHabitual(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'proveedor_habitual_id');
    }

    public function movimientosStock(): HasMany
    {
        return $this->hasMany(MovimientoStock::class);
    }

    public function ordenItems(): HasMany
    {
        return $this->hasMany(OrdenItem::class);
    }
}
