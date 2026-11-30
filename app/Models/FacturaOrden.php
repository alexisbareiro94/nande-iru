<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacturaOrden extends Model
{
    use BelongsToTenant, HasFactory;

    public $timestamps = false;

    protected $table = 'factura_ordenes';

    protected $fillable = [
        'tenant_id',
        'factura_id',
        'orden_id',
        'monto_facturado',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monto_facturado' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function factura(): BelongsTo
    {
        return $this->belongsTo(Factura::class);
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class);
    }
}
