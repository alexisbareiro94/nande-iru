<?php

namespace Database\Factories;

use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\OrigenOrden;
use App\Models\Cliente;
use App\Models\Orden;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Orden>
 */
class OrdenFactory extends Factory
{
    protected $model = Orden::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'numero_orden' => 'OT-'.date('Ym').'-'.fake()->unique()->numerify('####'),
            'cliente_id' => fn (array $attributes) => Cliente::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'vehiculo_id' => fn (array $attributes) => Vehiculo::factory()->create(['tenant_id' => $attributes['tenant_id'], 'cliente_id' => $attributes['cliente_id']])->id,
            'vendedor_id' => null,
            'origen' => OrigenOrden::Taller,
            'fecha_emision' => now(),
            'estado_operativo' => EstadoOperativoOrden::EnProceso,
            'estado_pago' => EstadoPagoOrden::Pendiente,
            'estado_facturacion' => EstadoFacturacion::NoFacturado,
            'subtotal_bruto' => 0,
            'descuento_total' => 0,
            'total_gravado_10' => 0,
            'total_iva_10' => 0,
            'total_gravado_5' => 0,
            'total_iva_5' => 0,
            'total_exento' => 0,
            'total_neto_sin_iva' => 0,
            'total_general' => 0,
            'costo_total_historico' => 0,
            'monto_pagado' => 0,
            'saldo_pendiente' => 0,
            'observaciones' => fake()->optional()->sentence(),
            'created_by' => fn (array $attributes) => User::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
        ];
    }
}
