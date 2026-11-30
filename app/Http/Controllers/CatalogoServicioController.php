<?php

namespace App\Http\Controllers;

use App\Actions\Inventario\CreateCatalogoServicioAction;
use App\Actions\Inventario\DeleteCatalogoServicioAction;
use App\Actions\Inventario\ImportServiciosExcelAction;
use App\Actions\Inventario\UpdateCatalogoServicioAction;
use App\Http\Requests\Inventario\ImportCatalogoExcelRequest;
use App\Http\Requests\Inventario\StoreCatalogoServicioRequest;
use App\Http\Requests\Inventario\UpdateCatalogoServicioRequest;
use App\Models\CatalogoServicio;
use App\Models\Categoria;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class CatalogoServicioController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $categoriaId = $request->filled('categoria_id') ? (int) $request->input('categoria_id') : null;
        $soloActivos = $request->boolean('solo_activos', false);

        $query = CatalogoServicio::query()
            ->with('categoria')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('nombre', 'ilike', "%{$search}%")
                        ->orWhere('codigo', 'ilike', "%{$search}%")
                        ->orWhere('descripcion', 'ilike', "%{$search}%");
                });
            })
            ->when($categoriaId !== null, fn ($q) => $q->where('categoria_id', $categoriaId))
            ->when($soloActivos, fn ($q) => $q->where('activo', true))
            ->orderBy('nombre');

        return Inertia::render('Inventario/Servicios/Index', [
            'servicios' => $query->paginate(15)->withQueryString(),
            'categorias' => Categoria::orderBy('nombre')->get(['id', 'nombre']),
            'filters' => [
                'search' => $search,
                'categoria_id' => $categoriaId,
                'solo_activos' => $soloActivos,
            ],
        ]);
    }

    public function store(StoreCatalogoServicioRequest $request, CreateCatalogoServicioAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var int $tenantId */
        $tenantId = $user->tenant_id;

        /** @var array{
         *     nombre: string,
         *     categoria_id?: int|null,
         *     codigo?: string|null,
         *     descripcion?: string|null,
         *     precio_base: float|int,
         *     costo_operativo_estimado?: float|int,
         *     tasa_iva?: int,
         *     duracion_estimada_min?: int|null,
         *     activo?: bool
         * } $validated */
        $validated = $request->validated();

        $action->execute($tenantId, $validated);

        return redirect()->back()->with('success', 'Servicio registrado exitosamente en el catálogo.');
    }

    public function update(UpdateCatalogoServicioRequest $request, CatalogoServicio $servicio, UpdateCatalogoServicioAction $action): RedirectResponse
    {
        /** @var array{
         *     nombre: string,
         *     categoria_id?: int|null,
         *     codigo?: string|null,
         *     descripcion?: string|null,
         *     precio_base: float|int,
         *     costo_operativo_estimado?: float|int,
         *     tasa_iva?: int,
         *     duracion_estimada_min?: int|null,
         *     activo?: bool
         * } $validated */
        $validated = $request->validated();

        $action->execute($servicio, $validated);

        return redirect()->back()->with('success', 'Servicio actualizado exitosamente.');
    }

    public function destroy(CatalogoServicio $servicio, DeleteCatalogoServicioAction $action): RedirectResponse
    {
        try {
            $action->execute($servicio);

            return redirect()->back()->with('success', 'Servicio eliminado exitosamente.');
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function downloadTemplate(Request $request, ImportServiciosExcelAction $action): HttpResponse
    {
        /** @var User $user */
        $user = $request->user();
        $contents = $action->generateTemplate((int) $user->tenant_id);

        return response($contents, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="plantilla_servicios.xlsx"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function importExcel(ImportCatalogoExcelRequest $request, ImportServiciosExcelAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $file = $request->file('archivo');

        if ($file === null || ! $file->isValid()) {
            return redirect()->back()->withErrors([
                'archivo' => 'No se pudo procesar el archivo subido.',
            ]);
        }

        $result = $action->execute(
            (int) $user->tenant_id,
            $file->getRealPath(),
            $request->boolean('actualizar_existentes'),
        );

        if (! $result['ok']) {
            return redirect()->back()
                ->withErrors(['archivo' => 'Se encontraron errores en el archivo Excel. No se importó ningún registro.'])
                ->with('importErrors', $result['errors']);
        }

        $parts = [];
        if ($result['created'] > 0) {
            $parts[] = "{$result['created']} servicio(s) creado(s)";
        }
        if ($result['updated'] > 0) {
            $parts[] = "{$result['updated']} actualizado(s)";
        }

        return redirect()->back()->with(
            'success',
            'Importación completada: '.implode(', ', $parts).'.'
        );
    }
}
