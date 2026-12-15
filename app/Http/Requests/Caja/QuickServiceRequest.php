<?php

namespace App\Http\Requests\Caja;

use Illuminate\Foundation\Http\FormRequest;

class QuickServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function prepareForValidation(): void
    {
        $merge = [];
        if ($this->cliente_id === '' || $this->cliente_id === 'null') {
            $merge['cliente_id'] = null;
        }
        if ($this->vehiculo_id === '' || $this->vehiculo_id === 'null') {
            $merge['vehiculo_id'] = null;
        }
        if ($this->tecnico_principal_id === '' || $this->tecnico_principal_id === 'null') {
            $merge['tecnico_principal_id'] = null;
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
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.tipo_item' => ['required', 'string', 'in:producto,servicio'],
            'items.*.producto_id' => ['nullable', 'integer', 'exists:productos,id', 'required_if:items.*.tipo_item,producto'],
            'items.*.catalogo_servicio_id' => ['nullable', 'integer', 'exists:catalogo_servicios,id', 'required_if:items.*.tipo_item,servicio'],
            'items.*.cantidad' => ['required', 'numeric', 'min:0.01'],
            'items.*.precio_unitario_con_iva' => ['nullable', 'numeric', 'min:0'],
            'items.*.descuento_monto' => ['nullable', 'numeric', 'min:0'],
            'descuento_total' => ['nullable', 'numeric', 'min:0'],
            'porcentaje_descuento' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sesion_caja_id' => ['nullable', 'integer', 'exists:sesiones_caja,id'],
            'tipo_facturacion' => ['nullable', 'string', 'in:facturar_ahora,no_facturar,acumular'],
            'factura_timbrado' => ['nullable', 'required_if:tipo_facturacion,facturar_ahora', 'string', 'max:20'],
            'factura_establecimiento' => ['nullable', 'required_if:tipo_facturacion,facturar_ahora', 'string', 'size:3'],
            'factura_punto_expedicion' => ['nullable', 'required_if:tipo_facturacion,facturar_ahora', 'string', 'size:3'],
            'factura_numero' => ['nullable', 'required_if:tipo_facturacion,facturar_ahora', 'string', 'max:15'],
            'factura_razon_social' => ['nullable', 'required_if:tipo_facturacion,facturar_ahora', 'string', 'max:255'],
            'factura_ruc_ci' => ['nullable', 'required_if:tipo_facturacion,facturar_ahora', 'string', 'max:30'],
            'metodos_pago' => ['nullable', 'array'],
            'metodos_pago.*.metodo_pago' => ['required_with:metodos_pago', 'string', 'in:efectivo,transferencia,pos_debito,pos_credito,qr,cheque'],
            'metodos_pago.*.monto' => ['required_with:metodos_pago', 'numeric', 'min:0.01'],
            'metodos_pago.*.referencia_comprobante' => ['nullable', 'string', 'max:100'],
        ];
    }
}
