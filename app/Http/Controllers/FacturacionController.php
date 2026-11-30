<?php

namespace App\Http\Controllers;

use App\Actions\Caja\ProcessCashRegisterPaymentAction;
use App\Actions\Facturacion\ConsolidatePendingInvoiceAction;
use App\Actions\Facturacion\GetNextInvoiceNumberAction;
use App\Actions\Facturacion\VoidInvoiceAction;
use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoSesionCaja;
use App\Http\Requests\Facturacion\ConsolidateInvoiceRequest;
use App\Http\Requests\Facturacion\PayConsolidatedInvoiceRequest;
use App\Models\Cliente;
use App\Models\Factura;
use App\Models\Orden;
use App\Models\SesionCaja;
use App\Models\Tenant;
use App\Models\User;
use App\Services\EndOfMonthInvoicingReminderService;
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
                'vehiculo:id,patente,modelo',
                'items:id,orden_id,descripcion_historica,cantidad,precio_final_unitario,subtotal_bruto,tasa_iva',
                'imputaciones.cobro:id,numero_recibo,fecha_cobro,monto_total_cobrado',
            ])
            ->orderByDesc('id')
            ->take(100)
            ->get();

        // Clientes con órdenes pendientes de facturación para el selector del modal
        $clientesConPendientes = Cliente::where('tenant_id', $tenantId)
            ->whereHas('ordenes', function ($q): void {
                $q->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada)
                    ->where('estado_facturacion', EstadoFacturacion::NoFacturado);
            })
            ->orderBy('nombre_razon_social')
            ->get(['id', 'nombre_razon_social', 'ruc_ci', 'saldo_pendiente_cache']);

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
            'ordenes_pendientes_facturacion' => Orden::where('tenant_id', $tenantId)
                ->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada)
                ->where('estado_facturacion', EstadoFacturacion::NoFacturado)
                ->count(),
        ];

        return Inertia::render('Facturacion/Index', [
            'facturas' => $facturas,
            'ordenesPendientes' => $ordenesPendientes,
            'clientes' => $clientesConPendientes,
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
