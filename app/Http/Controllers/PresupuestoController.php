<?php

namespace App\Http\Controllers;

use App\Actions\Presupuestos\ConvertPresupuestoToWorkOrderAction;
use App\Actions\Presupuestos\CreatePresupuestoAction;
use App\Actions\Presupuestos\UpdatePresupuestoAction;
use App\Enums\CargoEmpleado;
use App\Enums\EstadoPresupuesto;
use App\Http\Requests\Presupuestos\ConvertPresupuestoRequest;
use App\Http\Requests\Presupuestos\StorePresupuestoRequest;
use App\Http\Requests\Presupuestos\UpdatePresupuestoRequest;
use App\Models\CatalogoServicio;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Presupuesto;
use App\Models\Producto;
use App\Models\User;
use App\Models\Vehiculo;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PresupuestoController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $estado = $request->string('estado')->trim()->toString();

        $query = Presupuesto::query()
            ->with([
                'cliente:id,nombre_razon_social,ruc_ci,telefono',
                'vehiculo:id,patente,modelo',
                'vendedor:id,nombre_completo',
                'items',
            ])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('numero_presupuesto', 'ilike', "%{$search}%")
                        ->orWhere('nombre_cliente', 'ilike', "%{$search}%")
                        ->orWhere('vehiculo_info', 'ilike', "%{$search}%")
                        ->orWhereHas('cliente', function ($c) use ($search): void {
                            $c->where('nombre_razon_social', 'ilike', "%{$search}%")
                                ->orWhere('ruc_ci', 'ilike', "%{$search}%");
                        })
                        ->orWhereHas('vehiculo', function ($v) use ($search): void {
                            $v->where('patente', 'ilike', "%{$search}%")
                                ->orWhere('modelo', 'ilike', "%{$search}%");
                        });
                });
            })
            ->when($estado !== '', function ($q) use ($estado): void {
                $q->where('estado', $estado);
            })
            ->orderByDesc('id');

        return Inertia::render('Presupuestos/Index', [
            'presupuestos' => $query->paginate(15)->withQueryString(),
            'filters' => [
                'search' => $search,
                'estado' => $estado,
            ],
            'stats' => [
                'total_emitidos' => Presupuesto::where('estado', EstadoPresupuesto::Emitido->value)->count(),
                'total_aprobados' => Presupuesto::where('estado', EstadoPresupuesto::Aprobado->value)->count(),
                'total_convertidos' => Presupuesto::where('estado', EstadoPresupuesto::Convertido->value)->count(),
                'monto_mes_actual' => (float) Presupuesto::whereMonth('fecha_emision', now()->month)
                    ->whereYear('fecha_emision', now()->year)
                    ->sum('total_general'),
            ],
            'estados' => [
                ['value' => 'emitido', 'label' => 'Emitido / Pendiente'],
                ['value' => 'aprobado', 'label' => 'Aprobado por Cliente'],
                ['value' => 'convertido', 'label' => 'Convertido a Taller'],
                ['value' => 'rechazado', 'label' => 'Rechazado'],
                ['value' => 'borrador', 'label' => 'Borrador'],
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Presupuestos/Create', [
            'preselectedClienteId' => $request->filled('cliente_id') ? (int) $request->input('cliente_id') : null,
            'preselectedVehiculoId' => $request->filled('vehiculo_id') ? (int) $request->input('vehiculo_id') : null,
            'clientes' => Cliente::orderBy('nombre_razon_social')
                ->get(['id', 'nombre_razon_social', 'ruc_ci', 'telefono', 'permite_cuenta_corriente']),
            'vehiculos' => Vehiculo::with(['marca:id,nombre', 'cliente:id,nombre_razon_social'])
                ->orderBy('patente')
                ->get(['id', 'cliente_id', 'patente', 'modelo', 'marca_id', 'medida_cubierta_habitual']),
            'vendedores' => Empleado::where('activo', true)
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

    public function store(StorePresupuestoRequest $request, CreatePresupuestoAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     cliente_id?: ?int,
         *     nombre_cliente?: ?string,
         *     telefono_cliente?: ?string,
         *     email_cliente?: ?string,
         *     vehiculo_id?: ?int,
         *     vehiculo_info?: ?string,
         *     vendedor_id?: ?int,
         *     fecha_emision?: ?string,
         *     dias_validez?: ?int,
         *     observaciones?: ?string,
         *     items: list<array{
         *         tipo_item: string,
         *         producto_id?: ?int,
         *         catalogo_servicio_id?: ?int,
         *         descripcion?: ?string,
         *         cantidad: float|int,
         *         precio_unitario_con_iva: float|int,
         *         descuento_monto?: float|int,
         *         tasa_iva?: int
         *     }>
         * } $validated */
        $validated = $request->validated();

        $presupuesto = $action->execute($tenantId, $user->id, $validated);

        return redirect()->route('presupuestos.show', $presupuesto->id)
            ->with('success', "Presupuesto #{$presupuesto->numero_presupuesto} generado exitosamente.");
    }

    public function show(Presupuesto $presupuesto): Response
    {
        $this->authorizeTenant($presupuesto);

        $presupuesto->load([
            'tenant',
            'cliente',
            'vehiculo.marca',
            'vendedor',
            'creator',
            'convertedBy',
            'orden',
            'items.producto.marca',
            'items.servicio',
        ]);

        return Inertia::render('Presupuestos/Show', [
            'presupuesto' => $presupuesto,
            'vehiculos' => Vehiculo::with(['marca:id,nombre', 'cliente:id,nombre_razon_social'])
                ->orderBy('patente')
                ->get(['id', 'cliente_id', 'patente', 'modelo', 'kilometraje_actual', 'medida_cubierta_habitual']),
            'tecnicos' => Empleado::where('activo', true)
                ->whereIn('cargo', [CargoEmpleado::Alineador->value, CargoEmpleado::Gomero->value, CargoEmpleado::Mecanico->value])
                ->orderBy('nombre_completo')
                ->get(['id', 'nombre_completo', 'cargo']),
        ]);
    }

    public function edit(Presupuesto $presupuesto): Response|RedirectResponse
    {
        $this->authorizeTenant($presupuesto);

        if ($presupuesto->estado === EstadoPresupuesto::Convertido) {
            return redirect()->route('presupuestos.show', $presupuesto->id)
                ->with('error', 'No se puede editar un presupuesto que ya ha sido transferido al taller.');
        }

        $presupuesto->load(['items.producto', 'items.servicio', 'cliente', 'vehiculo']);

        return Inertia::render('Presupuestos/Edit', [
            'presupuesto' => $presupuesto,
            'clientes' => Cliente::orderBy('nombre_razon_social')
                ->get(['id', 'nombre_razon_social', 'ruc_ci', 'telefono']),
            'vehiculos' => Vehiculo::with(['marca:id,nombre', 'cliente:id,nombre_razon_social'])
                ->orderBy('patente')
                ->get(['id', 'cliente_id', 'patente', 'modelo', 'marca_id']),
            'vendedores' => Empleado::where('activo', true)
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

    public function update(UpdatePresupuestoRequest $request, Presupuesto $presupuesto, UpdatePresupuestoAction $action): RedirectResponse
    {
        $this->authorizeTenant($presupuesto);

        /** @var User $user */
        $user = $request->user();

        /** @var array{
         *     cliente_id?: ?int,
         *     nombre_cliente?: ?string,
         *     telefono_cliente?: ?string,
         *     email_cliente?: ?string,
         *     vehiculo_id?: ?int,
         *     vehiculo_info?: ?string,
         *     vendedor_id?: ?int,
         *     dias_validez?: ?int,
         *     estado?: ?string,
         *     observaciones?: ?string,
         *     items?: list<array{
         *         tipo_item: string,
         *         producto_id?: ?int,
         *         catalogo_servicio_id?: ?int,
         *         descripcion?: ?string,
         *         cantidad: float|int,
         *         precio_unitario_con_iva: float|int,
         *         descuento_monto?: float|int,
         *         tasa_iva?: int
         *     }>
         * } $validated */
        $validated = $request->validated();

        $action->execute((int) $user->tenant_id, $presupuesto, $validated);

        return redirect()->route('presupuestos.show', $presupuesto->id)
            ->with('success', "Presupuesto #{$presupuesto->numero_presupuesto} actualizado correctamente.");
    }

    public function destroy(Presupuesto $presupuesto): RedirectResponse
    {
        $this->authorizeTenant($presupuesto);

        if ($presupuesto->estado === EstadoPresupuesto::Convertido) {
            return redirect()->back()->with('error', 'No se puede eliminar un presupuesto ya convertido.');
        }

        $numero = $presupuesto->numero_presupuesto;
        $presupuesto->delete();

        return redirect()->route('presupuestos.index')
            ->with('success', "Presupuesto #{$numero} eliminado exitosamente.");
    }

    public function print(Presupuesto $presupuesto): Response
    {
        $this->authorizeTenant($presupuesto);

        $presupuesto->load([
            'tenant',
            'cliente',
            'vehiculo.marca',
            'vendedor',
            'creator',
            'items.producto.marca',
            'items.servicio',
        ]);

        return Inertia::render('Presupuestos/Print', [
            'presupuesto' => $presupuesto,
            'tenant' => $presupuesto->tenant,
        ]);
    }

    public function convertToWorkOrder(
        ConvertPresupuestoRequest $request,
        Presupuesto $presupuesto,
        ConvertPresupuestoToWorkOrderAction $action
    ): RedirectResponse {
        $this->authorizeTenant($presupuesto);

        /** @var User $user */
        $user = $request->user();

        /** @var array{
         *     vehiculo_id?: ?int,
         *     cliente_id?: ?int,
         *     tecnico_principal_id?: ?int,
         *     kilometraje_ingreso?: ?int,
         *     diagnostico_ingreso?: ?string,
         *     observaciones?: ?string,
         *     checklist_recepcion?: ?array<string, mixed>
         * } $validated */
        $validated = $request->validated();

        $orden = $action->execute((int) $user->tenant_id, $user->id, $presupuesto, $validated);

        return redirect()->route('taller.show', $orden->id)
            ->with('success', "Presupuesto #{$presupuesto->numero_presupuesto} transferido con éxito a la Orden de Trabajo #{$orden->numero_orden}.");
    }

    public function updateStatus(Request $request, Presupuesto $presupuesto): RedirectResponse
    {
        $this->authorizeTenant($presupuesto);

        $validated = $request->validate([
            'estado' => ['required', 'string', 'in:borrador,emitido,aprobado,rechazado'],
        ]);

        if ($presupuesto->estado === EstadoPresupuesto::Convertido) {
            return redirect()->back()->with('error', 'No se puede cambiar el estado de un presupuesto ya convertido.');
        }

        $presupuesto->estado = EstadoPresupuesto::from($validated['estado']);
        $presupuesto->save();

        return redirect()->back()->with('success', "Estado del presupuesto actualizado a {$presupuesto->estado->label()}.");
    }

    protected function authorizeTenant(Presupuesto $presupuesto): void
    {
        /** @var User|null $user */
        $user = request()->user();
        if ($user === null || (int) $presupuesto->tenant_id !== (int) $user->tenant_id) {
            throw new DomainException('No tiene permisos para acceder a este presupuesto.');
        }
    }
}
