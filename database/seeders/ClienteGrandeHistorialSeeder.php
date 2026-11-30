<?php

namespace Database\Seeders;

use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Enums\OrigenOrden;
use App\Enums\TasaIva;
use App\Enums\TipoCliente;
use App\Enums\TipoItem;
use App\Enums\TipoMarca;
use App\Models\Caja;
use App\Models\CatalogoServicio;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\CobroImputacion;
use App\Models\CobroMetodo;
use App\Models\Empleado;
use App\Models\Factura;
use App\Models\FacturaOrden;
use App\Models\Marca;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\OrdenTrabajo;
use App\Models\Producto;
use App\Models\SesionCaja;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;

class ClienteGrandeHistorialSeeder extends Seeder
{
    /**
     * Genera un cliente corporativo grande con 7 meses de historial de visitas,
     * flota de 6 vehículos, 32 órdenes variadas (completadas, cuenta corriente,
     * pago parcial, en proceso y anuladas), cobros y facturas mensuales.
     */
    public function run(): void
    {
        $tenant = Tenant::where('ruc', '80012345-6')->first() ?? Tenant::first();

        if (! $tenant) {
            $this->call(DatabaseSeeder::class);
            $tenant = Tenant::where('ruc', '80012345-6')->firstOrFail();
        }

        $adminUser = User::where('tenant_id', $tenant->id)->where('email', 'admin@nandeiru.com')->first()
            ?? User::where('tenant_id', $tenant->id)->firstOrFail();

        $cajeroUser = User::where('tenant_id', $tenant->id)->where('email', 'cajero@nandeiru.com')->first()
            ?? $adminUser;

        $cajaPrincipal = Caja::firstOrCreate(
            ['tenant_id' => $tenant->id, 'nombre' => 'Caja Principal Mostrador'],
            ['activa' => true]
        );

        $alineador = Empleado::where('tenant_id', $tenant->id)->where('documento_ci', '2345678')->first()
            ?? Empleado::where('tenant_id', $tenant->id)->first();

        $gomero = Empleado::where('tenant_id', $tenant->id)->where('documento_ci', '3987654')->first()
            ?? $alineador;

        $fechaAltaCliente = now()->subMonths(7)->startOfDay()->addHours(9);

        $cliente = Cliente::firstOrCreate(
            ['tenant_id' => $tenant->id, 'ruc_ci' => '80077441-5'],
            [
                'nombre_razon_social' => 'Agroganadera & Transportes del Chaco S.A.',
                'tipo_cliente' => TipoCliente::Flota,
                'telefono' => '021 670-850 / 0981 440-900',
                'email' => 'flota.chaco@agrochaco.com.py',
                'direccion' => 'Ruta Transchaco km 18.5, Mariano Roque Alonso',
                'permite_cuenta_corriente' => true,
                'limite_credito' => 80000000,
                'saldo_pendiente_cache' => 0,
                'notas' => 'Cliente corporativo VIP con flota de 6 camionetas 4x4. Facturación consolidada mensual y servicios frecuentes de cubiertas A/T, alineación 3D y balanceo.',
                'activo' => true,
            ]
        );

        // Asegurar fecha de antigüedad de 7 meses
        $cliente->forceFill(['created_at' => $fechaAltaCliente])->saveQuietly();

        $vehiculos = $this->seedFlotaVehiculos($tenant, $cliente);
        $productos = Producto::where('tenant_id', $tenant->id)->get()->keyBy('codigo_sku');
        $servicios = CatalogoServicio::where('tenant_id', $tenant->id)->get()->keyBy('codigo');

        /**
         * @var list<array{
         *     seq: int,
         *     days_ago: int,
         *     hour: int,
         *     vehiculo_key: ?string,
         *     km: ?int,
         *     origen: OrigenOrden,
         *     estado_operativo: EstadoOperativoOrden,
         *     estado_pago: EstadoPagoOrden,
         *     metodo_pago: ?MetodoPago,
         *     descuento: float,
         *     pago_parcial_ratio: float,
         *     diagnostico: string,
         *     trabajo: string,
         *     items: list<array{tipo: string, code: string, qty: int}>
         * }> $visitasPlan
         */
        $visitasPlan = [
            // Mes -7 (Hace ~210 a 185 días)
            [
                'seq' => 1, 'days_ago' => 209, 'hour' => 8, 'vehiculo_key' => 'CHQ101', 'km' => 32000,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 200000, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Desgaste completo de cubiertas originales tras temporada en ruta de ripio.',
                'trabajo' => 'Cambio de 4 cubiertas 265/65 R17, válvulas nuevas, balanceo y alineación 3D.',
                'items' => [
                    ['tipo' => 'producto', 'code' => 'CUB-BS-2656517', 'qty' => 4],
                    ['tipo' => 'producto', 'code' => 'ACC-VALV-TR414', 'qty' => 4],
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                ],
            ],
            [
                'seq' => 2, 'days_ago' => 201, 'hour' => 10, 'vehiculo_key' => 'CHQ202', 'km' => 48000,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Vibración en volante a 100 km/h.',
                'trabajo' => 'Rotación de 4 ruedas, balanceo dinámico y alineación 3D.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-ROTACION', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                    ['tipo' => 'producto', 'code' => 'ACC-PLOMO-5G', 'qty' => 4],
                ],
            ],
            [
                'seq' => 3, 'days_ago' => 193, 'hour' => 15, 'vehiculo_key' => 'CHQ303', 'km' => 61200,
                'origen' => OrigenOrden::CajaRapida, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Efectivo,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Clavo en banda de rodadura rueda trasera derecha.',
                'trabajo' => 'Parche en frío tubeless y calibrado general.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-PARCHE-FRIO', 'qty' => 2],
                    ['tipo' => 'producto', 'code' => 'ACC-VALV-TR414', 'qty' => 2],
                ],
            ],
            [
                'seq' => 4, 'days_ago' => 186, 'hour' => 9, 'vehiculo_key' => 'CHQ404', 'km' => 29500,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 150000, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Reemplazo preventivo eje delantero para viaje a Filadelfia.',
                'trabajo' => 'Montaje de 2 cubiertas A/T 265/70 R16, balanceo y alineación.',
                'items' => [
                    ['tipo' => 'producto', 'code' => 'CUB-GY-2657016', 'qty' => 2],
                    ['tipo' => 'servicio', 'code' => 'SRV-DESARME-MONTAJE', 'qty' => 2],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 2],
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                ],
            ],

            // Mes -6 (Hace ~180 a 155 días)
            [
                'seq' => 5, 'days_ago' => 176, 'hour' => 8, 'vehiculo_key' => 'CHQ505', 'km' => 74000,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 250000, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Cambio completo de 4 cubiertas + auxilio por desgaste en caminos rurales.',
                'trabajo' => 'Instalación de 4 Bridgestone Dueler A/T, válvulas y alineación completa.',
                'items' => [
                    ['tipo' => 'producto', 'code' => 'CUB-BS-2656517', 'qty' => 4],
                    ['tipo' => 'producto', 'code' => 'ACC-VALV-TR414', 'qty' => 4],
                    ['tipo' => 'producto', 'code' => 'ACC-PLOMO-5G', 'qty' => 4],
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                ],
            ],
            [
                'seq' => 6, 'days_ago' => 169, 'hour' => 11, 'vehiculo_key' => 'CHQ101', 'km' => 37500,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::PosDebito,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Corte lateral menor en rueda auxiliar.',
                'trabajo' => 'Vulcanizado térmico estructural y balanceo.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-VULCANIZADO', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 2],
                ],
            ],
            [
                'seq' => 7, 'days_ago' => 163, 'hour' => 14, 'vehiculo_key' => 'CHQ606', 'km' => 19800,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Mantenimiento de 20.000 km de unidad gerencial.',
                'trabajo' => 'Alineación 3D, rotación de cubiertas y balanceo.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-ROTACION', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                ],
            ],
            [
                'seq' => 8, 'days_ago' => 156, 'hour' => 16, 'vehiculo_key' => 'CHQ202', 'km' => 53100,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Anulada,
                'estado_pago' => EstadoPagoOrden::Anulado, 'metodo_pago' => null,
                'descuento' => 0, 'pago_parcial_ratio' => 0.0,
                'diagnostico' => 'Orden cargada por error con medida incorrecta de cubierta.',
                'trabajo' => 'Anulada antes de ejecutar en bahía.',
                'items' => [
                    ['tipo' => 'producto', 'code' => 'CUB-MICH-2055516', 'qty' => 4],
                ],
            ],

            // Mes -5 (Hace ~150 a 125 días)
            [
                'seq' => 9, 'days_ago' => 148, 'hour' => 9, 'vehiculo_key' => 'CHQ202', 'km' => 53200,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 180000, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Reemplazo completo de juego A/T para móvil 02.',
                'trabajo' => '4 cubiertas Bridgestone 265/65 R17, montaje, balanceo y alineación.',
                'items' => [
                    ['tipo' => 'producto', 'code' => 'CUB-BS-2656517', 'qty' => 4],
                    ['tipo' => 'servicio', 'code' => 'SRV-DESARME-MONTAJE', 'qty' => 4],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                ],
            ],
            [
                'seq' => 10, 'days_ago' => 141, 'hour' => 13, 'vehiculo_key' => null, 'km' => null,
                'origen' => OrigenOrden::Mostrador, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Efectivo,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Retiro por mostrador para estancia en Loma Plata.',
                'trabajo' => 'Venta mostrador de 2 cubiertas de auxilio y válvulas.',
                'items' => [
                    ['tipo' => 'producto', 'code' => 'CUB-GY-2657016', 'qty' => 2],
                    ['tipo' => 'producto', 'code' => 'ACC-VALV-TR414', 'qty' => 10],
                ],
            ],
            [
                'seq' => 11, 'days_ago' => 134, 'hour' => 10, 'vehiculo_key' => 'CHQ303', 'km' => 67800,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Desviación hacia la derecha tras bache en ruta.',
                'trabajo' => 'Alineación láser 3D y balanceo delantero.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 2],
                    ['tipo' => 'producto', 'code' => 'ACC-PLOMO-5G', 'qty' => 2],
                ],
            ],
            [
                'seq' => 12, 'days_ago' => 127, 'hour' => 15, 'vehiculo_key' => 'CHQ404', 'km' => 36400,
                'origen' => OrigenOrden::CajaRapida, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Qr,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Pinchadura en pista.',
                'trabajo' => 'Reparación rápida con parche en frío.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-PARCHE-FRIO', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-PARCHE-TARUGO', 'qty' => 1],
                ],
            ],

            // Mes -4 (Hace ~120 a 95 días)
            [
                'seq' => 13, 'days_ago' => 118, 'hour' => 8, 'vehiculo_key' => 'CHQ303', 'km' => 71500,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 200000, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Renovación completa de 4 neumáticos A/T.',
                'trabajo' => 'Cambio de 4 Goodyear Wrangler 265/70 R16 + alineación + balanceo.',
                'items' => [
                    ['tipo' => 'producto', 'code' => 'CUB-GY-2657016', 'qty' => 4],
                    ['tipo' => 'producto', 'code' => 'ACC-VALV-TR414', 'qty' => 4],
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                ],
            ],
            [
                'seq' => 14, 'days_ago' => 112, 'hour' => 11, 'vehiculo_key' => 'CHQ101', 'km' => 44200,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Control preventivo de 10.000 km desde cambio de cubiertas.',
                'trabajo' => 'Rotación completa de 4 ruedas, balanceo y control de alineación.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-ROTACION', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                ],
            ],
            [
                'seq' => 15, 'days_ago' => 105, 'hour' => 14, 'vehiculo_key' => 'CHQ505', 'km' => 81200,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Cheque,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Dos cubiertas con cortes por piedras en camino de tierra.',
                'trabajo' => 'Vulcanizado térmico de 2 neumáticos + montaje y balanceo.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-VULCANIZADO', 'qty' => 2],
                    ['tipo' => 'servicio', 'code' => 'SRV-DESARME-MONTAJE', 'qty' => 2],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 2],
                ],
            ],
            [
                'seq' => 16, 'days_ago' => 97, 'hour' => 9, 'vehiculo_key' => 'CHQ606', 'km' => 27400,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::PosCredito,
                'descuento' => 100000, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Cambio de 2 cubiertas delanteras por desgaste irregular.',
                'trabajo' => 'Instalación de 2 Bridgestone 265/65 R17 y alineación 3D.',
                'items' => [
                    ['tipo' => 'producto', 'code' => 'CUB-BS-2656517', 'qty' => 2],
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 2],
                ],
            ],

            // Mes -3 (Hace ~90 a 65 días)
            [
                'seq' => 17, 'days_ago' => 88, 'hour' => 8, 'vehiculo_key' => 'CHQ404', 'km' => 42900,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 120000, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Renovación eje trasero móvil 04.',
                'trabajo' => 'Cambio de 2 Goodyear 265/70 R16, rotación y balanceo.',
                'items' => [
                    ['tipo' => 'producto', 'code' => 'CUB-GY-2657016', 'qty' => 2],
                    ['tipo' => 'servicio', 'code' => 'SRV-ROTACION', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                    ['tipo' => 'producto', 'code' => 'ACC-VALV-TR414', 'qty' => 2],
                ],
            ],
            [
                'seq' => 18, 'days_ago' => 82, 'hour' => 11, 'vehiculo_key' => 'CHQ202', 'km' => 61000,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Servicio de alineación tras cambio de amortiguadores.',
                'trabajo' => 'Alineación computarizada 3D y balanceo 4 ruedas.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                    ['tipo' => 'producto', 'code' => 'ACC-PLOMO-5G', 'qty' => 3],
                ],
            ],
            [
                'seq' => 19, 'days_ago' => 75, 'hour' => 15, 'vehiculo_key' => 'CHQ505', 'km' => 86500,
                'origen' => OrigenOrden::CajaRapida, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Efectivo,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Pérdida lenta en rueda delantera izquierda.',
                'trabajo' => 'Cambio de válvula tubeless y parche en frío.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-PARCHE-FRIO', 'qty' => 1],
                    ['tipo' => 'producto', 'code' => 'ACC-VALV-TR414', 'qty' => 1],
                ],
            ],
            [
                'seq' => 20, 'days_ago' => 68, 'hour' => 9, 'vehiculo_key' => null, 'km' => null,
                'origen' => OrigenOrden::Mostrador, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 150000, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Compra de stock de repuesto para camionetas en campo.',
                'trabajo' => 'Entrega mostrador de 4 cubiertas 265/65 R17.',
                'items' => [
                    ['tipo' => 'producto', 'code' => 'CUB-BS-2656517', 'qty' => 4],
                    ['tipo' => 'producto', 'code' => 'ACC-VALV-TR414', 'qty' => 8],
                ],
            ],

            // Mes -2 (Hace ~60 a 35 días)
            [
                'seq' => 21, 'days_ago' => 58, 'hour' => 8, 'vehiculo_key' => 'CHQ606', 'km' => 34800,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 100000, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Reemplazo de cubiertas traseras para completar juego uniforme.',
                'trabajo' => '2 Bridgestone 265/65 R17, rotación, balanceo y alineación.',
                'items' => [
                    ['tipo' => 'producto', 'code' => 'CUB-BS-2656517', 'qty' => 2],
                    ['tipo' => 'servicio', 'code' => 'SRV-ROTACION', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                ],
            ],
            [
                'seq' => 22, 'days_ago' => 52, 'hour' => 10, 'vehiculo_key' => 'CHQ101', 'km' => 51800,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Revisión post-lluvias y barro pesado.',
                'trabajo' => 'Desarme, limpieza de talones, balanceo y alineación 3D.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-DESARME-MONTAJE', 'qty' => 4],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                ],
            ],
            [
                'seq' => 23, 'days_ago' => 45, 'hour' => 14, 'vehiculo_key' => 'CHQ303', 'km' => 79400,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::PosDebito,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Rotación programada cada 8.000 km.',
                'trabajo' => 'Rotación + balanceo de 4 cubiertas + plomos.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-ROTACION', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                    ['tipo' => 'producto', 'code' => 'ACC-PLOMO-5G', 'qty' => 4],
                ],
            ],
            [
                'seq' => 24, 'days_ago' => 38, 'hour' => 16, 'vehiculo_key' => 'CHQ404', 'km' => 48700,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Anulada,
                'estado_pago' => EstadoPagoOrden::Anulado, 'metodo_pago' => null,
                'descuento' => 0, 'pago_parcial_ratio' => 0.0,
                'diagnostico' => 'Chofer pospuso turno por urgencia de logística.',
                'trabajo' => 'Orden anulada por reprogramación.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                ],
            ],

            // Mes -1 (Hace ~30 a 10 días)
            [
                'seq' => 25, 'days_ago' => 29, 'hour' => 8, 'vehiculo_key' => 'CHQ505', 'km' => 93800,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 200000, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Renovación completa tras 20.000 km de trabajo pesado.',
                'trabajo' => 'Instalación de 4 Bridgestone Dueler A/T 265/65 R17, alineación y balanceo.',
                'items' => [
                    ['tipo' => 'producto', 'code' => 'CUB-BS-2656517', 'qty' => 4],
                    ['tipo' => 'producto', 'code' => 'ACC-VALV-TR414', 'qty' => 4],
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                ],
            ],
            [
                'seq' => 26, 'days_ago' => 24, 'hour' => 11, 'vehiculo_key' => 'CHQ202', 'km' => 68500,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Desgaste en borde interno tras reparación de bujes.',
                'trabajo' => 'Alineación 3D, rotación y balanceo.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-ROTACION', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                ],
            ],
            [
                'seq' => 27, 'days_ago' => 19, 'hour' => 15, 'vehiculo_key' => 'CHQ101', 'km' => 57200,
                'origen' => OrigenOrden::CajaRapida, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Efectivo,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Pinchadura en ruta Transchaco.',
                'trabajo' => 'Parche en frío + vulcanizado rueda auxiliar.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-PARCHE-FRIO', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-VULCANIZADO', 'qty' => 1],
                ],
            ],
            [
                'seq' => 28, 'days_ago' => 13, 'hour' => 9, 'vehiculo_key' => 'CHQ404', 'km' => 52400,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::Pagado, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 0, 'pago_parcial_ratio' => 1.0,
                'diagnostico' => 'Alineación y balanceo reprogramado del mes anterior.',
                'trabajo' => 'Alineación computarizada 3D y balanceo 4 ruedas.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                    ['tipo' => 'producto', 'code' => 'ACC-PLOMO-5G', 'qty' => 4],
                ],
            ],

            // Últimos 10 días (Cuenta corriente acumulada, pago parcial y orden en proceso)
            [
                'seq' => 29, 'days_ago' => 8, 'hour' => 9, 'vehiculo_key' => 'CHQ101', 'km' => 60100,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::AcumuladoCuenta, 'metodo_pago' => null,
                'descuento' => 150000, 'pago_parcial_ratio' => 0.0,
                'diagnostico' => 'Cambio de 4 cubiertas A/T acumulado a cuenta corriente mensual.',
                'trabajo' => '4 Bridgestone 265/65 R17, válvulas, balanceo y alineación 3D.',
                'items' => [
                    ['tipo' => 'producto', 'code' => 'CUB-BS-2656517', 'qty' => 4],
                    ['tipo' => 'producto', 'code' => 'ACC-VALV-TR414', 'qty' => 4],
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                ],
            ],
            [
                'seq' => 30, 'days_ago' => 5, 'hour' => 14, 'vehiculo_key' => 'CHQ303', 'km' => 84100,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::Completada,
                'estado_pago' => EstadoPagoOrden::AcumuladoCuenta, 'metodo_pago' => null,
                'descuento' => 0, 'pago_parcial_ratio' => 0.0,
                'diagnostico' => 'Servicio acumulado a cuenta corriente.',
                'trabajo' => '2 cubiertas Goodyear 265/70 R16 + montaje y balanceo.',
                'items' => [
                    ['tipo' => 'producto', 'code' => 'CUB-GY-2657016', 'qty' => 2],
                    ['tipo' => 'servicio', 'code' => 'SRV-DESARME-MONTAJE', 'qty' => 2],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 2],
                ],
            ],
            [
                'seq' => 31, 'days_ago' => 2, 'hour' => 10, 'vehiculo_key' => 'CHQ606', 'km' => 41200,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
                'estado_pago' => EstadoPagoOrden::Parcial, 'metodo_pago' => MetodoPago::Transferencia,
                'descuento' => 0, 'pago_parcial_ratio' => 0.5,
                'diagnostico' => 'Seña del 50% al retirar móvil gerencial, saldo a cancelar en semana.',
                'trabajo' => '2 cubiertas 265/65 R17, alineación 3D y balanceo.',
                'items' => [
                    ['tipo' => 'producto', 'code' => 'CUB-BS-2656517', 'qty' => 2],
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                ],
            ],
            [
                'seq' => 32, 'days_ago' => 0, 'hour' => 8, 'vehiculo_key' => 'CHQ202', 'km' => 72300,
                'origen' => OrigenOrden::Taller, 'estado_operativo' => EstadoOperativoOrden::EnProceso,
                'estado_pago' => EstadoPagoOrden::Pendiente, 'metodo_pago' => null,
                'descuento' => 0, 'pago_parcial_ratio' => 0.0,
                'diagnostico' => 'Ingreso de hoy para alineación 3D, rotación y revisión de cubierta delantera.',
                'trabajo' => 'En ejecución en bahía de alineación.',
                'items' => [
                    ['tipo' => 'servicio', 'code' => 'SRV-ALIN-3D', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-ROTACION', 'qty' => 1],
                    ['tipo' => 'servicio', 'code' => 'SRV-BAL-CAM', 'qty' => 4],
                    ['tipo' => 'servicio', 'code' => 'SRV-PARCHE-FRIO', 'qty' => 1],
                ],
            ],
        ];

        // Sesiones de caja cerradas por mes para respaldar cobros históricos
        $sesionesPorMes = [];
        $ordenesPorMesParaFacturar = [];
        $ultimoKmPorVehiculo = [];

        foreach ($visitasPlan as $plan) {
            $numeroOrden = sprintf('OT-CHACO-%03d', $plan['seq']);
            $fechaEmision = now()->subDays($plan['days_ago'])->setTime($plan['hour'], ($plan['seq'] * 7) % 60, 0);

            $vehiculo = $plan['vehiculo_key'] !== null ? ($vehiculos[$plan['vehiculo_key']] ?? null) : null;

            if ($vehiculo !== null && $plan['km'] !== null) {
                $ultimoKmPorVehiculo[$vehiculo->id] = max($ultimoKmPorVehiculo[$vehiculo->id] ?? 0, $plan['km']);
            }

            $existingOrden = Orden::where('tenant_id', $tenant->id)
                ->where('numero_orden', $numeroOrden)
                ->first();

            if ($existingOrden !== null) {
                continue;
            }

            // Calcular ítems y totales
            $itemsCalculados = [];
            $subtotalBruto = 0.0;
            $costoTotal = 0.0;

            foreach ($plan['items'] as $itemSpec) {
                $qty = (float) $itemSpec['qty'];

                if ($itemSpec['tipo'] === 'producto') {
                    /** @var ?Producto $prod */
                    $prod = $productos->get($itemSpec['code']);
                    if (! $prod) {
                        continue;
                    }

                    $precioUnit = (float) $prod->precio_venta_sugerido;
                    $costoUnit = (float) $prod->costo_unitario_actual;
                    $itemBruto = round($precioUnit * $qty, 2);
                    $itemIva = round($itemBruto / 11, 2);
                    $itemNeto = round($itemBruto - $itemIva, 2);
                    $itemCosto = round($costoUnit * $qty, 2);

                    $itemsCalculados[] = [
                        'tipo_item' => TipoItem::Producto,
                        'producto_id' => $prod->id,
                        'catalogo_servicio_id' => null,
                        'tecnico_ejecutor_id' => $gomero?->id,
                        'descripcion_historica' => $prod->nombre,
                        'cantidad' => $qty,
                        'precio_unitario_con_iva' => $precioUnit,
                        'descuento_monto' => 0,
                        'precio_final_unitario' => $precioUnit,
                        'costo_unitario_historico' => $costoUnit,
                        'tasa_iva' => TasaIva::Iva10,
                        'subtotal_bruto' => $itemBruto,
                        'subtotal_iva' => $itemIva,
                        'subtotal_neto_sin_iva' => $itemNeto,
                        'costo_total_historico' => $itemCosto,
                        'utilidad_bruta_con_iva' => round($itemBruto - $itemCosto, 2),
                        'utilidad_bruta_sin_iva' => round($itemNeto - $itemCosto, 2),
                    ];

                    $subtotalBruto += $itemBruto;
                    $costoTotal += $itemCosto;
                } else {
                    /** @var ?CatalogoServicio $srv */
                    $srv = $servicios->get($itemSpec['code']);
                    if (! $srv) {
                        continue;
                    }

                    $precioUnit = (float) $srv->precio_base;
                    $costoUnit = (float) $srv->costo_operativo_estimado;
                    $itemBruto = round($precioUnit * $qty, 2);
                    $itemIva = round($itemBruto / 11, 2);
                    $itemNeto = round($itemBruto - $itemIva, 2);
                    $itemCosto = round($costoUnit * $qty, 2);

                    $itemsCalculados[] = [
                        'tipo_item' => TipoItem::Servicio,
                        'producto_id' => null,
                        'catalogo_servicio_id' => $srv->id,
                        'tecnico_ejecutor_id' => $alineador?->id,
                        'descripcion_historica' => $srv->nombre,
                        'cantidad' => $qty,
                        'precio_unitario_con_iva' => $precioUnit,
                        'descuento_monto' => 0,
                        'precio_final_unitario' => $precioUnit,
                        'costo_unitario_historico' => $costoUnit,
                        'tasa_iva' => TasaIva::Iva10,
                        'subtotal_bruto' => $itemBruto,
                        'subtotal_iva' => $itemIva,
                        'subtotal_neto_sin_iva' => $itemNeto,
                        'costo_total_historico' => $itemCosto,
                        'utilidad_bruta_con_iva' => round($itemBruto - $itemCosto, 2),
                        'utilidad_bruta_sin_iva' => round($itemNeto - $itemCosto, 2),
                    ];

                    $subtotalBruto += $itemBruto;
                    $costoTotal += $itemCosto;
                }
            }

            $descuento = min($plan['descuento'], $subtotalBruto);
            $totalGeneral = round($subtotalBruto - $descuento, 2);
            $totalIva10 = round($totalGeneral / 11, 2);
            $totalNeto = round($totalGeneral - $totalIva10, 2);

            $montoPagado = 0.0;
            $saldoPendiente = 0.0;

            if ($plan['estado_operativo'] !== EstadoOperativoOrden::Anulada) {
                $montoPagado = round($totalGeneral * $plan['pago_parcial_ratio'], 2);
                $saldoPendiente = round(max(0.0, $totalGeneral - $montoPagado), 2);
            }

            $orden = Orden::create([
                'tenant_id' => $tenant->id,
                'numero_orden' => $numeroOrden,
                'cliente_id' => $cliente->id,
                'vehiculo_id' => $vehiculo?->id,
                'vendedor_id' => $alineador?->id,
                'origen' => $plan['origen'],
                'fecha_emision' => $fechaEmision,
                'estado_operativo' => $plan['estado_operativo'],
                'estado_pago' => $plan['estado_pago'],
                'estado_facturacion' => EstadoFacturacion::NoFacturado,
                'subtotal_bruto' => $subtotalBruto,
                'descuento_total' => $descuento,
                'total_gravado_10' => $totalGeneral,
                'total_iva_10' => $totalIva10,
                'total_gravado_5' => 0,
                'total_iva_5' => 0,
                'total_exento' => 0,
                'total_neto_sin_iva' => $totalNeto,
                'total_general' => $totalGeneral,
                'costo_total_historico' => $costoTotal,
                'monto_pagado' => $montoPagado,
                'saldo_pendiente' => $saldoPendiente,
                'observaciones' => $plan['diagnostico'],
                'created_by' => $adminUser->id,
                'anulacion_motivo' => $plan['estado_operativo'] === EstadoOperativoOrden::Anulada ? $plan['diagnostico'] : null,
                'anulado_by' => $plan['estado_operativo'] === EstadoOperativoOrden::Anulada ? $adminUser->id : null,
                'anulado_at' => $plan['estado_operativo'] === EstadoOperativoOrden::Anulada ? $fechaEmision->copy()->addMinutes(20) : null,
            ]);

            $orden->forceFill([
                'created_at' => $fechaEmision,
                'updated_at' => $fechaEmision->copy()->addHours(2),
            ])->saveQuietly();

            foreach ($itemsCalculados as $itemData) {
                $item = OrdenItem::create([
                    'tenant_id' => $tenant->id,
                    'orden_id' => $orden->id,
                    ...$itemData,
                ]);
                $item->forceFill(['created_at' => $fechaEmision, 'updated_at' => $fechaEmision])->saveQuietly();
            }

            // Crear OrdenTrabajo para órdenes de taller con vehículo
            if ($plan['origen'] === OrigenOrden::Taller && $vehiculo !== null) {
                $fechaFinalizacion = in_array($plan['estado_operativo'], [
                    EstadoOperativoOrden::Completada,
                    EstadoOperativoOrden::FinalizadaTaller,
                ], true)
                    ? $fechaEmision->copy()->addHours(2)
                    : null;

                $ot = OrdenTrabajo::create([
                    'tenant_id' => $tenant->id,
                    'orden_id' => $orden->id,
                    'vehiculo_id' => $vehiculo->id,
                    'tecnico_principal_id' => $alineador?->id,
                    'kilometraje_ingreso' => $plan['km'],
                    'proximo_servicio_km' => $plan['km'] !== null ? $plan['km'] + 10000 : null,
                    'proximo_servicio_fecha' => $fechaEmision->copy()->addMonths(3)->toDateString(),
                    'diagnostico_ingreso' => $plan['diagnostico'],
                    'trabajo_realizado' => $plan['trabajo'],
                    'checklist_recepcion' => [
                        'nivel_combustible' => '3/4',
                        'rueda_auxilio' => true,
                        'llave_cruz' => true,
                        'gato_hidraulico' => true,
                        'documentos_vehiculo' => true,
                    ],
                    'fecha_ingreso' => $fechaEmision,
                    'fecha_finalizacion' => $fechaFinalizacion,
                ]);
                $ot->forceFill(['created_at' => $fechaEmision, 'updated_at' => $fechaFinalizacion ?? $fechaEmision])->saveQuietly();
            }

            // Registrar Cobro si hubo pago
            if ($montoPagado > 0 && $plan['metodo_pago'] !== null) {
                $monthKey = $fechaEmision->format('Y-m');
                if (! isset($sesionesPorMes[$monthKey])) {
                    $sesionesPorMes[$monthKey] = $this->getOrCreateSesionCajaHistorica(
                        $tenant,
                        $cajaPrincipal,
                        $cajeroUser,
                        $fechaEmision
                    );
                }

                $sesion = $sesionesPorMes[$monthKey];
                $numeroRecibo = sprintf('REC-CHACO-%03d', $plan['seq']);

                $cobro = Cobro::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'numero_recibo' => $numeroRecibo],
                    [
                        'sesion_caja_id' => $sesion->id,
                        'cliente_id' => $cliente->id,
                        'fecha_cobro' => $fechaEmision->copy()->addHours(2),
                        'monto_total_cobrado' => $montoPagado,
                        'estado' => 'confirmado',
                        'observaciones' => "Cobro correspondiente a {$numeroOrden}",
                        'created_by' => $cajeroUser->id,
                    ]
                );

                if ($cobro->wasRecentlyCreated) {
                    $cobro->forceFill([
                        'created_at' => $fechaEmision->copy()->addHours(2),
                        'updated_at' => $fechaEmision->copy()->addHours(2),
                    ])->saveQuietly();

                    CobroMetodo::create([
                        'cobro_id' => $cobro->id,
                        'metodo_pago' => $plan['metodo_pago'],
                        'monto' => $montoPagado,
                        'referencia_comprobante' => $plan['metodo_pago'] === MetodoPago::Transferencia
                            ? sprintf('TRF-CHACO-%04d', $plan['seq'])
                            : null,
                    ]);

                    CobroImputacion::create([
                        'tenant_id' => $tenant->id,
                        'cobro_id' => $cobro->id,
                        'orden_id' => $orden->id,
                        'factura_id' => null,
                        'monto_imputado' => $montoPagado,
                        'created_at' => $fechaEmision->copy()->addHours(2),
                    ]);
                }
            }

            // Agrupar órdenes completadas y pagadas de meses anteriores para emitir factura mensual
            if (
                $plan['estado_operativo'] === EstadoOperativoOrden::Completada
                && $plan['estado_pago'] === EstadoPagoOrden::Pagado
                && $plan['days_ago'] >= 12
            ) {
                $monthKey = $fechaEmision->format('Y-m');
                $ordenesPorMesParaFacturar[$monthKey][] = $orden;
            }
        }

        // Emitir facturas consolidadas mensuales para los meses cerrados
        $facturaSeq = 1;
        ksort($ordenesPorMesParaFacturar);

        foreach ($ordenesPorMesParaFacturar as $monthKey => $ordenesMes) {
            $numeroFactura = sprintf('900%04d', $facturaSeq);
            $facturaSeq++;

            $existingFactura = Factura::where('tenant_id', $tenant->id)
                ->where('timbrado', '17854321')
                ->where('establecimiento', '001')
                ->where('punto_expedicion', '002')
                ->where('numero_factura', $numeroFactura)
                ->first();

            if ($existingFactura !== null) {
                continue;
            }

            $totalFactura = 0.0;
            $totalIva10 = 0.0;
            /** @var ?CarbonInterface $ultimaFechaMes */
            $ultimaFechaMes = null;

            foreach ($ordenesMes as $ord) {
                $totalFactura += (float) $ord->total_general;
                $totalIva10 += (float) $ord->total_iva_10;
                if ($ultimaFechaMes === null || $ord->fecha_emision->greaterThan($ultimaFechaMes)) {
                    $ultimaFechaMes = $ord->fecha_emision->copy();
                }
            }

            $fechaFactura = ($ultimaFechaMes ?? now())->copy()->endOfMonth();
            if ($fechaFactura->greaterThan(now())) {
                $fechaFactura = now();
            }

            $factura = Factura::create([
                'tenant_id' => $tenant->id,
                'cliente_id' => $cliente->id,
                'timbrado' => '17854321',
                'establecimiento' => '001',
                'punto_expedicion' => '002',
                'numero_factura' => $numeroFactura,
                'fecha_emision' => $fechaFactura->toDateString(),
                'condicion_venta' => 'credito',
                'razon_social_impresa' => $cliente->nombre_razon_social,
                'ruc_ci_impreso' => $cliente->ruc_ci ?? '80077441-5',
                'total_gravado_10' => round($totalFactura, 2),
                'total_iva_10' => round($totalIva10, 2),
                'total_gravado_5' => 0,
                'total_iva_5' => 0,
                'total_exento' => 0,
                'total_iva' => round($totalIva10, 2),
                'total_factura' => round($totalFactura, 2),
                'estado' => 'emitida',
                'created_by' => $adminUser->id,
            ]);

            $factura->forceFill(['created_at' => $fechaFactura, 'updated_at' => $fechaFactura])->saveQuietly();

            foreach ($ordenesMes as $ord) {
                FacturaOrden::create([
                    'tenant_id' => $tenant->id,
                    'factura_id' => $factura->id,
                    'orden_id' => $ord->id,
                    'monto_facturado' => (float) $ord->total_general,
                    'created_at' => $fechaFactura,
                ]);

                $ord->update([
                    'estado_facturacion' => EstadoFacturacion::FacturadoTotal,
                ]);
            }
        }

        // Actualizar kilometraje actual de cada vehículo al último registrado
        foreach ($ultimoKmPorVehiculo as $vehiculoId => $maxKm) {
            Vehiculo::where('id', $vehiculoId)->update(['kilometraje_actual' => $maxKm]);
        }

        // Sincronizar saldo pendiente cache del cliente con sus órdenes activas
        $saldoPendienteReal = (float) Orden::where('tenant_id', $tenant->id)
            ->where('cliente_id', $cliente->id)
            ->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada->value)
            ->sum('saldo_pendiente');

        $cliente->update([
            'saldo_pendiente_cache' => round($saldoPendienteReal, 2),
        ]);
    }

    /**
     * @return array<string, Vehiculo>
     */
    private function seedFlotaVehiculos(Tenant $tenant, Cliente $cliente): array
    {
        $marcasNombres = ['Toyota', 'Ford', 'Isuzu', 'Mitsubishi', 'Nissan'];
        $marcas = [];

        foreach ($marcasNombres as $nombre) {
            $marcas[$nombre] = Marca::firstOrCreate(
                ['tenant_id' => $tenant->id, 'nombre' => $nombre],
                ['tipo' => TipoMarca::Vehiculo]
            );
        }

        $definiciones = [
            [
                'patente' => 'CHQ101',
                'marca' => 'Toyota',
                'modelo' => 'Hilux SRV 2.8 4x4',
                'anio' => 2024,
                'color' => 'Blanco',
                'medida' => '265/65 R17',
                'km' => 60100,
                'obs' => 'Móvil 01 - Estancia Loma Plata',
            ],
            [
                'patente' => 'CHQ202',
                'marca' => 'Ford',
                'modelo' => 'Ranger XLT 3.0 V6 4x4',
                'anio' => 2024,
                'color' => 'Gris Plata',
                'medida' => '265/65 R17',
                'km' => 72300,
                'obs' => 'Móvil 02 - Supervisión Ruta 9',
            ],
            [
                'patente' => 'CHQ303',
                'marca' => 'Isuzu',
                'modelo' => 'D-Max LSE 3.0 4x4',
                'anio' => 2023,
                'color' => 'Azul Oscuro',
                'medida' => '265/70 R16',
                'km' => 84100,
                'obs' => 'Móvil 03 - Logística Ganadera',
            ],
            [
                'patente' => 'CHQ404',
                'marca' => 'Mitsubishi',
                'modelo' => 'L200 Triton Sport GLS',
                'anio' => 2023,
                'color' => 'Blanco',
                'medida' => '265/70 R16',
                'km' => 52400,
                'obs' => 'Móvil 04 - Asistencia Técnica',
            ],
            [
                'patente' => 'CHQ505',
                'marca' => 'Nissan',
                'modelo' => 'Frontier PRO-4X 2.3 Bi-Turbo',
                'anio' => 2022,
                'color' => 'Negro',
                'medida' => '265/65 R17',
                'km' => 93800,
                'obs' => 'Móvil 05 - Transporte de Insumos',
            ],
            [
                'patente' => 'CHQ606',
                'marca' => 'Toyota',
                'modelo' => 'Land Cruiser Prado VX',
                'anio' => 2024,
                'color' => 'Blanco Perlado',
                'medida' => '265/65 R17',
                'km' => 41200,
                'obs' => 'Móvil 06 - Gerencia General',
            ],
        ];

        $vehiculos = [];

        foreach ($definiciones as $def) {
            $vehiculos[$def['patente']] = Vehiculo::firstOrCreate(
                ['tenant_id' => $tenant->id, 'patente' => $def['patente']],
                [
                    'cliente_id' => $cliente->id,
                    'marca_id' => $marcas[$def['marca']]->id,
                    'modelo' => $def['modelo'],
                    'anio' => $def['anio'],
                    'color' => $def['color'],
                    'medida_cubierta_habitual' => $def['medida'],
                    'kilometraje_actual' => $def['km'],
                    'observaciones' => $def['obs'],
                ]
            );
        }

        return $vehiculos;
    }

    private function getOrCreateSesionCajaHistorica(
        Tenant $tenant,
        Caja $caja,
        User $cajero,
        CarbonInterface $fechaReferencia
    ): SesionCaja {
        $apertura = $fechaReferencia->copy()->startOfMonth()->setTime(7, 30, 0);
        $cierre = $fechaReferencia->copy()->endOfMonth()->setTime(18, 30, 0);
        if ($cierre->greaterThan(now())) {
            $cierre = now()->copy()->subHour();
        }

        return SesionCaja::firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'caja_id' => $caja->id,
                'observaciones' => 'Sesión histórica consolidada '.$fechaReferencia->format('Y-m'),
            ],
            [
                'cajero_user_id' => $cajero->id,
                'fecha_apertura' => $apertura,
                'fecha_cierre' => $cierre,
                'monto_apertura_efectivo' => 500000,
                'total_ingresos_efectivo' => 0,
                'total_ingresos_otros' => 0,
                'total_egresos_efectivo' => 0,
                'saldo_esperado_efectivo' => 500000,
                'saldo_declarado_cierre' => 500000,
                'diferencia_arqueo' => 0,
                'estado' => EstadoSesionCaja::Cerrada,
            ]
        );
    }
}
