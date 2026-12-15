<?php

namespace App\Http\Controllers;

use App\Actions\Caja\AccumulateCustomerChargeAction;
use App\Actions\Caja\ApplyOrderDiscountAction;
use App\Actions\Caja\CancelSaleAction;
use App\Actions\Caja\CloseCashRegisterAction;
use App\Actions\Caja\DeleteSaleWithoutTraceAction;
use App\Actions\Caja\OpenCashSessionAction;
use App\Actions\Caja\ProcessCashRegisterPaymentAction;
use App\Actions\Caja\RecordManualCashMovementAction;
use App\Actions\Facturacion\GetNextInvoiceNumberAction;
use App\Actions\Taller\CreateQuickServiceAction;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Http\Requests\Caja\ApplyDiscountRequest;
use App\Http\Requests\Caja\CancelSaleRequest;
use App\Http\Requests\Caja\CloseCashRegisterRequest;
use App\Http\Requests\Caja\ManualMovementRequest;
use App\Http\Requests\Caja\OpenCashSessionRequest;
use App\Http\Requests\Caja\ProcessPaymentRequest;
use App\Http\Requests\Caja\QuickServiceRequest;
use App\Models\Caja;
use App\Models\CatalogoServicio;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\MovimientoCaja;
use App\Models\Orden;
use App\Models\Producto;
use App\Models\SesionCaja;
use App\Models\User;
use App\Models\Vehiculo;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CajaController extends Controller
{
    public function index(Request $request, GetNextInvoiceNumberAction $nextInvoiceAction): Response
    {
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $sesionActiva = SesionCaja::where('tenant_id', $tenantId)
            ->where('cajero_user_id', $user->id)
            ->where('estado', EstadoSesionCaja::Abierta)
            ->with(['caja', 'cajero'])
            ->first();

        $otraSesionAbierta = null;
        if ($sesionActiva === null) {
            $otraSesionAbierta = SesionCaja::where('tenant_id', $tenantId)
                ->where('estado', EstadoSesionCaja::Abierta)
                ->with(['caja', 'cajero'])
                ->first();
        }

        // Bandeja de órdenes pendientes de cobro
        $ordenesPendientes = Orden::where('tenant_id', $tenantId)
            ->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada)
            ->whereIn('estado_pago', [
                EstadoPagoOrden::Pendiente,
                EstadoPagoOrden::Parcial,
                EstadoPagoOrden::AcumuladoCuenta,
            ])
            ->with([
                'cliente:id,nombre_razon_social,ruc_ci,permite_cuenta_corriente,saldo_pendiente_cache,limite_credito',
                'vehiculo:id,patente,modelo',
                'items:id,orden_id,tipo_item,producto_id,catalogo_servicio_id,descripcion_historica,cantidad,precio_unitario_con_iva,descuento_monto,precio_final_unitario,subtotal_bruto,tasa_iva',
            ])
            ->orderByDesc('id')
            ->get();

        // Recibos / cobros recientes (se envían los últimos 50 para permitir filtro entre sesión actual e historial)
        $cobrosRecientes = Cobro::where('tenant_id', $tenantId)
            ->with([
                'cliente:id,nombre_razon_social,ruc_ci',
                'metodos',
                'imputaciones.orden:id,numero_orden,total_general,estado_operativo',
                'imputaciones.factura:id,establecimiento,punto_expedicion,numero_factura,estado',
                'sesionCaja.caja:id,nombre',
                'creator:id,name',
                'anulador:id,name',
            ])
            ->orderByDesc('id')
            ->take(50)
            ->get();

        // Movimientos de caja de la sesión activa con referencia enriquecida a ventas/devoluciones
        $movimientosRecientes = collect();
        if ($sesionActiva !== null) {
            $movimientosRecientes = $sesionActiva->movimientos()
                ->with('creator:id,name')
                ->orderByDesc('id')
                ->take(50)
                ->get();

            $cobroIds = $movimientosRecientes
                ->filter(fn ($mov): bool => $mov instanceof MovimientoCaja && in_array($mov->origen_type, ['cobro', Cobro::class], true) && $mov->origen_id !== null)
                ->pluck('origen_id')
                ->unique()
                ->values()
                ->all();

            if (! empty($cobroIds)) {
                $cobrosRef = Cobro::where('tenant_id', $tenantId)
                    ->whereIn('id', $cobroIds)
                    ->with(['cliente:id,nombre_razon_social', 'imputaciones.orden:id,numero_orden'])
                    ->get()
                    ->keyBy('id');

                $movimientosRecientes->each(function ($mov) use ($cobrosRef): void {
                    if (! $mov instanceof MovimientoCaja || ! in_array($mov->origen_type, ['cobro', Cobro::class], true) || $mov->origen_id === null) {
                        return;
                    }

                    /** @var Cobro|null $cobroRef */
                    $cobroRef = $cobrosRef->get($mov->origen_id);
                    if ($cobroRef === null) {
                        return;
                    }

                    $metodoDev = $cobroRef->metodo_devolucion instanceof MetodoPago
                        ? $cobroRef->metodo_devolucion->value
                        : $cobroRef->metodo_devolucion;

                    $mov->setAttribute('cobro_referencia', [
                        'id' => $cobroRef->id,
                        'numero_recibo' => $cobroRef->numero_recibo,
                        'estado' => $cobroRef->estado,
                        'cliente_nombre' => $cobroRef->cliente?->nombre_razon_social ?? 'Consumidor Final',
                        'numeros_orden' => $cobroRef->imputaciones
                            ->map(fn ($imp) => $imp->orden?->numero_orden)
                            ->filter()
                            ->values()
                            ->all(),
                        'metodo_devolucion' => $metodoDev,
                        'referencia_devolucion' => $cobroRef->referencia_devolucion,
                    ]);
                });
            }
        }

        // Historial de sesiones recientes
        $historialSesiones = SesionCaja::where('tenant_id', $tenantId)
            ->with(['caja:id,nombre', 'cajero:id,name'])
            ->orderByDesc('id')
            ->take(8)
            ->get();

        return Inertia::render('Caja/Index', [
            'sesionActiva' => $sesionActiva,
            'otraSesionAbierta' => $otraSesionAbierta,
            'cajasDisponibles' => Caja::where('tenant_id', $tenantId)->where('activa', true)->get(['id', 'nombre']),
            'ordenesPendientes' => $ordenesPendientes,
            'cobrosRecientes' => $cobrosRecientes,
            'movimientosRecientes' => $movimientosRecientes,
            'historialSesiones' => $historialSesiones,
            'clientes' => Cliente::orderBy('nombre_razon_social')
                ->get(['id', 'nombre_razon_social', 'ruc_ci', 'telefono', 'permite_cuenta_corriente', 'saldo_pendiente_cache', 'limite_credito']),
            'vehiculos' => Vehiculo::orderBy('patente')
                ->get(['id', 'cliente_id', 'patente', 'modelo']),
            'servicios' => CatalogoServicio::where('activo', true)
                ->with('categoria:id,nombre')
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'codigo', 'categoria_id', 'precio_base', 'tasa_iva']),
            'productos' => Producto::where('activo', true)
                ->with(['marca:id,nombre', 'categoria:id,nombre'])
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'codigo_sku', 'medida_cubierta', 'marca_id', 'categoria_id', 'stock_actual', 'precio_venta_sugerido', 'tasa_iva']),
            'proximaFactura' => $nextInvoiceAction->execute($tenantId),
        ]);
    }

    public function openSession(OpenCashSessionRequest $request, OpenCashSessionAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     caja_id: int,
         *     monto_apertura_efectivo: float|int,
         *     observaciones?: ?string
         * } $validated */
        $validated = $request->validated();

        $sesion = $action->execute($tenantId, $user->id, $validated);

        return redirect()->route('caja.index')
            ->with('success', "Sesión de caja abierta correctamente en {$sesion->caja->nombre} con fondo de ".number_format((float) $sesion->monto_apertura_efectivo, 0, ',', '.').' Gs.');
    }

    public function closeSession(CloseCashRegisterRequest $request, SesionCaja $sesion, CloseCashRegisterAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $this->authorizeTenant($sesion);

        /** @var array{
         *     saldo_declarado_cierre: float|int,
         *     observaciones?: ?string
         * } $validated */
        $validated = $request->validated();

        $sesionCerrada = $action->execute($tenantId, $user->id, $sesion, $validated);

        $diferencia = (float) $sesionCerrada->diferencia_arqueo;
        $difTexto = $diferencia === 0.0
            ? 'Arqueo exacto sin diferencias.'
            : ($diferencia > 0
                ? 'Sobrante de '.number_format($diferencia, 0, ',', '.').' Gs.'
                : 'Faltante de '.number_format(abs($diferencia), 0, ',', '.').' Gs.');

        return redirect()->route('caja.index')
            ->with('success', "Caja cerrada correctamente. {$difTexto}");
    }

    public function storePayment(ProcessPaymentRequest $request, ProcessCashRegisterPaymentAction $action, AccumulateCustomerChargeAction $accumulateAction): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     sesion_caja_id: int,
         *     cliente_id?: ?int,
         *     orden_ids: list<int>,
         *     tipo_facturacion?: ?string,
         *     factura_timbrado?: ?string,
         *     factura_establecimiento?: ?string,
         *     factura_punto_expedicion?: ?string,
         *     factura_numero?: ?string,
         *     factura_razon_social?: ?string,
         *     factura_ruc_ci?: ?string,
         *     metodos_pago?: list<array{
         *         metodo_pago: string,
         *         monto: float|int,
         *         referencia_comprobante?: ?string
         *     }>,
         *     observaciones?: ?string
         * } $validated */
        $validated = $request->validated();

        if (($validated['tipo_facturacion'] ?? '') === 'acumular') {
            if (empty($validated['cliente_id'])) {
                return redirect()->back()->with('error', 'Debe asignar un cliente a la orden para acumular en cuenta corriente.');
            }
            $cliente = Cliente::where('tenant_id', $tenantId)->findOrFail($validated['cliente_id']);
            foreach ($validated['orden_ids'] as $ordId) {
                $orden = Orden::where('tenant_id', $tenantId)->findOrFail($ordId);
                $accumulateAction->execute($tenantId, $user->id, $orden);
            }

            return redirect()->route('caja.index')
                ->with('success', "Orden acumulada con éxito a la cuenta corriente del cliente '{$cliente->nombre_razon_social}'. Podrá facturarse a fin de mes.");
        }

        $cobro = $action->execute($tenantId, $user->id, $validated);

        $facturaMsg = '';
        $primeraImputacion = $cobro->imputaciones()->whereNotNull('factura_id')->with('factura')->first();
        if ($primeraImputacion && $primeraImputacion->factura) {
            $facturaMsg = " y Factura Legal N° {$primeraImputacion->factura->nro_completo} emitida";
        }

        $cobro->loadMissing(['cliente', 'imputaciones.orden']);
        $ordenIds = $cobro->imputaciones->pluck('orden_id')->filter()->values()->all();
        $primerOrden = $cobro->imputaciones->first()?->orden;

        return redirect()->route('caja.index')
            ->with('success', "Cobro registrado con éxito. Recibo #{$cobro->numero_recibo}{$facturaMsg} por ".number_format((float) $cobro->monto_total_cobrado, 0, ',', '.').' Gs.')
            ->with('postCobro', [
                'cobro_id' => $cobro->id,
                'numero_recibo' => $cobro->numero_recibo,
                'monto_total' => (float) $cobro->monto_total_cobrado,
                'cliente_id' => $cobro->cliente_id,
                'cliente_nombre' => $cobro->cliente?->nombre_razon_social ?? 'Consumidor Final',
                'cliente_ruc' => $cobro->cliente?->ruc_ci ?? '44444401-7',
                'orden_ids' => $ordenIds,
                'numero_orden' => $primerOrden?->numero_orden ?? '',
                'ya_facturado' => $primeraImputacion !== null,
            ]);
    }

    public function quickService(QuickServiceRequest $request, CreateQuickServiceAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     cliente_id?: ?int,
         *     vehiculo_id?: ?int,
         *     observaciones?: ?string,
         *     items: list<array{
         *         tipo_item: string,
         *         producto_id?: ?int,
         *         catalogo_servicio_id?: ?int,
         *         tecnico_ejecutor_id?: ?int,
         *         cantidad: float|int,
         *         precio_unitario_con_iva?: ?float,
         *         descuento_monto?: ?float
         *     }>,
         *     sesion_caja_id?: ?int,
         *     metodos_pago?: list<array{
         *         metodo_pago: string,
         *         monto: float|int,
         *         referencia_comprobante?: ?string
         *     }>
         * } $validated */
        $validated = $request->validated();

        $orden = $action->execute($tenantId, $user->id, $validated);

        $facturaMsg = '';
        $primeraImputacion = $orden->imputaciones()->whereNotNull('factura_id')->with('factura')->first();
        if ($primeraImputacion && $primeraImputacion->factura) {
            $facturaMsg = " y Factura Legal N° {$primeraImputacion->factura->nro_completo} emitida";
        }

        $fichaPendienteSuffix = $orden->ordenTrabajo?->requiere_completar_ficha
            ? ' Guardada en Taller para completar datos.'
            : '';

        $msg = match (true) {
            $orden->estado_pago === EstadoPagoOrden::AcumuladoCuenta => "Orden #{$orden->numero_orden} devengada a la cuenta corriente del cliente.{$fichaPendienteSuffix}",
            $orden->estado_pago === EstadoPagoOrden::Pagado => "Orden #{$orden->numero_orden} registrada y cobrada con éxito{$facturaMsg}.{$fichaPendienteSuffix}",
            default => "Orden #{$orden->numero_orden} emitida y cargada a la bandeja de cobro.{$fichaPendienteSuffix}",
        };

        $redirect = redirect()->route('caja.index')->with('success', $msg);

        $imputacion = $orden->imputaciones()->with(['cobro.cliente'])->latest('id')->first();
        $cobro = $imputacion?->cobro;
        if ($cobro !== null) {
            $redirect->with('postCobro', [
                'cobro_id' => $cobro->id,
                'numero_recibo' => $cobro->numero_recibo,
                'monto_total' => (float) $cobro->monto_total_cobrado,
                'cliente_id' => $cobro->cliente_id,
                'cliente_nombre' => $cobro->cliente?->nombre_razon_social ?? 'Consumidor Final',
                'cliente_ruc' => $cobro->cliente?->ruc_ci ?? '44444401-7',
                'orden_ids' => [$orden->id],
                'numero_orden' => $orden->numero_orden,
                'ya_facturado' => $primeraImputacion !== null,
            ]);
        }

        return $redirect;
    }

    public function manualMovement(ManualMovementRequest $request, RecordManualCashMovementAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     sesion_caja_id: int,
         *     tipo: string,
         *     categoria_movimiento: string,
         *     monto: float|int,
         *     concepto: string,
         *     metodo_pago?: ?string
         * } $validated */
        $validated = $request->validated();

        $mov = $action->execute($tenantId, $user->id, $validated);

        return redirect()->route('caja.index')
            ->with('success', "Movimiento de {$mov->tipo} registrado correctamente (".number_format((float) $mov->monto, 0, ',', '.').' Gs.).');
    }

    public function accumulateCharge(Orden $orden, AccumulateCustomerChargeAction $action, Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $this->authorizeTenant($orden);

        $action->execute($tenantId, $user->id, $orden);

        return redirect()->back()
            ->with('success', "La orden #{$orden->numero_orden} fue devengada a la cuenta corriente del cliente.");
    }

    public function applyDiscount(ApplyDiscountRequest $request, Orden $orden, ApplyOrderDiscountAction $action): RedirectResponse
    {
        $this->authorizeTenant($orden);

        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     tipo_descuento?: 'items'|'total',
         *     descuento_total?: ?float,
         *     porcentaje_total?: ?float,
         *     items?: list<array{
         *         id: int,
         *         descuento_monto: float|int
         *     }>
         * } $validated */
        $validated = $request->validated();

        $action->execute($tenantId, $user->id, $orden, $validated);

        return redirect()->route('caja.index')
            ->with('success', "Descuento aplicado con éxito a la orden #{$orden->numero_orden}. Nuevo total a cobrar: ".number_format((float) $orden->saldo_pendiente, 0, ',', '.').' Gs.');
    }

    public function receipt(Cobro $cobro, Request $request): Response
    {
        $this->authorizeTenant($cobro);

        $cobro->load([
            'cliente',
            'metodos',
            'imputaciones.orden.items.producto',
            'imputaciones.orden.items.servicio',
            'sesionCaja.caja',
            'creator',
            'anulador',
        ]);

        return Inertia::render('Caja/Receipt', [
            'cobro' => $cobro,
        ]);
    }

    public function cancelSale(CancelSaleRequest $request, Cobro $cobro, CancelSaleAction $action): RedirectResponse
    {
        $this->authorizeTenant($cobro);

        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     sesion_caja_id: int,
         *     metodo_devolucion: string,
         *     referencia_devolucion?: ?string,
         *     motivo: string,
         *     devolver_stock?: bool
         * } $validated */
        $validated = $request->validated();

        try {
            $cobroAnulado = $action->execute($tenantId, $user->id, $cobro, $validated);

            return redirect()->route('caja.index')
                ->with('success', "Venta {$cobroAnulado->numero_recibo} anulada y devolución registrada en caja por ".number_format((float) $cobroAnulado->monto_total_cobrado, 0, ',', '.').' Gs.');
        } catch (DomainException $e) {
            return redirect()->back()
                ->with('error', $e->getMessage());
        }
    }

    public function destroySaleWithoutTrace(Request $request, Cobro $cobro, DeleteSaleWithoutTraceAction $action): RedirectResponse
    {
        $this->authorizeTenant($cobro);

        /** @var User $user */
        $user = $request->user();
        if (! $user->isAdmin()) {
            abort(403, 'Solo un administrador puede eliminar ventas sin rastro.');
        }

        $tenantId = (int) $user->tenant_id;

        try {
            $deletedInfo = $action->execute($tenantId, $user, $cobro);
            $ordenesText = ! empty($deletedInfo['numeros_orden'])
                ? ' (Orden #'.implode(', #', $deletedInfo['numeros_orden']).')'
                : '';

            return redirect()->route('caja.index')
                ->with('success', "Venta {$deletedInfo['numero_recibo']}{$ordenesText} eliminada por completo sin dejar rastro.");
        } catch (DomainException $e) {
            return redirect()->back()
                ->with('error', $e->getMessage());
        }
    }

    private function authorizeTenant(object $model): void
    {
        /** @var User $user */
        $user = request()->user();
        if ((int) $model->tenant_id !== (int) $user->tenant_id) {
            abort(403, 'Acceso no autorizado para este taller.');
        }
    }
}
