<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Timbrado extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'numero_timbrado',
        'establecimiento',
        'punto_expedicion',
        'tipo_documento',
        'vigencia_desde',
        'vigencia_hasta',
        'rango_inicial',
        'rango_final',
        'numero_actual',
        'activo',
        'es_predeterminado',
        'observaciones',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'vigencia_desde' => 'date:Y-m-d',
            'vigencia_hasta' => 'date:Y-m-d',
            'rango_inicial' => 'integer',
            'rango_final' => 'integer',
            'numero_actual' => 'integer',
            'activo' => 'boolean',
            'es_predeterminado' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class);
    }

    /**
     * Determina si el timbrado es legalmente válido para emitir comprobantes en la fecha actual.
     */
    public function isVigente(): bool
    {
        if (! $this->activo) {
            return false;
        }

        $today = now()->startOfDay();

        return $today->gte($this->vigencia_desde->startOfDay())
            && $today->lte($this->vigencia_hasta->endOfDay())
            && ! $this->isAgotado();
    }

    /**
     * Calcula la cantidad de días restantes antes del vencimiento. Retorna negativo si ya venció.
     */
    public function diasParaVencer(): int
    {
        return (int) now()->startOfDay()->diffInDays($this->vigencia_hasta->startOfDay(), false);
    }

    /**
     * Verifica si el timbrado está próximo a expirar (por defecto dentro de los 30 días).
     */
    public function isProximoAVencer(int $dias = 30): bool
    {
        if (! $this->activo) {
            return false;
        }

        $diasRestantes = $this->diasParaVencer();

        return $diasRestantes >= 0 && $diasRestantes <= $dias;
    }

    /**
     * Verifica si la fecha de vigencia ya caducó.
     */
    public function isVencido(): bool
    {
        return now()->startOfDay()->gt($this->vigencia_hasta->endOfDay());
    }

    /**
     * Determina si la numeración autorizada llegó al tope final.
     */
    public function isAgotado(): bool
    {
        return $this->numero_actual >= $this->rango_final;
    }

    /**
     * Porcentaje de números consumidos respecto al rango total autorizado.
     */
    public function porcentajeUtilizado(): float
    {
        $totalRango = max(1, ($this->rango_final - $this->rango_inicial + 1));
        $utilizados = max(0, ($this->numero_actual - $this->rango_inicial + 1));

        return round(min(100.0, ($utilizados / $totalRango) * 100), 1);
    }

    /**
     * Verifica si la numeración ha alcanzado o superado el umbral de alerta (por defecto 90%).
     */
    public function isProximoAgotarse(float $threshold = 90.0): bool
    {
        return $this->activo && ! $this->isAgotado() && $this->porcentajeUtilizado() >= $threshold;
    }

    /**
     * Cantidad de números todavía disponibles para emitir en este talonario.
     */
    public function numerosRestantes(): int
    {
        return max(0, $this->rango_final - $this->numero_actual);
    }

    /**
     * Retorna el rango completo formateado (ej. 001-001-0000001 al 001-001-0001000).
     */
    public function getRangoFormateadoAttribute(): string
    {
        $inicio = str_pad((string) $this->rango_inicial, 7, '0', STR_PAD_LEFT);
        $fin = str_pad((string) $this->rango_final, 7, '0', STR_PAD_LEFT);

        return "{$this->establecimiento}-{$this->punto_expedicion}-{$inicio} al {$this->establecimiento}-{$this->punto_expedicion}-{$fin}";
    }
}
