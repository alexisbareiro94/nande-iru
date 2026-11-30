<?php

namespace App\Http\Controllers;

use App\Actions\Empleados\CreateEmpleadoAction;
use App\Actions\Empleados\DeleteEmpleadoAction;
use App\Actions\Empleados\UpdateEmpleadoAction;
use App\Enums\CargoEmpleado;
use App\Enums\ModalidadPagoEmpleado;
use App\Enums\RolUsuario;
use App\Http\Requests\Empleados\StoreEmpleadoRequest;
use App\Http\Requests\Empleados\UpdateEmpleadoRequest;
use App\Models\Empleado;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmpleadoController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $cargo = $request->filled('cargo') ? $request->string('cargo')->toString() : null;
        $modalidadPago = $request->filled('modalidad_pago') ? $request->string('modalidad_pago')->toString() : null;
        $activo = $request->has('activo') ? $request->boolean('activo') : null;

        $query = Empleado::query()
            ->with('user')
            ->withCount(['ordenesTrabajo', 'serviciosEjecutados'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('nombre_completo', 'ilike', "%{$search}%")
                        ->orWhere('documento_ci', 'ilike', "%{$search}%")
                        ->orWhere('telefono', 'ilike', "%{$search}%");
                });
            })
            ->when($cargo !== null, fn ($q) => $q->where('cargo', $cargo))
            ->when($modalidadPago !== null, fn ($q) => $q->where('modalidad_pago', $modalidadPago))
            ->when($activo !== null, fn ($q) => $q->where('activo', $activo))
            ->orderBy('nombre_completo');

        $cargos = array_map(fn (CargoEmpleado $c) => [
            'value' => $c->value,
            'label' => $c->label(),
        ], CargoEmpleado::cases());

        $modalidades = array_map(fn (ModalidadPagoEmpleado $m) => [
            'value' => $m->value,
            'label' => $m->label(),
        ], ModalidadPagoEmpleado::cases());

        $roles = array_map(fn (RolUsuario $r) => [
            'value' => $r->value,
            'label' => $r->label(),
            'description' => $r->description(),
        ], RolUsuario::cases());

        return Inertia::render('Empleados/Index', [
            'empleados' => $query->paginate(15)->withQueryString(),
            'cargos' => $cargos,
            'modalidades_pago' => $modalidades,
            'roles' => $roles,
            'users' => User::orderBy('name')->get(['id', 'name', 'username', 'email']),
            'filters' => [
                'search' => $search,
                'cargo' => $cargo,
                'modalidad_pago' => $modalidadPago,
                'activo' => $activo,
            ],
            'stats' => [
                'total_empleados' => Empleado::count(),
                'tecnicos_taller' => Empleado::whereIn('cargo', [CargoEmpleado::Alineador->value, CargoEmpleado::Gomero->value])->count(),
                'salario_base_total' => (float) Empleado::sum('salario_base'),
            ],
        ]);
    }

    public function store(StoreEmpleadoRequest $request, CreateEmpleadoAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var int $tenantId */
        $tenantId = $user->tenant_id;

        /** @var array{
         *     user_id?: ?int,
         *     nombre_completo: string,
         *     documento_ci: string,
         *     telefono?: ?string,
         *     cargo: string|CargoEmpleado,
         *     modalidad_pago: string|ModalidadPagoEmpleado,
         *     salario_base: float|int|string,
         *     porcentaje_comision: float|int|string,
         *     fecha_ingreso?: ?string,
         *     activo?: bool
         * } $validated */
        $validated = $request->validated();

        $action->execute($tenantId, $validated);

        return redirect()->back()->with('success', 'Empleado registrado exitosamente en la nómina.');
    }

    public function update(UpdateEmpleadoRequest $request, Empleado $empleado, UpdateEmpleadoAction $action): RedirectResponse
    {
        /** @var array{
         *     user_id?: ?int,
         *     nombre_completo: string,
         *     documento_ci: string,
         *     telefono?: ?string,
         *     cargo: string|CargoEmpleado,
         *     modalidad_pago: string|ModalidadPagoEmpleado,
         *     salario_base: float|int|string,
         *     porcentaje_comision: float|int|string,
         *     fecha_ingreso?: ?string,
         *     activo?: bool
         * } $validated */
        $validated = $request->validated();

        $action->execute($empleado, $validated);

        return redirect()->back()->with('success', 'Ficha del empleado actualizada exitosamente.');
    }

    public function destroy(Empleado $empleado, DeleteEmpleadoAction $action): RedirectResponse
    {
        try {
            $action->execute($empleado);

            return redirect()->back()->with('success', 'Empleado eliminado exitosamente.');
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
