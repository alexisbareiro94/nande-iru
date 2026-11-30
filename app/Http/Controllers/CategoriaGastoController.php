<?php

namespace App\Http\Controllers;

use App\Actions\Gastos\CreateCategoriaGastoAction;
use App\Actions\Gastos\DeleteCategoriaGastoAction;
use App\Actions\Gastos\UpdateCategoriaGastoAction;
use App\Http\Requests\Gastos\StoreCategoriaGastoRequest;
use App\Http\Requests\Gastos\UpdateCategoriaGastoRequest;
use App\Models\CategoriaGasto;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CategoriaGastoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tenantId = (int) $request->user()?->tenant_id;

        $categorias = CategoriaGasto::where('tenant_id', $tenantId)
            ->withCount('gastos')
            ->orderBy('nombre')
            ->get();

        return response()->json($categorias);
    }

    public function store(StoreCategoriaGastoRequest $request, CreateCategoriaGastoAction $action): RedirectResponse
    {
        $tenantId = (int) $request->user()?->tenant_id;

        /** @var array{nombre: string, es_fijo?: bool} $validated */
        $validated = $request->validated();

        $action->execute($tenantId, $validated);

        return redirect()->back()->with('success', 'Categoría de gasto creada correctamente.');
    }

    public function update(
        UpdateCategoriaGastoRequest $request,
        CategoriaGasto $categoriaGasto,
        UpdateCategoriaGastoAction $action
    ): RedirectResponse {
        $tenantId = (int) $request->user()?->tenant_id;

        /** @var array{nombre?: string, es_fijo?: bool} $validated */
        $validated = $request->validated();

        $action->execute($tenantId, $categoriaGasto, $validated);

        return redirect()->back()->with('success', 'Categoría de gasto actualizada correctamente.');
    }

    public function destroy(CategoriaGasto $categoriaGasto, DeleteCategoriaGastoAction $action): RedirectResponse
    {
        $tenantId = (int) auth()->user()?->tenant_id;

        try {
            $action->execute($tenantId, $categoriaGasto);

            return redirect()->back()->with('success', 'Categoría de gasto eliminada.');
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
