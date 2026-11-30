<?php

namespace App\Models;

use App\Enums\MetodoPago;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CobroMetodo extends Model
{
    use HasFactory;

    protected $table = 'cobro_metodos';

    protected $fillable = [
        'cobro_id',
        'metodo_pago',
        'monto',
        'referencia_comprobante',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metodo_pago' => MetodoPago::class,
            'monto' => 'decimal:2',
        ];
    }

    public function cobro(): BelongsTo
    {
        return $this->belongsTo(Cobro::class);
    }
}
