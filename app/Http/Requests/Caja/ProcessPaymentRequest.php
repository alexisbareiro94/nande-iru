<?php

namespace App\Http\Requests\Caja;

use Illuminate\Foundation\Http\FormRequest;

class ProcessPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isAcumular = $this->input('tipo_facturacion') === 'acumular';
        $isFacturar = $this->input('tipo_facturacion') === 'facturar_ahora';

        return [
            'sesion_caja_id' => ['required', 'integer', 'exists:sesiones_caja,id'],
            'cliente_id' => ['required', 'integer', 'exists:clientes,id'],
            'orden_ids' => ['required', 'array', 'min:1'],
            'orden_ids.*' => ['required', 'integer', 'exists:ordenes,id'],
            'tipo_facturacion' => ['nullable', 'string', 'in:facturar_ahora,no_facturar,acumular'],

            // Métodos de pago (requeridos para cobro, no requeridos si se acumula a cuenta corriente)
            'metodos_pago' => [$isAcumular ? 'nullable' : 'required', 'array', $isAcumular ? 'nullable' : 'min:1'],
            'metodos_pago.*.metodo_pago' => ['required_with:metodos_pago', 'string', 'in:efectivo,transferencia,pos_debito,pos_credito,qr,cheque'],
            'metodos_pago.*.monto' => ['required_with:metodos_pago', 'numeric', 'min:0.01'],
            'metodos_pago.*.referencia_comprobante' => ['nullable', 'string', 'max:100'],

            // Datos de la factura preimpresa si se elige facturar en el cobro
            'factura_timbrado' => [$isFacturar ? 'required' : 'nullable', 'string', 'max:20'],
            'factura_establecimiento' => [$isFacturar ? 'required' : 'nullable', 'string', 'max:3'],
            'factura_punto_expedicion' => [$isFacturar ? 'required' : 'nullable', 'string', 'max:3'],
            'factura_numero' => [$isFacturar ? 'required' : 'nullable', 'string', 'max:7'],
            'factura_razon_social' => ['nullable', 'string', 'max:180'],
            'factura_ruc_ci' => ['nullable', 'string', 'max:30'],

            // Descuentos aplicables en el momento del cobro (opcional)
            'descuento' => ['nullable', 'array'],
            'descuento.tipo_descuento' => ['nullable', 'string', 'in:items,total'],
            'descuento.descuento_total' => ['nullable', 'numeric', 'min:0'],
            'descuento.porcentaje_total' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'descuento.items' => ['nullable', 'array'],
            'descuento.items.*.id' => ['required_with:descuento.items', 'integer', 'exists:orden_items,id'],
            'descuento.items.*.descuento_monto' => ['required_with:descuento.items', 'numeric', 'min:0'],

            'observaciones' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
