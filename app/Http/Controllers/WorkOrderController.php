<?php

namespace App\Http\Controllers;

use App\Actions\Taller\AddOrdenItemAction;
use App\Actions\Taller\CancelOrderAction;
use App\Actions\Taller\CompleteWorkOrderAction;
use App\Actions\Taller\CreateWorkOrderAction;
use App\Actions\Taller\DeleteWorkOrderPhotoAction;
use App\Actions\Taller\QuickRegisterClientAndVehicleAction;
use App\Actions\Taller\RemoveOrdenItemAction;
use App\Actions\Taller\UpdateOrdenItemAction;
use App\Actions\Taller\UpdateWorkOrderMetadataAction;
use App\Actions\Taller\UploadWorkOrderPhotoAction;
use App\Enums\CargoEmpleado;
use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\TipoCliente;
use App\Enums\TipoMarca;
use App\Http\Requests\Taller\CancelWorkOrderRequest;
use App\Http\Requests\Taller\CompleteWorkOrderRequest;
use App\Http\Requests\Taller\QuickRegisterClientVehicleRequest;
use App\Http\Requests\Taller\StoreOrdenItemRequest;
use App\Http\Requests\Taller\StoreWorkOrderRequest;
use App\Http\Requests\Taller\UpdateOrdenItemRequest;
use App\Http\Requests\Taller\UpdateWorkOrderMetadataRequest;
use App\Http\Requests\Taller\UploadWorkOrderPhotoRequest;
use App\Models\ArchivoAdjunto;
use App\Models\CatalogoServicio;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Marca;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\Producto;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\SearchNormalizer;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $estado = $request->string('estado')->trim()->toString();
        $pendientesFicha = $request->boolean('pendientes_ficha');

        $query = Orden::query()
            ->where('origen', 'taller')
            ->with([
                'cliente:id,nombre_razon_social,ruc_ci,telefono',
                'vehiculo:id,patente,modelo,color,medida_cubierta_habitual',
                'ordenTrabajo.tecnicoPrincipal:id,nombre_completo,cargo',
                'items',
            ])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    SearchNormalizer::whereLike($sub, 'numero_orden', $search);
                    $sub->orWhereHas('cliente', function ($c) use ($search): void {
                        SearchNormalizer::whereLike($c, ['nombre_razon_social', 'ruc_ci'], $search);
                    })
                        ->orWhereHas('vehiculo', function ($v) use ($search): void {
                            SearchNormalizer::whereLike($v, ['patente', 'modelo'], $search);
                        });
                });
            })
            ->when($estado !== '', function ($q) use ($estado): void {
                $q->where('estado_operativo', $estado);
            })
            ->when($pendientesFicha, function ($q): void {
                $q->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada->value)
                    ->whereHas('ordenTrabajo', fn ($ot) => $ot->where('requiere_completar_ficha', true));
            })
            ->orderByDesc('id');

        $pendientesFichaCount = Orden::where('origen', 'taller')
            ->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada->value)
            ->whereHas('ordenTrabajo', fn ($ot) => $ot->where('requiere_completar_ficha', true))
            ->count();

        return Inertia::render('Taller/Index', [
            'ordenes' => $query->paginate(15)->withQueryString(),
            'filters' => [
                'search' => $search,
                'estado' => $estado,
                'pendientes_ficha' => $pendientesFicha,
            ],
            'stats' => [
                'total_en_proceso' => Orden::where('origen', 'taller')->where('estado_operativo', EstadoOperativoOrden::EnProceso->value)->count(),
                'total_finalizada_taller' => Orden::where('origen', 'taller')->where('estado_operativo', EstadoOperativoOrden::FinalizadaTaller->value)->count(),
                'total_completadas_hoy' => Orden::where('origen', 'taller')
                    ->where('estado_operativo', EstadoOperativoOrden::Completada->value)
                    ->whereDate('fecha_emision', today())
                    ->count(),
                'total_pendientes_ficha' => $pendientesFichaCount,
            ],
            'estados' => [
                ['value' => 'en_proceso', 'label' => 'En Proceso / Taller'],
                ['value' => 'finalizada_taller', 'label' => 'Finalizada Taller (Pase a Caja)'],
                ['value' => 'completada', 'label' => 'Completada / Cobrada'],
                ['value' => 'anulada', 'label' => 'Anulada'],
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Taller/Create', [
            'preselectedVehiculoId' => $request->filled('vehiculo_id') ? (int) $request->input('vehiculo_id') : null,
            'preselectedClienteId' => $request->filled('cliente_id') ? (int) $request->input('cliente_id') : null,
            'clientes' => Cliente::orderBy('nombre_razon_social')
                ->get(['id', 'nombre_razon_social', 'ruc_ci', 'telefono', 'permite_cuenta_corriente', 'saldo_pendiente_cache']),
            'mecanicos' => Cliente::where('tipo_cliente', TipoCliente::TallerMecanico->value)
                ->orderBy('nombre_razon_social')
                ->get(['id', 'nombre_razon_social', 'ruc_ci', 'telefono']),
            'vehiculos' => Vehiculo::with(['marca:id,nombre', 'cliente:id,nombre_razon_social', 'mecanico:id,nombre_razon_social'])
                ->orderBy('patente')
                ->get(['id', 'cliente_id', 'mecanico_id', 'mecanico_nombre', 'patente', 'modelo', 'marca_id', 'color', 'anio', 'kilometraje_actual', 'medida_cubierta_habitual']),
            'marcas' => Marca::where('tipo', TipoMarca::Vehiculo->value)
                ->orderBy('nombre')
                ->get(['id', 'nombre']),
            'tecnicos' => Empleado::where('activo', true)
                ->whereIn('cargo', [CargoEmpleado::Alineador->value, CargoEmpleado::Gomero->value, CargoEmpleado::Mecanico->value])
                ->orderBy('nombre_completo')
                ->get(['id', 'nombre_completo', 'cargo']),
            'productos' => Producto::where('activo', true)
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'codigo_sku', 'medida_cubierta', 'stock_actual', 'precio_venta_sugerido', 'tasa_iva']),
            'servicios' => CatalogoServicio::where('activo', true)
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'codigo', 'precio_base', 'tasa_iva']),
        ]);
    }

    public function quickRegisterClientVehicle(
        QuickRegisterClientVehicleRequest $request,
        QuickRegisterClientAndVehicleAction $action
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $result = $action->execute($tenantId, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Cliente y vehículo registrados correctamente.',
            'cliente' => $result['cliente'],
            'vehiculo' => $result['vehiculo'],
        ], 201);
    }

    public function store(StoreWorkOrderRequest $request, CreateWorkOrderAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     cliente_id?: ?int,
         *     vehiculo_id: int,
         *     tecnico_principal_id?: ?int,
         *     vendedor_id?: ?int,
         *     kilometraje_ingreso?: ?int,
         *     diagnostico_ingreso?: ?string,
         *     observaciones?: ?string,
         *     checklist_recepcion?: ?array<string, mixed>,
         *     items?: list<array{
         *         tipo_item: string,
         *         producto_id?: ?int,
         *         catalogo_servicio_id?: ?int,
         *         tecnico_ejecutor_id?: ?int,
         *         cantidad: float|int,
         *         precio_unitario_con_iva?: ?float,
         *         descuento_monto?: ?float
         *     }>
         * } $validated */
        $validated = $request->validated();

        $orden = $action->execute($tenantId, $user->id, $validated);

        return redirect()->route('taller.show', $orden->id)
            ->with('success', "Orden de trabajo #{$orden->numero_orden} registrada correctamente.");
    }

    public function show(Orden $orden): Response
    {
        $this->authorizeTenant($orden);

        $orden->load([
            'cliente',
            'vehiculo.marca',
            'vehiculo.mecanico',
            'vendedor',
            'creator',
            'ordenTrabajo.tecnicoPrincipal',
            'ordenTrabajo.archivos.creator',
            'items.producto.marca',
            'items.servicio',
            'items.tecnicoEjecutor',
        ]);

        $puedeCambiarCliente = $orden->estado_operativo !== EstadoOperativoOrden::Anulada
            && $orden->estado_facturacion === EstadoFacturacion::NoFacturado
            && ! $orden->facturas()->where('estado', '!=', 'anulada')->exists()
            && $orden->estado_pago !== EstadoPagoOrden::AcumuladoCuenta;

        return Inertia::render('Taller/Show', [
            'orden' => $orden,
            'puedeCambiarCliente' => $puedeCambiarCliente,
            'clientes' => Cliente::orderBy('nombre_razon_social')
                ->get(['id', 'nombre_razon_social', 'ruc_ci', 'telefono']),
            'mecanicos' => Cliente::where('tipo_cliente', TipoCliente::TallerMecanico->value)
                ->orderBy('nombre_razon_social')
                ->get(['id', 'nombre_razon_social', 'ruc_ci', 'telefono']),
            'vehiculos' => Vehiculo::with(['marca:id,nombre', 'cliente:id,nombre_razon_social', 'mecanico:id,nombre_razon_social'])
                ->orderBy('patente')
                ->get(['id', 'cliente_id', 'mecanico_id', 'mecanico_nombre', 'patente', 'modelo', 'marca_id', 'color', 'anio', 'kilometraje_actual', 'medida_cubierta_habitual']),
            'marcas' => Marca::where('tipo', TipoMarca::Vehiculo->value)
                ->orderBy('nombre')
                ->get(['id', 'nombre']),
            'tecnicos' => Empleado::where('activo', true)
                ->whereIn('cargo', [CargoEmpleado::Alineador->value, CargoEmpleado::Gomero->value, CargoEmpleado::Mecanico->value])
                ->orderBy('nombre_completo')
                ->get(['id', 'nombre_completo', 'cargo']),
            'productos' => Producto::where('activo', true)
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'codigo_sku', 'medida_cubierta', 'stock_actual', 'precio_venta_sugerido', 'tasa_iva']),
            'servicios' => CatalogoServicio::where('activo', true)
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'codigo', 'precio_base', 'tasa_iva']),
        ]);
    }

    public function updateMetadata(
        UpdateWorkOrderMetadataRequest $request,
        Orden $orden,
        UpdateWorkOrderMetadataAction $action
    ): RedirectResponse {
        $this->authorizeTenant($orden);

        /** @var User $user */
        $user = $request->user();

        /** @var array{
         *     cliente_id?: ?int,
         *     vehiculo_id?: ?int,
         *     tecnico_principal_id?: ?int,
         *     kilometraje_ingreso?: ?int,
         *     diagnostico_ingreso?: ?string,
         *     trabajo_realizado?: ?string,
         *     observaciones?: ?string,
         *     proximo_servicio_km?: ?int,
         *     proximo_servicio_fecha?: ?string,
         *     valores_alineacion?: ?array<string, mixed>,
         *     item_tecnicos?: list<array{id: int, tecnico_ejecutor_id?: ?int}>,
         *     marcar_ficha_completa?: ?bool
         * } $validated */
        $validated = $request->validated();

        try {
            $action->execute((int) $user->tenant_id, $orden, $validated);
        } catch (DomainException $e) {
            return redirect()->back()
                ->withErrors(['cliente_id' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Ficha de la orden de trabajo actualizada correctamente.');
    }

    public function addItem(StoreOrdenItemRequest $request, Orden $orden, AddOrdenItemAction $action): RedirectResponse
    {
        $this->authorizeTenant($orden);

        if ($orden->estado_operativo !== EstadoOperativoOrden::EnProceso) {
            return redirect()->back()->with('error', 'No se pueden modificar ítems de una orden finalizada o completada.');
        }

        /** @var User $user */
        $user = $request->user();

        /** @var array{
         *     tipo_item: string,
         *     producto_id?: ?int,
         *     catalogo_servicio_id?: ?int,
         *     tecnico_ejecutor_id?: ?int,
         *     cantidad: float|int,
         *     precio_unitario_con_iva?: ?float,
         *     descuento_monto?: ?float
         * } $validated */
        $validated = $request->validated();

        $action->execute((int) $user->tenant_id, $orden, $validated);

        return redirect()->back()->with('success', 'Ítem agregado correctamente a la orden.');
    }

    public function updateItem(UpdateOrdenItemRequest $request, Orden $orden, OrdenItem $item, UpdateOrdenItemAction $action): RedirectResponse
    {
        $this->authorizeTenant($orden);

        if ($orden->estado_operativo !== EstadoOperativoOrden::EnProceso) {
            return redirect()->back()->with('error', 'No se pueden modificar ítems de una orden finalizada o completada.');
        }

        /** @var User $user */
        $user = $request->user();

        /** @var array{
         *     cantidad?: float|int,
         *     precio_unitario_con_iva?: float|int,
         *     descuento_monto?: float|int,
         *     tecnico_ejecutor_id?: ?int
         * } $validated */
        $validated = $request->validated();

        $action->execute((int) $user->tenant_id, $orden, $item, $validated);

        return redirect()->back()->with('success', 'Ítem actualizado correctamente.');
    }

    public function removeItem(Request $request, Orden $orden, OrdenItem $item, RemoveOrdenItemAction $action): RedirectResponse
    {
        $this->authorizeTenant($orden);

        if ($orden->estado_operativo !== EstadoOperativoOrden::EnProceso) {
            return redirect()->back()->with('error', 'No se pueden remover ítems de una orden finalizada o completada.');
        }

        /** @var User $user */
        $user = $request->user();

        $action->execute((int) $user->tenant_id, $orden, $item);

        return redirect()->back()->with('success', 'Ítem eliminado de la orden.');
    }

    public function uploadPhoto(UploadWorkOrderPhotoRequest $request, Orden $orden, UploadWorkOrderPhotoAction $action): RedirectResponse
    {
        $this->authorizeTenant($orden);

        $ordenTrabajo = $orden->ordenTrabajo;
        if (! $ordenTrabajo) {
            return redirect()->back()->with('error', 'La orden no tiene una ficha de trabajo técnico asociada.');
        }

        /** @var User $user */
        $user = $request->user();

        $file = $request->file('foto');
        $categoria = $request->validated('categoria_archivo');

        $action->execute((int) $user->tenant_id, $user->id, $ordenTrabajo, $file, $categoria);

        return redirect()->back()->with('success', 'Fotografía de evidencia subida exitosamente.');
    }

    public function deletePhoto(Request $request, Orden $orden, ArchivoAdjunto $archivo, DeleteWorkOrderPhotoAction $action): RedirectResponse
    {
        $this->authorizeTenant($orden);

        $ordenTrabajo = $orden->ordenTrabajo;
        if (! $ordenTrabajo) {
            return redirect()->back()->with('error', 'La orden no tiene una ficha de trabajo técnico asociada.');
        }

        /** @var User $user */
        $user = $request->user();

        $action->execute((int) $user->tenant_id, $ordenTrabajo, $archivo);

        return redirect()->back()->with('success', 'Fotografía eliminada correctamente.');
    }

    public function complete(CompleteWorkOrderRequest $request, Orden $orden, CompleteWorkOrderAction $action): RedirectResponse
    {
        $this->authorizeTenant($orden);

        /** @var User $user */
        $user = $request->user();

        /** @var array{
         *     trabajo_realizado?: ?string,
         *     proximo_servicio_km?: ?int,
         *     proximo_servicio_fecha?: ?string,
         *     valores_alineacion?: ?array<string, mixed>
         * } $validated */
        $validated = $request->validated();

        $action->execute((int) $user->tenant_id, $user->id, $orden, $validated);

        return redirect()->route('taller.show', $orden->id)
            ->with('success', "Orden de trabajo #{$orden->numero_orden} finalizada exitosamente. Stock descontado en Kardex y pase emitido a Caja.");
    }

    public function cancel(CancelWorkOrderRequest $request, Orden $orden, CancelOrderAction $action): RedirectResponse
    {
        $this->authorizeTenant($orden);

        /** @var User $user */
        $user = $request->user();

        $action->execute((int) $user->tenant_id, $user->id, $orden, $request->validated('motivo'));

        return redirect()->route('taller.show', $orden->id)
            ->with('success', "Orden de trabajo #{$orden->numero_orden} anulada exitosamente.");
    }

    public function print(Orden $orden): Response
    {
        $this->authorizeTenant($orden);

        $orden->load([
            'tenant',
            'cliente',
            'vehiculo.marca',
            'vehiculo.mecanico',
            'vendedor',
            'creator',
            'ordenTrabajo.tecnicoPrincipal',
            'items.producto.marca',
            'items.servicio',
            'items.tecnicoEjecutor',
        ]);

        return Inertia::render('Taller/Print', [
            'orden' => $orden,
            'tenant' => $orden->tenant,
        ]);
    }

    protected function authorizeTenant(Orden $orden): void
    {
        /** @var User|null $user */
        $user = request()->user();
        if ($user === null || (int) $orden->tenant_id !== (int) $user->tenant_id) {
            throw new DomainException('No tiene permisos para acceder a esta orden.');
        }
    }
}
