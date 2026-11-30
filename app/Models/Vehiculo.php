<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehiculo extends Model
{
    use Auditable, BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'cliente_id',
        'mecanico_id',
        'mecanico_nombre',
        'mecanico_telefono',
        'marca_id',
        'patente',
        'modelo',
        'anio',
        'color',
        'medida_cubierta_habitual',
        'kilometraje_actual',
        'observaciones',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'anio' => 'integer',
            'kilometraje_actual' => 'integer',
        ];
    }

    /**
     * Normaliza la chapa/patente a mayúsculas y sin guiones ni caracteres especiales.
     */
    public static function normalizarPatente(string $patente): string
    {
        return strtoupper(trim((string) preg_replace('/[^A-Za-z0-9]/', '', $patente)));
    }

    /**
     * Cliente propietario / dueño del vehículo.
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    /**
     * Mecánico o taller externo que atiende el vehículo o lo trae para alineación.
     */
    public function mecanico(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'mecanico_id');
    }

    public function marca(): BelongsTo
    {
        return $this->belongsTo(Marca::class);
    }

    public function ordenesTrabajo(): HasMany
    {
        return $this->hasMany(OrdenTrabajo::class);
    }

    public function ordenes(): HasMany
    {
        return $this->hasMany(Orden::class);
    }
}
