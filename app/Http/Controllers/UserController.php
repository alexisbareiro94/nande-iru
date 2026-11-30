<?php

namespace App\Http\Controllers;

use App\Actions\Usuarios\CreateUserAction;
use App\Actions\Usuarios\ToggleUserStatusAction;
use App\Actions\Usuarios\UpdateUserAction;
use App\Enums\RolUsuario;
use App\Http\Requests\Usuarios\StoreUserRequest;
use App\Http\Requests\Usuarios\UpdateUserRequest;
use App\Models\Empleado;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $rol = $request->filled('rol') ? $request->string('rol')->toString() : null;
        $activo = $request->has('activo') && $request->input('activo') !== '' ? $request->boolean('activo') : null;

        $query = User::query()
            ->with(['empleado:id,user_id,nombre_completo,cargo,telefono'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('name', 'ilike', "%{$search}%")
                        ->orWhere('username', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%");
                });
            })
            ->when($rol !== null, fn ($q) => $q->where('rol', $rol))
            ->when($activo !== null, fn ($q) => $q->where('activo', $activo))
            ->orderBy('name');

        $users = $query->paginate(15)->withQueryString();

        $roles = array_map(fn (RolUsuario $r) => [
            'value' => $r->value,
            'label' => $r->label(),
            'description' => $r->description(),
        ], RolUsuario::cases());

        $empleadosDisponibles = Empleado::query()
            ->orderBy('nombre_completo')
            ->get(['id', 'nombre_completo', 'cargo', 'user_id', 'activo']);

        return Inertia::render('Usuarios/Index', [
            'users' => $users,
            'roles' => $roles,
            'empleados_disponibles' => $empleadosDisponibles,
            'filters' => [
                'search' => $search,
                'rol' => $rol,
                'activo' => $activo,
            ],
            'stats' => [
                'total' => User::count(),
                'activos' => User::where('activo', true)->count(),
                'inactivos' => User::where('activo', false)->count(),
                'administradores' => User::where('rol', RolUsuario::Admin->value)->count(),
            ],
        ]);
    }

    public function store(StoreUserRequest $request, CreateUserAction $action): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = $request->user();
        /** @var int $tenantId */
        $tenantId = (int) $currentUser->tenant_id;

        /** @var array{
         *     name: string,
         *     email: string,
         *     password: string,
         *     rol: string|RolUsuario,
         *     activo?: bool,
         *     empleado_id?: ?int
         * } $validated */
        $validated = $request->validated();

        $action->execute($tenantId, $validated);

        return redirect()->route('usuarios.index')->with('success', 'Usuario y credenciales creados exitosamente.');
    }

    public function update(UpdateUserRequest $request, User $usuario, UpdateUserAction $action): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = $request->user();

        /** @var array{
         *     name: string,
         *     email: string,
         *     password?: ?string,
         *     rol: string|RolUsuario,
         *     activo?: bool,
         *     empleado_id?: ?int
         * } $validated */
        $validated = $request->validated();

        try {
            $action->execute($usuario, $validated, $currentUser);
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('usuarios.index')->with('success', 'Usuario actualizado exitosamente.');
    }

    public function toggleStatus(Request $request, User $usuario, ToggleUserStatusAction $action): RedirectResponse
    {
        /** @var User $currentUser */
        $currentUser = $request->user();

        try {
            $action->execute($usuario, $currentUser);
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $mensaje = $usuario->activo
            ? "El usuario {$usuario->name} ha sido reactivado."
            : "El usuario {$usuario->name} ha sido desactivado temporalmente.";

        return redirect()->back()->with('success', $mensaje);
    }
}
