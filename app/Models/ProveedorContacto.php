<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProveedorContacto extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'proveedor_contactos';

    protected $fillable = [
        'tenant_id',
        'proveedor_id',
        'nombre',
        'telefono',
        'email',
        'cargo',
    ];

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }
}
