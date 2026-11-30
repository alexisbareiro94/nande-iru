<?php

namespace App\Http\Requests\Presupuestos;

use Illuminate\Foundation\Http\FormRequest;

class StorePresupuestoRequest extends FormRequest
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
        if ($this->vendedor_id === 'null' || $this->vendedor_id === '') {
            $merge['vendedor_id'] = null;
        }
        if ($this->dias_validez === '' || $this->dias_validez === null) {
            $merge['dias_validez'] = 15;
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
            'nombre_cliente' => ['nullable', 'string', 'max:255'],
            'telefono_cliente' => ['nullable', 'string', 'max:50'],
            'email_cliente' => ['nullable', 'email', 'max:100'],
            'vehiculo_id' => ['nullable', 'integer', 'exists:vehiculos,id'],
            'vehiculo_info' => ['nullable', 'string', 'max:255'],
            'vendedor_id' => ['nullable', 'integer', 'exists:empleados,id'],
            'fecha_emision' => ['nullable', 'date'],
            'dias_validez' => ['nullable', 'integer', 'min:1', 'max:365'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.tipo_item' => ['required', 'in:producto,servicio'],
            'items.*.producto_id' => ['nullable', 'integer', 'exists:productos,id', 'required_if:items.*.tipo_item,producto'],
            'items.*.catalogo_servicio_id' => ['nullable', 'integer', 'exists:catalogo_servicios,id', 'required_if:items.*.tipo_item,servicio'],
            'items.*.descripcion' => ['nullable', 'string', 'max:255'],
            'items.*.cantidad' => ['required', 'numeric', 'min:0.01'],
            'items.*.precio_unitario_con_iva' => ['required', 'numeric', 'min:0'],
            'items.*.descuento_monto' => ['nullable', 'numeric', 'min:0'],
            'items.*.tasa_iva' => ['nullable', 'integer', 'in:0,5,10'],
        ];
    }
}
