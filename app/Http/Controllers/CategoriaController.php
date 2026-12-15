<?php

namespace App\Http\Controllers;

use App\Actions\Catalogos\CreateCategoriaAction;
use App\Actions\Catalogos\DeleteCategoriaAction;
use App\Actions\Catalogos\UpdateCategoriaAction;
use App\Enums\TipoCategoria;
use App\Http\Requests\Catalogos\StoreCategoriaRequest;
use App\Http\Requests\Catalogos\UpdateCategoriaRequest;
use App\Models\Categoria;
use App\Models\User;
use App\Support\SearchNormalizer;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CategoriaController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $tipo = $request->string('tipo')->trim()->toString();

        $query = Categoria::query()
            ->withCount(['productos', 'servicios'])
            ->when($search !== '', function ($q) use ($search): void {
                SearchNormalizer::whereLike($q, 'nombre', $search);
            })
            ->when($tipo !== '', function ($q) use ($tipo): void {
                $q->where('tipo', $tipo);
            })
            ->orderBy('nombre');

        $tipos = collect(TipoCategoria::cases())->map(fn (TipoCategoria $t) => [
            'value' => $t->value,
            'label' => $t->label(),
        ]);

        return Inertia::render('Catalogos/Categorias/Index', [
            'categorias' => $query->paginate(15)->withQueryString(),
            'filters' => [
                'search' => $search,
                'tipo' => $tipo,
            ],
            'tipos' => $tipos,
        ]);
    }

    public function store(StoreCategoriaRequest $request, CreateCategoriaAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var int $tenantId */
        $tenantId = $user->tenant_id;

        /** @var array{nombre: string, tipo: string} $validated */
        $validated = $request->validated();

        $action->execute($tenantId, $validated);

        return redirect()->back()->with('success', 'Categoría registrada exitosamente.');
    }

    public function update(UpdateCategoriaRequest $request, Categoria $categoria, UpdateCategoriaAction $action): RedirectResponse
    {
        /** @var array{nombre: string, tipo: string} $validated */
        $validated = $request->validated();

        $action->execute($categoria, $validated);

        return redirect()->back()->with('success', 'Categoría actualizada exitosamente.');
    }

    public function destroy(Categoria $categoria, DeleteCategoriaAction $action): RedirectResponse
    {
        try {
            $action->execute($categoria);

            return redirect()->back()->with('success', 'Categoría eliminada exitosamente.');
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
