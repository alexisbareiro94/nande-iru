<?php

namespace App\Http\Controllers;

use App\Actions\Catalogos\CreateProveedorAction;
use App\Actions\Catalogos\DeleteProveedorAction;
use App\Actions\Catalogos\UpdateProveedorAction;
use App\Http\Requests\Catalogos\StoreProveedorRequest;
use App\Http\Requests\Catalogos\UpdateProveedorRequest;
use App\Models\Proveedor;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProveedorController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();

        $query = Proveedor::query()
            ->with('contactos')
            ->withCount(['compras', 'productos'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('razon_social', 'ilike', "%{$search}%")
                        ->orWhere('ruc', 'ilike', "%{$search}%")
                        ->orWhere('telefono', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%");
                });
            })
            ->orderBy('razon_social');

        return Inertia::render('Catalogos/Proveedores/Index', [
            'proveedores' => $query->paginate(15)->withQueryString(),
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    public function store(StoreProveedorRequest $request, CreateProveedorAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var int $tenantId */
        $tenantId = $user->tenant_id;

        /** @var array{
         *     razon_social: string,
         *     ruc: string,
         *     telefono?: ?string,
         *     email?: ?string,
         *     direccion?: ?string,
         *     datos_bancarios?: ?array<string, mixed>,
         *     contactos?: list<array{
         *         nombre: string,
         *         telefono?: ?string,
         *         email?: ?string,
         *         cargo?: ?string
         *     }>
         * } $validated */
        $validated = $request->validated();

        $action->execute($tenantId, $validated);

        return redirect()->back()->with('success', 'Proveedor registrado exitosamente.');
    }

    public function update(UpdateProveedorRequest $request, Proveedor $proveedor, UpdateProveedorAction $action): RedirectResponse
    {
        /** @var array{
         *     razon_social: string,
         *     ruc: string,
         *     telefono?: ?string,
         *     email?: ?string,
         *     direccion?: ?string,
         *     datos_bancarios?: ?array<string, mixed>,
         *     contactos?: list<array{
         *         id?: ?int,
         *         nombre: string,
         *         telefono?: ?string,
         *         email?: ?string,
         *         cargo?: ?string
         *     }>
         * } $validated */
        $validated = $request->validated();

        $action->execute($proveedor, $validated);

        return redirect()->back()->with('success', 'Proveedor actualizado exitosamente.');
    }

    public function show(Proveedor $proveedor): RedirectResponse
    {
        return redirect()->route('cuentas-pagar.show', $proveedor);
    }

    public function destroy(Proveedor $proveedor, DeleteProveedorAction $action): RedirectResponse
    {
        try {
            $action->execute($proveedor);

            return redirect()->back()->with('success', 'Proveedor eliminado exitosamente.');
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
