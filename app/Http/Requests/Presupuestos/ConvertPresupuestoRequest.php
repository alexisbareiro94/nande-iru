<?php

namespace App\Http\Requests\Presupuestos;

use Illuminate\Foundation\Http\FormRequest;

class ConvertPresupuestoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin', 'jefe_taller', 'cajero', 'vendedor') ?? false;
    }

    public function prepareForValidation(): void
    {
        $merge = [];
        if ($this->cliente_id === 'null' || $this->cliente_id === '') {
            $merge['cliente_id'] = null;
        }
        if ($this->vehiculo_id === 'null' || $this->vehiculo_id === '') {
            $merge['vehiculo_id'] = null;
        }
        if ($this->tecnico_principal_id === 'null' || $this->tecnico_principal_id === '') {
            $merge['tecnico_principal_id'] = null;
        }
        if ($this->kilometraje_ingreso === '') {
            $merge['kilometraje_ingreso'] = null;
        }
        if (! empty($merge)) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'vehiculo_id' => ['nullable', 'integer', 'exists:vehiculos,id'],
            'cliente_id' => ['nullable', 'integer', 'exists:clientes,id'],
            'tecnico_principal_id' => ['nullable', 'integer', 'exists:empleados,id'],
            'kilometraje_ingreso' => ['nullable', 'integer', 'min:0'],
            'diagnostico_ingreso' => ['nullable', 'string', 'max:1000'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'checklist_recepcion' => ['nullable', 'array'],
            'checklist_recepcion.nivel_combustible' => ['nullable', 'string', 'in:vacio,reserva,1/4,1/2,3/4,lleno'],
            'checklist_recepcion.rueda_auxilio' => ['nullable', 'boolean'],
            'checklist_recepcion.llave_cruz' => ['nullable', 'boolean'],
            'checklist_recepcion.gato_hidraulico' => ['nullable', 'boolean'],
            'checklist_recepcion.tuerca_seguridad' => ['nullable', 'boolean'],
            'checklist_recepcion.documentos_vehiculo' => ['nullable', 'boolean'],
            'checklist_recepcion.antena' => ['nullable', 'boolean'],
            'checklist_recepcion.taza_rueda' => ['nullable', 'boolean'],
            'checklist_recepcion.luces_funcionando' => ['nullable', 'boolean'],
            'checklist_recepcion.rayones_abolladuras' => ['nullable', 'string', 'max:1000'],
            'checklist_recepcion.observaciones_recepcion' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
