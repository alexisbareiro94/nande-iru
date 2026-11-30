<?php

namespace App\Http\Controllers;

use App\Actions\Inventario\CreateProductoAction;
use App\Actions\Inventario\DeleteProductoAction;
use App\Actions\Inventario\ImportProductosExcelAction;
use App\Actions\Inventario\UpdateProductoAction;
use App\Enums\TipoMarca;
use App\Http\Requests\Inventario\ImportCatalogoExcelRequest;
use App\Http\Requests\Inventario\StoreProductoRequest;
use App\Http\Requests\Inventario\UpdateProductoRequest;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class ProductoController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $categoriaId = $request->filled('categoria_id') ? (int) $request->input('categoria_id') : null;
        $marcaId = $request->filled('marca_id') ? (int) $request->input('marca_id') : null;
        $bajoStock = $request->boolean('bajo_stock');

        $query = Producto::query()
            ->with(['categoria', 'marca', 'proveedorHabitual'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('nombre', 'ilike', "%{$search}%")
                        ->orWhere('codigo_sku', 'ilike', "%{$search}%")
                        ->orWhere('medida_cubierta', 'ilike', "%{$search}%");
                });
            })
            ->when($categoriaId !== null, fn ($q) => $q->where('categoria_id', $categoriaId))
            ->when($marcaId !== null, fn ($q) => $q->where('marca_id', $marcaId))
            ->when($bajoStock, fn ($q) => $q->whereColumn('stock_actual', '<=', 'stock_minimo'))
            ->orderBy('nombre');

        return Inertia::render('Inventario/Productos/Index', [
            'productos' => $query->paginate(15)->withQueryString(),
            'categorias' => Categoria::orderBy('nombre')->get(['id', 'nombre']),
            'marcas' => Marca::where('tipo', TipoMarca::Producto->value)->orderBy('nombre')->get(['id', 'nombre']),
            'proveedores' => Proveedor::orderBy('razon_social')->get(['id', 'razon_social']),
            'filters' => [
                'search' => $search,
                'categoria_id' => $categoriaId,
                'marca_id' => $marcaId,
                'bajo_stock' => $bajoStock,
            ],
            'conteo_bajo_stock' => Producto::whereColumn('stock_actual', '<=', 'stock_minimo')->count(),
        ]);
    }

    public function store(StoreProductoRequest $request, CreateProductoAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var int $tenantId */
        $tenantId = $user->tenant_id;

        /** @var array{
         *     nombre: string,
         *     categoria_id?: int|null,
         *     marca_id?: int|null,
         *     proveedor_habitual_id?: int|null,
         *     codigo_sku?: string|null,
         *     medida_cubierta?: string|null,
         *     costo_unitario_actual?: float|int,
         *     precio_venta_sugerido: float|int,
         *     tasa_iva?: int,
         *     stock_minimo?: float|int,
         *     stock_inicial?: float|int,
         *     especificaciones?: array<string, mixed>|null,
         *     activo?: bool
         * } $validated */
        $validated = $request->validated();

        $action->execute($tenantId, (int) $user->id, $validated);

        return redirect()->back()->with('success', 'Producto registrado exitosamente en el catálogo.');
    }

    public function update(UpdateProductoRequest $request, Producto $producto, UpdateProductoAction $action): RedirectResponse
    {
        /** @var array{
         *     nombre: string,
         *     categoria_id?: int|null,
         *     marca_id?: int|null,
         *     proveedor_habitual_id?: int|null,
         *     codigo_sku?: string|null,
         *     medida_cubierta?: string|null,
         *     costo_unitario_actual?: float|int,
         *     precio_venta_sugerido: float|int,
         *     tasa_iva?: int,
         *     stock_minimo?: float|int,
         *     especificaciones?: array<string, mixed>|null,
         *     activo?: bool
         * } $validated */
        $validated = $request->validated();

        $action->execute($producto, $validated);

        return redirect()->back()->with('success', 'Producto actualizado exitosamente.');
    }

    public function destroy(Producto $producto, DeleteProductoAction $action): RedirectResponse
    {
        try {
            $action->execute($producto);

            return redirect()->back()->with('success', 'Producto eliminado exitosamente.');
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function downloadTemplate(Request $request, ImportProductosExcelAction $action): HttpResponse
    {
        /** @var User $user */
        $user = $request->user();
        $contents = $action->generateTemplate((int) $user->tenant_id);

        return response($contents, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="plantilla_productos.xlsx"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function importExcel(ImportCatalogoExcelRequest $request, ImportProductosExcelAction $action): RedirectResponse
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
            (int) $user->id,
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
            $parts[] = "{$result['created']} producto(s) creado(s)";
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
