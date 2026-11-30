<?php

namespace App\Actions\Gastos;

use App\Enums\EstadoGastoOperativo;
use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Enums\TasaIva;
use App\Models\CategoriaGasto;
use App\Models\GastoOperativo;
use App\Models\MovimientoCaja;
use App\Models\Proveedor;
use App\Models\SesionCaja;
use DomainException;
use Illuminate\Support\Facades\DB;

class RecordGastoOperativoAction
{
    /**
     * Registra un egreso/gasto operativo y, opcionalmente, descuenta el importe de la caja chica abierta.
     *
     * @param array{
     *     categoria_gasto_id: int,
     *     proveedor_id?: ?int,
     *     sesion_caja_id?: ?int,
     *     fecha_gasto: string,
     *     nro_comprobante?: ?string,
     *     descripcion: string,
     *     tasa_iva?: int|TasaIva,
     *     monto_total: float|int|string,
     *     metodo_pago: string|MetodoPago,
     *     pagar_con_caja_chica?: bool
     * } $data
     */
    public function execute(int $tenantId, int $userId, array $data): GastoOperativo
    {
        $montoTotal = round((float) $data['monto_total'], 2);
        if ($montoTotal <= 0) {
            throw new DomainException('El monto total del gasto debe ser superior a 0.');
        }

        $descripcion = trim($data['descripcion']);
        if ($descripcion === '') {
            throw new DomainException('La descripción del gasto es obligatoria.');
        }

        $categoria = CategoriaGasto::where('tenant_id', $tenantId)
            ->where('id', $data['categoria_gasto_id'])
            ->first();

        if ($categoria === null) {
            throw new DomainException('La categoría de gasto seleccionada no existe.');
        }

        if (! empty($data['proveedor_id'])) {
            $proveedorExiste = Proveedor::where('tenant_id', $tenantId)
                ->where('id', $data['proveedor_id'])
                ->exists();

            if (! $proveedorExiste) {
                throw new DomainException('El proveedor seleccionado no existe.');
            }
        }

        $tasaIva = isset($data['tasa_iva'])
            ? ($data['tasa_iva'] instanceof TasaIva ? $data['tasa_iva']->value : (int) $data['tasa_iva'])
            : 10;

        $montoIvaCredito = match ($tasaIva) {
            10 => round($montoTotal / 11, 2),
            5 => round($montoTotal / 21, 2),
            default => 0.0,
        };

        $montoNetoSinIva = round($montoTotal - $montoIvaCredito, 2);

        $metodoPago = $data['metodo_pago'] instanceof MetodoPago
            ? $data['metodo_pago']->value
            : (string) $data['metodo_pago'];

        $pagarConCaja = (bool) ($data['pagar_con_caja_chica'] ?? false) || ! empty($data['sesion_caja_id']);

        return DB::transaction(function () use (
            $tenantId,
            $userId,
            $data,
            $categoria,
            $descripcion,
            $montoTotal,
            $tasaIva,
            $montoIvaCredito,
            $montoNetoSinIva,
            $metodoPago,
            $pagarConCaja
        ): GastoOperativo {
            /** @var SesionCaja|null $sesion */
            $sesion = null;

            if ($pagarConCaja && $metodoPago === MetodoPago::Efectivo->value) {
                $sesionQuery = SesionCaja::where('tenant_id', $tenantId)
                    ->where('estado', EstadoSesionCaja::Abierta);

                if (! empty($data['sesion_caja_id'])) {
                    $sesionQuery->where('id', $data['sesion_caja_id']);
                } else {
                    $sesionQuery->where('cajero_user_id', $userId);
                }

                $sesion = $sesionQuery->lockForUpdate()->first();

                // Si no tiene sesion asignada como cajero, busca cualquier caja abierta del tenant
                if ($sesion === null && empty($data['sesion_caja_id'])) {
                    $sesion = SesionCaja::where('tenant_id', $tenantId)
                        ->where('estado', EstadoSesionCaja::Abierta)
                        ->lockForUpdate()
                        ->first();
                }

                if ($sesion === null) {
                    throw new DomainException('No hay una sesión de caja chica abierta para debitar el gasto en efectivo.');
                }

                if ($montoTotal > (float) $sesion->saldo_esperado_efectivo) {
                    throw new DomainException("El importe del gasto ({$montoTotal} Gs.) excede el saldo en efectivo de la caja ({$sesion->saldo_esperado_efectivo} Gs.).");
                }

                $sesion->total_egresos_efectivo = round((float) $sesion->total_egresos_efectivo + $montoTotal, 2);
                $sesion->saldo_esperado_efectivo = round(
                    (float) $sesion->monto_apertura_efectivo + (float) $sesion->total_ingresos_efectivo - (float) $sesion->total_egresos_efectivo,
                    2
                );
                $sesion->save();
            }

            $gasto = GastoOperativo::create([
                'tenant_id' => $tenantId,
                'categoria_gasto_id' => $categoria->id,
                'proveedor_id' => ! empty($data['proveedor_id']) ? (int) $data['proveedor_id'] : null,
                'sesion_caja_id' => $sesion?->id,
                'fecha_gasto' => $data['fecha_gasto'],
                'nro_comprobante' => ! empty($data['nro_comprobante']) ? trim((string) $data['nro_comprobante']) : null,
                'descripcion' => $descripcion,
                'tasa_iva' => $tasaIva,
                'monto_total' => $montoTotal,
                'monto_iva_credito' => $montoIvaCredito,
                'monto_neto_sin_iva' => $montoNetoSinIva,
                'metodo_pago' => $metodoPago,
                'estado' => EstadoGastoOperativo::Registrado,
                'created_by' => $userId,
            ]);

            if ($sesion !== null) {
                MovimientoCaja::create([
                    'tenant_id' => $tenantId,
                    'sesion_caja_id' => $sesion->id,
                    'tipo' => 'egreso',
                    'categoria_movimiento' => 'gasto_menor',
                    'metodo_pago' => MetodoPago::Efectivo->value,
                    'monto' => $montoTotal,
                    'concepto' => "Gasto [{$categoria->nombre}]: {$descripcion}",
                    'origen_type' => 'gasto_operativo',
                    'origen_id' => $gasto->id,
                    'created_by' => $userId,
                    'created_at' => now(),
                ]);
            }

            return $gasto->load(['categoria', 'proveedor', 'sesionCaja']);
        });
    }
}
