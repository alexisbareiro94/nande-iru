<?php

namespace Database\Factories;

use App\Enums\EstadoGastoOperativo;
use App\Enums\MetodoPago;
use App\Enums\TasaIva;
use App\Models\CategoriaGasto;
use App\Models\GastoOperativo;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GastoOperativo>
 */
class GastoOperativoFactory extends Factory
{
    protected $model = GastoOperativo::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $montoTotal = fake()->randomElement([150000, 250000, 500000, 1200000, 2500000]);
        $tasaIva = TasaIva::Iva10;
        $montoIva = round($montoTotal / 11, 2);
        $montoNeto = round($montoTotal - $montoIva, 2);

        return [
            'tenant_id' => Tenant::factory(),
            'categoria_gasto_id' => CategoriaGasto::factory(),
            'proveedor_id' => null,
            'sesion_caja_id' => null,
            'fecha_gasto' => fake()->date(),
            'nro_comprobante' => 'FAC-'.fake()->numerify('######'),
            'descripcion' => fake()->sentence(3),
            'tasa_iva' => $tasaIva,
            'monto_total' => $montoTotal,
            'monto_iva_credito' => $montoIva,
            'monto_neto_sin_iva' => $montoNeto,
            'metodo_pago' => MetodoPago::Efectivo,
            'estado' => EstadoGastoOperativo::Registrado,
            'created_by' => User::factory(),
        ];
    }
}
