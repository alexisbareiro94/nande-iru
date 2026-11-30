<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Proveedor extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'proveedores';

    protected $fillable = [
        'tenant_id',
        'razon_social',
        'ruc',
        'telefono',
        'email',
        'direccion',
        'datos_bancarios',
        'dias_credito_habitual',
        'limite_credito',
        'saldo_pendiente_cache',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'datos_bancarios' => 'array',
            'dias_credito_habitual' => 'integer',
            'limite_credito' => 'decimal:2',
            'saldo_pendiente_cache' => 'decimal:2',
        ];
    }

    public function contactos(): HasMany
    {
        return $this->hasMany(ProveedorContacto::class);
    }

    public function compras(): HasMany
    {
        return $this->hasMany(Compra::class);
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(PagoProveedor::class);
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class, 'proveedor_habitual_id');
    }
}
