<?php

namespace Database\Factories;

use App\Enums\MetodoPago;
use App\Models\Cobro;
use App\Models\CobroMetodo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CobroMetodo>
 */
class CobroMetodoFactory extends Factory
{
    protected $model = CobroMetodo::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cobro_id' => Cobro::factory(),
            'metodo_pago' => MetodoPago::Efectivo,
            'monto' => 100000,
            'referencia_comprobante' => null,
        ];
    }
}
