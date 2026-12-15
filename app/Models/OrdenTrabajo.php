<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class OrdenTrabajo extends Model
{
    use BelongsToTenant, HasAttachments, HasFactory;

    protected $table = 'ordenes_trabajo';

    protected $fillable = [
        'tenant_id',
        'orden_id',
        'vehiculo_id',
        'tecnico_principal_id',
        'kilometraje_ingreso',
        'proximo_servicio_km',
        'proximo_servicio_fecha',
        'diagnostico_ingreso',
        'trabajo_realizado',
        'valores_alineacion',
        'checklist_recepcion',
        'requiere_completar_ficha',
        'fecha_ingreso',
        'fecha_finalizacion',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'valores_alineacion' => 'array',
            'checklist_recepcion' => 'array',
            'requiere_completar_ficha' => 'boolean',
            'fecha_ingreso' => 'datetime',
            'fecha_finalizacion' => 'datetime',
            'proximo_servicio_fecha' => 'date',
            'kilometraje_ingreso' => 'integer',
            'proximo_servicio_km' => 'integer',
        ];
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class);
    }

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class);
    }

    public function tecnicoPrincipal(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'tecnico_principal_id');
    }

    public function fotosIngreso(): MorphMany
    {
        return $this->archivos()->where('categoria_archivo', 'ingreso');
    }

    public function fotosProceso(): MorphMany
    {
        return $this->archivos()->where('categoria_archivo', 'proceso');
    }

    public function fotosEgreso(): MorphMany
    {
        return $this->archivos()->where('categoria_archivo', 'egreso');
    }
}
