<?php

namespace Database\Factories;

use App\Enums\CargoEmpleado;
use App\Enums\ModalidadPagoEmpleado;
use App\Models\Empleado;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Empleado>
 */
class EmpleadoFactory extends Factory
{
    protected $model = Empleado::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'user_id' => null,
            'nombre_completo' => fake()->name(),
            'documento_ci' => fake()->unique()->numerify('#######'),
            'telefono' => fake()->numerify('0981######'),
            'cargo' => fake()->randomElement(CargoEmpleado::cases()),
            'modalidad_pago' => ModalidadPagoEmpleado::Mensual,
            'salario_base' => fake()->numberBetween(3000000, 6500000),
            'porcentaje_comision' => fake()->randomElement([0, 5, 10, 15]),
            'fecha_ingreso' => fake()->date(),
            'activo' => true,
        ];
    }

    public function alineador(): static
    {
        return $this->state(fn (array $attributes) => [
            'cargo' => CargoEmpleado::Alineador,
            'porcentaje_comision' => 10,
        ]);
    }

    public function gomero(): static
    {
        return $this->state(fn (array $attributes) => [
            'cargo' => CargoEmpleado::Gomero,
            'porcentaje_comision' => 15,
        ]);
    }

    public function cajero(): static
    {
        return $this->state(fn (array $attributes) => [
            'cargo' => CargoEmpleado::Cajero,
            'porcentaje_comision' => 0,
        ]);
    }

    public function inactivo(): static
    {
        return $this->state(fn (array $attributes) => [
            'activo' => false,
        ]);
    }
}
