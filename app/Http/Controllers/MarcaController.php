<?php

namespace App\Http\Controllers;

use App\Actions\Catalogos\CreateMarcaAction;
use App\Actions\Catalogos\DeleteMarcaAction;
use App\Actions\Catalogos\UpdateMarcaAction;
use App\Enums\TipoMarca;
use App\Http\Requests\Catalogos\StoreMarcaRequest;
use App\Http\Requests\Catalogos\UpdateMarcaRequest;
use App\Models\Marca;
use App\Models\User;
use App\Support\SearchNormalizer;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MarcaController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $tipo = $request->filled('tipo') ? $request->string('tipo')->toString() : null;

        $query = Marca::query()
            ->withCount(['productos', 'vehiculos'])
            ->when($search !== '', function ($q) use ($search): void {
                SearchNormalizer::whereLike($q, 'nombre', $search);
            })
            ->when($tipo !== null, fn ($q) => $q->where('tipo', $tipo))
            ->orderBy('nombre');

        $tipos = array_map(fn (TipoMarca $t) => [
            'value' => $t->value,
            'label' => $t->label(),
        ], TipoMarca::cases());

        return Inertia::render('Catalogos/Marcas/Index', [
            'marcas' => $query->paginate(15)->withQueryString(),
            'tipos' => $tipos,
            'filters' => [
                'search' => $search,
                'tipo' => $tipo,
            ],
        ]);
    }

    public function store(StoreMarcaRequest $request, CreateMarcaAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var int $tenantId */
        $tenantId = $user->tenant_id;

        /** @var array{nombre: string, tipo?: string|null} $validated */
        $validated = $request->validated();

        $action->execute($tenantId, $validated);

        return redirect()->back()->with('success', 'Marca registrada exitosamente.');
    }

    public function update(UpdateMarcaRequest $request, Marca $marca, UpdateMarcaAction $action): RedirectResponse
    {
        /** @var array{nombre: string, tipo?: string|null} $validated */
        $validated = $request->validated();

        $action->execute($marca, $validated);

        return redirect()->back()->with('success', 'Marca actualizada exitosamente.');
    }

    public function destroy(Marca $marca, DeleteMarcaAction $action): RedirectResponse
    {
        try {
            $action->execute($marca);

            return redirect()->back()->with('success', 'Marca eliminada exitosamente.');
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
