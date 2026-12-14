<?php

namespace App\Http\Requests\Caja;

use App\Enums\MetodoPago;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CancelSaleRequest extends FormRequest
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
        $metodosValidos = array_values(array_filter(
            array_map(fn (MetodoPago $m): string => $m->value, MetodoPago::cases()),
            fn (string $value): bool => $value !== MetodoPago::Mixto->value
        ));

        return [
            'sesion_caja_id' => ['required', 'integer', 'exists:sesiones_caja,id'],
            'metodo_devolucion' => ['required', 'string', Rule::in($metodosValidos)],
            'referencia_devolucion' => ['nullable', 'string', 'max:100'],
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
            'devolver_stock' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sesion_caja_id.required' => 'Debe contar con una sesión de caja abierta para registrar la devolución.',
            'metodo_devolucion.required' => 'Debe seleccionar el método de devolución al cliente.',
            'metodo_devolucion.in' => 'El método de devolución seleccionado no es válido.',
            'motivo.required' => 'Debe ingresar el motivo de la anulación de la venta.',
            'motivo.min' => 'El motivo de anulación debe tener al menos 3 caracteres.',
        ];
    }
}
