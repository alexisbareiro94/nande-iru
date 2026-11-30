<?php

namespace App\Models;

use App\Enums\TasaIva;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogoServicio extends Model
{
    use Auditable, BelongsToTenant, HasFactory;

    protected $table = 'catalogo_servicios';

    protected $fillable = [
        'tenant_id',
        'categoria_id',
        'codigo',
        'nombre',
        'descripcion',
        'precio_base',
        'costo_operativo_estimado',
        'tasa_iva',
        'duracion_estimada_min',
        'activo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'precio_base' => 'decimal:2',
            'costo_operativo_estimado' => 'decimal:2',
            'tasa_iva' => TasaIva::class,
            'duracion_estimada_min' => 'integer',
            'activo' => 'boolean',
        ];
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function ordenItems(): HasMany
    {
        return $this->hasMany(OrdenItem::class);
    }
}
