<?php

namespace App\Http\Requests\Taller;

use Illuminate\Foundation\Http\FormRequest;

class StoreWorkOrderRequest extends FormRequest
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
        if ($this->vendedor_id === 'null' || $this->vendedor_id === '') {
            $merge['vendedor_id'] = null;
        }
        if ($this->kilometraje_ingreso === '') {
            $merge['kilometraje_ingreso'] = null;
        }
        if ($this->checklist_recepcion === 'null' || $this->checklist_recepcion === '' || empty($this->checklist_recepcion)) {
            $merge['checklist_recepcion'] = null;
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
            'cliente_id' => ['nullable', 'integer', 'exists:clientes,id'],
            'vehiculo_id' => ['nullable', 'integer', 'exists:vehiculos,id'],
            'tecnico_principal_id' => ['nullable', 'integer', 'exists:empleados,id'],
            'vendedor_id' => ['nullable', 'integer', 'exists:empleados,id'],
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
            'items' => ['nullable', 'array'],
            'items.*.tipo_item' => ['required_with:items', 'in:producto,servicio'],
            'items.*.producto_id' => ['nullable', 'integer', 'exists:productos,id', 'required_if:items.*.tipo_item,producto'],
            'items.*.catalogo_servicio_id' => ['nullable', 'integer', 'exists:catalogo_servicios,id', 'required_if:items.*.tipo_item,servicio'],
            'items.*.tecnico_ejecutor_id' => ['nullable', 'integer', 'exists:empleados,id'],
            'items.*.cantidad' => ['required_with:items', 'numeric', 'min:0.01'],
            'items.*.precio_unitario_con_iva' => ['nullable', 'numeric', 'min:0'],
            'items.*.descuento_monto' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
