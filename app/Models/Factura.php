<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Factura extends Model
{
    use Auditable, BelongsToTenant, HasAttachments, HasFactory;

    protected $appends = [
        'nro_completo',
    ];

    protected $fillable = [
        'tenant_id',
        'cliente_id',
        'timbrado_id',
        'timbrado',
        'establecimiento',
        'punto_expedicion',
        'numero_factura',
        'fecha_emision',
        'condicion_venta',
        'razon_social_impresa',
        'ruc_ci_impreso',
        'total_gravado_10',
        'total_iva_10',
        'total_gravado_5',
        'total_iva_5',
        'total_exento',
        'total_iva',
        'total_factura',
        'estado',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_emision' => 'date',
            'total_gravado_10' => 'decimal:2',
            'total_iva_10' => 'decimal:2',
            'total_gravado_5' => 'decimal:2',
            'total_iva_5' => 'decimal:2',
            'total_exento' => 'decimal:2',
            'total_iva' => 'decimal:2',
            'total_factura' => 'decimal:2',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function timbradoTalonario(): BelongsTo
    {
        return $this->belongsTo(Timbrado::class, 'timbrado_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function ordenes(): BelongsToMany
    {
        return $this->belongsToMany(Orden::class, 'factura_ordenes')
            ->withPivot('monto_facturado', 'created_at');
    }

    public function facturaOrdenes(): HasMany
    {
        return $this->hasMany(FacturaOrden::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(FacturaItem::class);
    }

    public function imputaciones(): HasMany
    {
        return $this->hasMany(CobroImputacion::class);
    }

    public function getNroCompletoAttribute(): string
    {
        return "{$this->establecimiento}-{$this->punto_expedicion}-{$this->numero_factura}";
    }
}
