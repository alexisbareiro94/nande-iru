<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CobroImputacion extends Model
{
    use BelongsToTenant, HasFactory;

    public $timestamps = false;

    protected $table = 'cobro_imputaciones';

    protected $fillable = [
        'tenant_id',
        'cobro_id',
        'orden_id',
        'factura_id',
        'monto_imputado',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monto_imputado' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function cobro(): BelongsTo
    {
        return $this->belongsTo(Cobro::class);
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class);
    }

    public function factura(): BelongsTo
    {
        return $this->belongsTo(Factura::class);
    }
}
