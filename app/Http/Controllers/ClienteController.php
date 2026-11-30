<?php

namespace App\Http\Controllers;

use App\Actions\Clientes\CreateClienteAction;
use App\Actions\Clientes\DeleteClienteAction;
use App\Actions\Clientes\GetClienteResumenConsumoAction;
use App\Actions\Clientes\UpdateClienteAction;
use App\Enums\EstadoOperativoOrden;
use App\Enums\TipoCliente;
use App\Enums\TipoMarca;
use App\Http\Requests\Clientes\StoreClienteRequest;
use App\Http\Requests\Clientes\UpdateClienteRequest;
use App\Models\Cliente;
use App\Models\Marca;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClienteController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $soloCuentaCorriente = $request->has('cuenta_corriente') ? $request->boolean('cuenta_corriente') : null;
        $conSaldo = $request->boolean('con_saldo');

        $query = Cliente::query()
            ->withCount([
                'vehiculos',
                'vehiculosAtendidos',
                'ordenes as visitas_count' => fn ($q) => $q->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada->value),
            ])
            ->withSum(
                ['ordenes as total_gastado' => fn ($q) => $q->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada->value)],
                'total_general'
            )
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('nombre_razon_social', 'ilike', "%{$search}%")
                        ->orWhere('ruc_ci', 'ilike', "%{$search}%")
                        ->orWhere('telefono', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%");
                });
            })
            ->when($soloCuentaCorriente !== null, fn ($q) => $q->where('permite_cuenta_corriente', $soloCuentaCorriente))
            ->when($conSaldo, fn ($q) => $q->where('saldo_pendiente_cache', '>', 0))
            ->orderBy('nombre_razon_social');

        return Inertia::render('Clientes/Index', [
            'clientes' => $query->paginate(15)->withQueryString(),
            'filters' => [
                'search' => $search,
                'cuenta_corriente' => $soloCuentaCorriente,
                'con_saldo' => $conSaldo,
            ],
            'abrirModalCrear' => $request->has('crear') || $request->has('create') || $request->has('nuevo'),
            'prefillData' => [
                'nombre' => $request->query('nombre'),
                'ruc' => $request->query('ruc'),
                'busqueda' => $request->query('busqueda'),
            ],
            'stats' => [
                'total_clientes' => Cliente::count(),
                'con_cuenta_corriente' => Cliente::where('permite_cuenta_corriente', true)->count(),
                'con_saldo_pendiente' => Cliente::where('saldo_pendiente_cache', '>', 0)->count(),
                'total_saldo_acumulado' => (float) Cliente::sum('saldo_pendiente_cache'),
            ],
        ]);
    }

    public function show(Request $request, Cliente $cliente, GetClienteResumenConsumoAction $resumenConsumoAction): Response
    {
        /** @var array{fecha_desde?: ?string, fecha_hasta?: ?string} $validatedFilters */
        $validatedFilters = $request->validate([
            'fecha_desde' => ['nullable', 'date'],
            'fecha_hasta' => ['nullable', 'date', 'after_or_equal:fecha_desde'],
        ]);

        $cliente->loadCount(['vehiculos', 'ordenes', 'facturas', 'cobros', 'vehiculosAtendidos']);
        $cliente->load([
            'vehiculos' => fn ($q) => $q->with(['marca', 'mecanico'])->orderBy('patente'),
            'vehiculosAtendidos' => fn ($q) => $q->with(['marca', 'cliente'])->orderBy('patente'),
        ]);

        $consumoData = $resumenConsumoAction->execute(
            $cliente,
            $validatedFilters['fecha_desde'] ?? null,
            $validatedFilters['fecha_hasta'] ?? null,
        );

        return Inertia::render('Clientes/Show', [
            'cliente' => $cliente,
            'marcas' => Marca::where('tipo', TipoMarca::Vehiculo->value)->orderBy('nombre')->get(['id', 'nombre']),
            'mecanicos' => Cliente::where('tipo_cliente', TipoCliente::TallerMecanico->value)->orderBy('nombre_razon_social')->get(['id', 'nombre_razon_social', 'ruc_ci', 'telefono']),
            ...$consumoData,
        ]);
    }

    public function store(StoreClienteRequest $request, CreateClienteAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var int $tenantId */
        $tenantId = $user->tenant_id;

        /** @var array{
         *     nombre_razon_social: string,
         *     ruc_ci?: ?string,
         *     telefono?: ?string,
         *     email?: ?string,
         *     direccion?: ?string,
         *     permite_cuenta_corriente?: bool,
         *     limite_credito?: float|int|string,
         *     notas?: ?string,
         *     activo?: bool
         * } $validated */
        $validated = $request->validated();

        $action->execute($tenantId, $validated);

        return redirect()->back()->with('success', 'Cliente registrado exitosamente en la cartera.');
    }

    public function update(UpdateClienteRequest $request, Cliente $cliente, UpdateClienteAction $action): RedirectResponse
    {
        /** @var array{
         *     nombre_razon_social: string,
         *     ruc_ci?: ?string,
         *     telefono?: ?string,
         *     email?: ?string,
         *     direccion?: ?string,
         *     permite_cuenta_corriente?: bool,
         *     limite_credito?: float|int|string,
         *     notas?: ?string,
         *     activo?: bool
         * } $validated */
        $validated = $request->validated();

        $action->execute($cliente, $validated);

        return redirect()->back()->with('success', 'Datos del cliente actualizados exitosamente.');
    }

    public function destroy(Cliente $cliente, DeleteClienteAction $action): RedirectResponse
    {
        try {
            $action->execute($cliente);

            return redirect()->route('clientes.index')->with('success', 'Cliente eliminado exitosamente.');
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
