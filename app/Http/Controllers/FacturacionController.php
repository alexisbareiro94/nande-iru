<?php

namespace App\Http\Controllers;

use App\Actions\Caja\ProcessCashRegisterPaymentAction;
use App\Actions\Clientes\CreateClienteAction;
use App\Actions\Facturacion\AssignOrdersToBillingClientAction;
use App\Actions\Facturacion\ConsolidatePendingInvoiceAction;
use App\Actions\Facturacion\GetNextInvoiceNumberAction;
use App\Actions\Facturacion\VoidInvoiceAction;
use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\EstadoSesionCaja;
use App\Enums\TasaIva;
use App\Http\Requests\Facturacion\AccumulateOrdersForBillingRequest;
use App\Http\Requests\Facturacion\ConsolidateInvoiceRequest;
use App\Http\Requests\Facturacion\PayConsolidatedInvoiceRequest;
use App\Http\Requests\Facturacion\QuickStoreBillingClientRequest;
use App\Http\Requests\Facturacion\UnaccumulateOrdersForBillingRequest;
use App\Models\Cliente;
use App\Models\Factura;
use App\Models\Orden;
use App\Models\SesionCaja;
use App\Models\Tenant;
use App\Models\User;
use App\Services\EndOfMonthInvoicingReminderService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FacturacionController extends Controller
{
    public function index(Request $request, GetNextInvoiceNumberAction $nextInvoiceAction): Response
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $search = $request->string('search')->trim()->toString();
        $clienteId = $request->integer('cliente_id') ?: null;
        $estado = $request->string('estado')->trim()->toString() ?: null;
        $condicion = $request->string('condicion')->trim()->toString() ?: null;
        $fechaDesde = $request->date('fecha_desde') ?: null;
        $fechaHasta = $request->date('fecha_hasta') ?: null;

        $facturasQuery = Factura::where('tenant_id', $tenantId)
            ->with(['cliente:id,nombre_razon_social,ruc_ci', 'creator:id,name'])
            ->withCount('ordenes')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('numero_factura', 'like', "%{$search}%")
                        ->orWhere('timbrado', 'like', "%{$search}%")
                        ->orWhere('razon_social_impresa', 'ilike', "%{$search}%")
                        ->orWhere('ruc_ci_impreso', 'like', "%{$search}%");
                });
            })
            ->when($clienteId !== null, fn ($q) => $q->where('cliente_id', $clienteId))
            ->when($estado !== null, fn ($q) => $q->where('estado', $estado))
            ->when($condicion !== null, fn ($q) => $q->where('condicion_venta', $condicion))
            ->when($fechaDesde !== null, fn ($q) => $q->whereDate('fecha_emision', '>=', $fechaDesde))
            ->when($fechaHasta !== null, fn ($q) => $q->whereDate('fecha_emision', '<=', $fechaHasta))
            ->orderByDesc('id');

        $facturas = $facturasQuery->paginate(15)->withQueryString();

        // Órdenes y cobros pendientes de facturar para la bandeja
        $ordenesPendientes = Orden::where('tenant_id', $tenantId)
            ->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada)
            ->where('estado_facturacion', EstadoFacturacion::NoFacturado)
            ->with([
                'cliente:id,nombre_razon_social,ruc_ci,saldo_pendiente_cache',
                'clienteFacturacion:id,nombre_razon_social,ruc_ci,telefono,saldo_pendiente_cache',
                'vehiculo:id,patente,modelo',
                'items:id,orden_id,descripcion_historica,cantidad,precio_final_unitario,subtotal_bruto,tasa_iva',
                'imputaciones.cobro:id,numero_recibo,fecha_cobro,monto_total_cobrado',
            ])
            ->orderByDesc('id')
            ->get();

        $ordenesAcumuladas = $ordenesPendientes->filter(
            fn (Orden $orden): bool => $orden->cliente_facturacion_id !== null
        );
        $ordenesSinAcumular = $ordenesPendientes->filter(
            fn (Orden $orden): bool => $orden->cliente_facturacion_id === null
        )->values();

        $gruposAcumulados = $ordenesAcumuladas
            ->groupBy('cliente_facturacion_id')
            ->map(function ($orders, $clienteFacturacionId): array {
                /** @var Orden $primeraOrden */
                $primeraOrden = $orders->first();
                $clienteFact = $primeraOrden->clienteFacturacion;

                $gravado10 = 0.0;
                $gravado5 = 0.0;
                $exento = 0.0;

                foreach ($orders as $orden) {
                    foreach ($orden->items as $item) {
                        $subtotal = round((float) $item->subtotal_bruto, 2);
                        if ($subtotal <= 0) {
                            continue;
                        }
                        $tasa = $item->tasa_iva instanceof TasaIva
                            ? $item->tasa_iva->value
                            : (int) $item->tasa_iva;

                        if ($tasa === 10) {
                            $gravado10 += $subtotal;
                        } elseif ($tasa === 5) {
                            $gravado5 += $subtotal;
                        } else {
                            $exento += $subtotal;
                        }
                    }
                }

                $gravado10 = round($gravado10, 2);
                $gravado5 = round($gravado5, 2);
                $exento = round($exento, 2);
                $iva10 = round($gravado10 / 11, 2);
                $iva5 = round($gravado5 / 21, 2);
                $totalIva = round($iva10 + $iva5, 2);
                $totalFactura = round($gravado10 + $gravado5 + $exento, 2);
                $todasPagadas = $orders->every(
                    fn (Orden $orden): bool => $orden->estado_pago === EstadoPagoOrden::Pagado
                );

                return [
                    'cliente_id' => (int) $clienteFacturacionId,
                    'cliente' => $clienteFact ? [
                        'id' => $clienteFact->id,
                        'nombre_razon_social' => $clienteFact->nombre_razon_social,
                        'ruc_ci' => $clienteFact->ruc_ci,
                        'telefono' => $clienteFact->telefono,
                    ] : null,
                    'ordenes_count' => $orders->count(),
                    'total_monto' => $totalFactura > 0 ? $totalFactura : round((float) $orders->sum('total_general'), 2),
                    'total_gravado_10' => $gravado10,
                    'total_iva_10' => $iva10,
                    'total_gravado_5' => $gravado5,
                    'total_iva_5' => $iva5,
                    'total_exento' => $exento,
                    'total_iva' => $totalIva,
                    'todas_pagadas' => $todasPagadas,
                    'condicion_sugerida' => $todasPagadas ? 'contado' : 'credito',
                    'ordenes' => $orders->values()->all(),
                ];
            })
            ->sortByDesc('total_monto')
            ->values()
            ->all();

        // Clientes con órdenes pendientes de facturación para el selector del modal de emisión
        $clientesConPendientes = Cliente::where('tenant_id', $tenantId)
            ->where(function ($q): void {
                $q->whereHas('ordenes', function ($sub): void {
                    $sub->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada)
                        ->where('estado_facturacion', EstadoFacturacion::NoFacturado)
                        ->whereNull('cliente_facturacion_id');
                })->orWhereHas('ordenesFacturacion', function ($sub): void {
                    $sub->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada)
                        ->where('estado_facturacion', EstadoFacturacion::NoFacturado);
                });
            })
            ->orderBy('nombre_razon_social')
            ->get(['id', 'nombre_razon_social', 'ruc_ci', 'saldo_pendiente_cache']);

        // Catálogo completo de clientes activos para acumular facturas sin emitir aún
        $clientesTodos = Cliente::where('tenant_id', $tenantId)
            ->where('activo', true)
            ->orderBy('nombre_razon_social')
            ->get(['id', 'nombre_razon_social', 'ruc_ci', 'telefono', 'tipo_cliente', 'direccion']);

        // Sesión activa del cajero
        $sesionActiva = SesionCaja::where('tenant_id', $tenantId)
            ->where('cajero_user_id', $user->id)
            ->where('estado', EstadoSesionCaja::Abierta)
            ->with('caja:id,nombre')
            ->first();

        $inicioMes = now()->startOfMonth()->toDateString();
        $stats = [
            'total_facturado_mes' => (float) Factura::where('tenant_id', $tenantId)
                ->where('estado', 'emitida')
                ->whereDate('fecha_emision', '>=', $inicioMes)
                ->sum('total_factura'),
            'facturas_emitidas_mes' => Factura::where('tenant_id', $tenantId)
                ->where('estado', 'emitida')
                ->whereDate('fecha_emision', '>=', $inicioMes)
                ->count(),
            'facturas_anuladas_mes' => Factura::where('tenant_id', $tenantId)
                ->where('estado', 'anulada')
                ->whereDate('fecha_emision', '>=', $inicioMes)
                ->count(),
            'ordenes_pendientes_facturacion' => $ordenesPendientes->count(),
            'clientes_acumulados_count' => count($gruposAcumulados),
            'ordenes_acumuladas_count' => $ordenesAcumuladas->count(),
            'monto_acumulado_total' => round((float) $ordenesAcumuladas->sum('total_general'), 2),
            'ordenes_sin_acumular_count' => $ordenesSinAcumular->count(),
        ];

        return Inertia::render('Facturacion/Index', [
            'facturas' => $facturas,
            'ordenesPendientes' => $ordenesPendientes,
            'gruposAcumulados' => $gruposAcumulados,
            'ordenesSinAcumular' => $ordenesSinAcumular,
            'clientes' => $clientesConPendientes,
            'clientesTodos' => $clientesTodos,
            'sesionActiva' => $sesionActiva,
            'proximaFactura' => $nextInvoiceAction->execute($tenantId),
            'filters' => [
                'search' => $search,
                'cliente_id' => $clienteId,
                'estado' => $estado,
                'condicion' => $condicion,
                'fecha_desde' => $fechaDesde?->toDateString(),
                'fecha_hasta' => $fechaHasta?->toDateString(),
            ],
            'stats' => $stats,
        ]);
    }

    public function consolidate(ConsolidateInvoiceRequest $request, ConsolidatePendingInvoiceAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     cliente_id: int,
         *     timbrado: string,
         *     establecimiento: string,
         *     punto_expedicion: string,
         *     numero_factura: string,
         *     fecha_emision?: ?string,
         *     condicion_venta?: ?string,
         *     orden_ids: list<int>,
         *     razon_social_impresa?: ?string,
         *     ruc_ci_impreso?: ?string
         * } $validated */
        $validated = $request->validated();

        $factura = $action->execute($tenantId, $user->id, $validated);

        return redirect()->route('facturas.show', $factura)
            ->with('success', "Factura N° {$factura->nro_completo} generada exitosamente por un total de ".number_format((float) $factura->total_factura, 0, ',', '.').' Gs.');
    }

    public function accumulateToClient(
        AccumulateOrdersForBillingRequest $request,
        AssignOrdersToBillingClientAction $action
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     cliente_id: int,
         *     orden_ids: list<int>
         * } $validated */
        $validated = $request->validated();

        try {
            $ordenes = $action->execute($tenantId, $validated['orden_ids'], (int) $validated['cliente_id']);
            $clienteNombre = $ordenes->first()?->clienteFacturacion?->nombre_razon_social ?? 'el cliente seleccionado';
            $cantidad = $ordenes->count();

            return redirect()->back()->with(
                'success',
                "{$cantidad} orden(es) acumulada(s) para facturar a '{$clienteNombre}' (sin emitir factura aún)."
            );
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function removeAccumulation(
        UnaccumulateOrdersForBillingRequest $request,
        AssignOrdersToBillingClientAction $action
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     orden_ids: list<int>
         * } $validated */
        $validated = $request->validated();

        try {
            $ordenes = $action->execute($tenantId, $validated['orden_ids'], null);
            $cantidad = $ordenes->count();

            return redirect()->back()->with(
                'success',
                "Se quitó la acumulación de {$cantidad} orden(es)."
            );
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function quickStoreClient(
        QuickStoreBillingClientRequest $request,
        CreateClienteAction $action
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     nombre_razon_social: string,
         *     tipo_cliente?: ?string,
         *     ruc_ci: string,
         *     telefono?: ?string,
         *     direccion?: ?string
         * } $validated */
        $validated = $request->validated();

        $cliente = $action->execute($tenantId, [
            ...$validated,
            'permite_cuenta_corriente' => false,
            'limite_credito' => 0,
            'activo' => true,
        ]);

        return response()->json([
            'cliente' => $cliente->only([
                'id',
                'nombre_razon_social',
                'ruc_ci',
                'telefono',
                'tipo_cliente',
                'direccion',
            ]),
        ], 201);
    }

    public function show(Factura $factura, Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        if ((int) $factura->tenant_id !== $tenantId) {
            abort(403);
        }

        $factura->load([
            'cliente',
            'creator:id,name',
            'items.ordenItem',
            'ordenes.vehiculo:id,patente,modelo',
            'imputaciones.cobro.metodos',
        ]);

        $sesionActiva = SesionCaja::where('tenant_id', $tenantId)
            ->where('cajero_user_id', $user->id)
            ->where('estado', EstadoSesionCaja::Abierta)
            ->with('caja:id,nombre')
            ->first();

        return Inertia::render('Facturacion/Show', [
            'factura' => $factura,
            'sesionActiva' => $sesionActiva,
        ]);
    }

    public function anular(Factura $factura, Request $request, VoidInvoiceAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        if ((int) $factura->tenant_id !== $tenantId) {
            abort(403);
        }

        $action->execute($tenantId, $user->id, $factura);

        return redirect()->back()
            ->with('success', "La Factura N° {$factura->nro_completo} ha sido anulada y sus órdenes fueron liberadas para refacturación.");
    }

    public function pay(PayConsolidatedInvoiceRequest $request, Factura $factura, ProcessCashRegisterPaymentAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        if ((int) $factura->tenant_id !== $tenantId) {
            abort(403);
        }

        /** @var array{
         *     sesion_caja_id: int,
         *     metodos_pago: list<array{
         *         metodo_pago: string,
         *         monto: float|int,
         *         referencia_comprobante?: ?string
         *     }>,
         *     observaciones?: ?string
         * } $validated */
        $validated = $request->validated();

        $cobro = $action->execute($tenantId, $user->id, [
            'sesion_caja_id' => $validated['sesion_caja_id'],
            'cliente_id' => $factura->cliente_id,
            'factura_id' => $factura->id,
            'metodos_pago' => $validated['metodos_pago'],
            'observaciones' => $validated['observaciones'] ?? "Cobro diferido de Factura {$factura->nro_completo}",
        ]);

        return redirect()->back()
            ->with('success', "Factura N° {$factura->nro_completo} cobrada con éxito bajo el Recibo N° {$cobro->numero_recibo}.");
    }

    public function nextNumber(Request $request, GetNextInvoiceNumberAction $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $result = $action->execute(
            $tenantId,
            $request->string('timbrado')->trim()->toString() ?: null,
            $request->string('establecimiento')->trim()->toString() ?: null,
            $request->string('punto_expedicion')->trim()->toString() ?: null,
        );

        return response()->json($result);
    }

    public function print(Factura $factura): Response
    {
        /** @var User $user */
        $user = request()->user();
        $tenantId = (int) $user->tenant_id;

        if ((int) $factura->tenant_id !== $tenantId) {
            abort(403);
        }

        $factura->load([
            'tenant',
            'cliente',
            'creator',
            'ordenes.items.producto',
            'ordenes.items.servicio',
            'ordenes.vehiculo.marca',
        ]);

        return Inertia::render('Facturacion/Print', [
            'factura' => $factura,
            'tenant' => $factura->tenant,
        ]);
    }

    public function sendTestAlertEmail(Request $request, EndOfMonthInvoicingReminderService $reminderService): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Tenant $tenant */
        $tenant = Tenant::findOrFail($user->tenant_id);

        $targetEmail = $request->string('email')->trim()->toString() ?: $user->email;

        $result = $reminderService->sendEndOfMonthEmail(
            tenant: $tenant,
            date: now(),
            force: true,
            testEmail: $targetEmail
        );

        if ($result['sent']) {
            $count = $result['summary']['total_ordenes'] ?? 0;

            return redirect()->back()->with('success', "Correo de prueba enviado exitosamente a {$targetEmail} con {$count} orden(es) acumulada(s).");
        }

        $reason = $result['reason'] ?? 'Error desconocido';

        return redirect()->back()->with('error', "No se pudo enviar el correo de alerta: {$reason}.");
    }
}
