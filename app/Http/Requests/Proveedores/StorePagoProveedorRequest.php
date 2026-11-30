<?php

namespace App\Http\Requests\Proveedores;

use App\Enums\MetodoPago;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePagoProveedorRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->canMutateOperationalCatalogs() || $user->isCajero();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = (int) $this->user()?->tenant_id;

        return [
            'compra_id' => [
                'nullable',
                'integer',
                Rule::exists('compras', 'id')->where('tenant_id', $tenantId),
            ],
            'monto' => ['required', 'numeric', 'min:1'],
            'fecha_pago' => ['required', 'date'],
            'metodo_pago' => ['required', 'string', Rule::enum(MetodoPago::class)],
            'numero_recibo' => ['nullable', 'string', 'max:50'],
            'referencia' => ['nullable', 'string', 'max:100'],
            'banco_origen' => ['nullable', 'string', 'max:100'],
            'cuenta_origen' => ['nullable', 'string', 'max:100'],
            'observaciones' => ['nullable', 'string', 'max:500'],
            'pagar_con_caja' => ['nullable', 'boolean'],
            'sesion_caja_id' => [
                'nullable',
                'integer',
                Rule::exists('sesiones_caja', 'id')->where('tenant_id', $tenantId),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'monto.required' => 'Debe ingresar el monto a abonar.',
            'monto.min' => 'El monto debe ser mayor a 0.',
            'fecha_pago.required' => 'La fecha de pago es obligatoria.',
            'metodo_pago.required' => 'Debe seleccionar un método de pago.',
        ];
    }
}
