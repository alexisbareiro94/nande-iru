<?php

namespace App\Http\Controllers;

use App\Actions\Clientes\CreateVehiculoAction;
use App\Actions\Clientes\DeleteVehiculoAction;
use App\Actions\Clientes\GetVehiculoHistorialClinicoAction;
use App\Actions\Clientes\UpdateVehiculoAction;
use App\Enums\TipoCliente;
use App\Enums\TipoMarca;
use App\Http\Requests\Clientes\StoreVehiculoRequest;
use App\Http\Requests\Clientes\UpdateVehiculoRequest;
use App\Models\Cliente;
use App\Models\Marca;
use App\Models\User;
use App\Models\Vehiculo;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VehiculoController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $marcaId = $request->filled('marca_id') ? (int) $request->input('marca_id') : null;
        $clienteId = $request->filled('cliente_id') ? (int) $request->input('cliente_id') : null;

        $query = Vehiculo::query()
            ->with(['cliente', 'mecanico', 'marca'])
            ->withCount('ordenesTrabajo')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('patente', 'ilike', "%{$search}%")
                        ->orWhere('modelo', 'ilike', "%{$search}%")
                        ->orWhere('mecanico_nombre', 'ilike', "%{$search}%")
                        ->orWhere('medida_cubierta_habitual', 'ilike', "%{$search}%")
                        ->orWhereHas('cliente', function ($clienteQuery) use ($search): void {
                            $clienteQuery->where('nombre_razon_social', 'ilike', "%{$search}%")
                                ->orWhere('ruc_ci', 'ilike', "%{$search}%");
                        })
                        ->orWhereHas('mecanico', function ($mecanicoQuery) use ($search): void {
                            $mecanicoQuery->where('nombre_razon_social', 'ilike', "%{$search}%")
                                ->orWhere('ruc_ci', 'ilike', "%{$search}%");
                        });
                });
            })
            ->when($marcaId !== null, fn ($q) => $q->where('marca_id', $marcaId))
            ->when($clienteId !== null, fn ($q) => $q->where('cliente_id', $clienteId))
            ->orderBy('patente');

        return Inertia::render('Vehiculos/Index', [
            'vehiculos' => $query->paginate(15)->withQueryString(),
            'marcas' => Marca::where('tipo', TipoMarca::Vehiculo->value)->orderBy('nombre')->get(['id', 'nombre']),
            'clientes' => Cliente::orderBy('nombre_razon_social')->get(['id', 'nombre_razon_social', 'ruc_ci', 'tipo_cliente', 'telefono']),
            'mecanicos' => Cliente::where('tipo_cliente', TipoCliente::TallerMecanico->value)->orderBy('nombre_razon_social')->get(['id', 'nombre_razon_social', 'ruc_ci', 'telefono']),
            'filters' => [
                'search' => $search,
                'marca_id' => $marcaId,
                'cliente_id' => $clienteId,
            ],
            'stats' => [
                'total_vehiculos' => Vehiculo::count(),
                'marcas_activas' => Marca::where('tipo', TipoMarca::Vehiculo->value)->whereHas('vehiculos')->count(),
            ],
        ]);
    }

    public function show(Request $request, Vehiculo $vehiculo, GetVehiculoHistorialClinicoAction $action): Response
    {
        /** @var User $user */
        $user = $request->user();
        if ((int) $user->tenant_id !== (int) $vehiculo->tenant_id) {
            abort(403, 'No autorizado para acceder a este vehículo.');
        }

        $historialData = $action->execute($vehiculo);

        return Inertia::render('Vehiculos/Show', [
            ...$historialData,
            'marcas' => Marca::where('tipo', TipoMarca::Vehiculo->value)->orderBy('nombre')->get(['id', 'nombre']),
            'clientes' => Cliente::orderBy('nombre_razon_social')->get(['id', 'nombre_razon_social', 'ruc_ci', 'tipo_cliente', 'telefono']),
            'mecanicos' => Cliente::where('tipo_cliente', TipoCliente::TallerMecanico->value)->orderBy('nombre_razon_social')->get(['id', 'nombre_razon_social', 'ruc_ci', 'telefono']),
        ]);
    }

    public function store(StoreVehiculoRequest $request, CreateVehiculoAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var int $tenantId */
        $tenantId = $user->tenant_id;

        /** @var array{
         *     cliente_id?: ?int,
         *     mecanico_id?: ?int,
         *     mecanico_nombre?: ?string,
         *     mecanico_telefono?: ?string,
         *     marca_id?: ?int,
         *     patente: string,
         *     modelo: string,
         *     anio?: ?int,
         *     color?: ?string,
         *     medida_cubierta_habitual?: ?string,
         *     kilometraje_actual?: ?int,
         *     observaciones?: ?string
         * } $validated */
        $validated = $request->validated();

        $action->execute($tenantId, $validated);

        return redirect()->back()->with('success', 'Vehículo registrado exitosamente en el sistema.');
    }

    public function update(UpdateVehiculoRequest $request, Vehiculo $vehiculo, UpdateVehiculoAction $action): RedirectResponse
    {
        /** @var array{
         *     cliente_id?: ?int,
         *     mecanico_id?: ?int,
         *     mecanico_nombre?: ?string,
         *     mecanico_telefono?: ?string,
         *     marca_id?: ?int,
         *     patente: string,
         *     modelo: string,
         *     anio?: ?int,
         *     color?: ?string,
         *     medida_cubierta_habitual?: ?string,
         *     kilometraje_actual?: ?int,
         *     observaciones?: ?string
         * } $validated */
        $validated = $request->validated();

        $action->execute($vehiculo, $validated);

        return redirect()->back()->with('success', 'Datos del vehículo actualizados exitosamente.');
    }

    public function destroy(Vehiculo $vehiculo, DeleteVehiculoAction $action): RedirectResponse
    {
        try {
            $action->execute($vehiculo);

            return redirect()->back()->with('success', 'Vehículo eliminado exitosamente.');
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
