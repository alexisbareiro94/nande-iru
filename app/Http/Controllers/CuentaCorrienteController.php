<?php

namespace App\Http\Controllers;

use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\EstadoSesionCaja;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\Factura;
use App\Models\Orden;
use App\Models\SesionCaja;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CuentaCorrienteController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $search = $request->string('search')->trim()->toString();
        $soloConSaldo = $request->boolean('con_saldo');
        $tipoCliente = $request->string('tipo_cliente')->trim()->toString() ?: null;

        $clientesQuery = Cliente::where('tenant_id', $tenantId)
            ->where('permite_cuenta_corriente', true)
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('nombre_razon_social', 'ilike', "%{$search}%")
                        ->orWhere('ruc_ci', 'like', "%{$search}%")
                        ->orWhere('telefono', 'like', "%{$search}%");
                });
            })
            ->when($soloConSaldo, fn ($q) => $q->where('saldo_pendiente_cache', '>', 0))
            ->when($tipoCliente !== null, fn ($q) => $q->where('tipo_cliente', $tipoCliente))
            ->orderByDesc('saldo_pendiente_cache')
            ->orderBy('nombre_razon_social');

        $clientes = $clientesQuery->paginate(15)->withQueryString();

        $stats = [
            'total_deuda_acumulada' => (float) Cliente::where('tenant_id', $tenantId)->sum('saldo_pendiente_cache'),
            'clientes_con_saldo' => Cliente::where('tenant_id', $tenantId)->where('saldo_pendiente_cache', '>', 0)->count(),
            'clientes_habilitados' => Cliente::where('tenant_id', $tenantId)->where('permite_cuenta_corriente', true)->count(),
            'total_limite_otorgado' => (float) Cliente::where('tenant_id', $tenantId)->sum('limite_credito'),
        ];

        return Inertia::render('Clientes/CuentasCorrientesIndex', [
            'clientes' => $clientes,
            'filters' => [
                'search' => $search,
                'con_saldo' => $soloConSaldo,
                'tipo_cliente' => $tipoCliente,
            ],
            'stats' => $stats,
        ]);
    }

    public function show(Cliente $cliente, Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        if ((int) $cliente->tenant_id !== $tenantId) {
            abort(403);
        }

        // 1. Órdenes pendientes / acumuladas en cuenta
        $ordenesPendientes = Orden::where('tenant_id', $tenantId)
            ->where('cliente_id', $cliente->id)
            ->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada)
            ->whereIn('estado_pago', [
                EstadoPagoOrden::AcumuladoCuenta,
                EstadoPagoOrden::Pendiente,
                EstadoPagoOrden::Parcial,
            ])
            ->with([
                'vehiculo:id,patente,modelo',
                'items:id,orden_id,descripcion_historica,cantidad,precio_final_unitario,subtotal_bruto,tasa_iva',
            ])
            ->orderByDesc('id')
            ->get();

        // 2. Facturas emitidas al cliente
        $facturas = Factura::where('tenant_id', $tenantId)
            ->where('cliente_id', $cliente->id)
            ->withCount('ordenes')
            ->orderByDesc('id')
            ->get();

        // 3. Recibos / Cobros del cliente
        $cobros = Cobro::where('tenant_id', $tenantId)
            ->where('cliente_id', $cliente->id)
            ->with(['metodos', 'creator:id,name'])
            ->orderByDesc('id')
            ->get();

        // Sesión activa del cajero
        $sesionActiva = SesionCaja::where('tenant_id', $tenantId)
            ->where('cajero_user_id', $user->id)
            ->where('estado', EstadoSesionCaja::Abierta)
            ->with('caja:id,nombre')
            ->first();

        $limite = (float) $cliente->limite_credito;
        $saldo = (float) ($cliente->saldo_pendiente_cache ?? 0);
        $creditoDisponible = $limite > 0 ? max(0.0, $limite - $saldo) : 0.0;
        $porcentajeUso = $limite > 0 ? min(100.0, round(($saldo / $limite) * 100, 1)) : 0.0;

        return Inertia::render('Clientes/CuentaCorriente', [
            'cliente' => $cliente,
            'ordenesPendientes' => $ordenesPendientes,
            'facturas' => $facturas,
            'cobros' => $cobros,
            'sesionActiva' => $sesionActiva,
            'metrics' => [
                'saldo_pendiente' => $saldo,
                'limite_credito' => $limite,
                'credito_disponible' => $creditoDisponible,
                'porcentaje_uso' => $porcentajeUso,
                'ordenes_pendientes_count' => $ordenesPendientes->count(),
                'facturas_count' => $facturas->count(),
                'cobros_count' => $cobros->count(),
            ],
        ]);
    }
}
