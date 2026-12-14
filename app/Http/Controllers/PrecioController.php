<?php

namespace App\Http\Controllers;

use App\Actions\Inventario\AnalyzePriceListAction;
use App\Actions\Inventario\BulkUpdateProductPricesAction;
use App\Actions\Inventario\CreateProductoAction;
use App\Enums\ModoMargenPrecio;
use App\Enums\TipoMarca;
use App\Http\Requests\Inventario\AnalyzePriceListRequest;
use App\Http\Requests\Inventario\BulkUpdatePricesRequest;
use App\Http\Requests\Inventario\QuickStoreProductoFromPriceListRequest;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\Proveedor;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PrecioController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Tenant $tenant */
        $tenant = Tenant::findOrFail((int) $user->tenant_id);
        $rawConfig = $tenant->getAttribute('configuracion');
        $config = is_array($rawConfig) ? $rawConfig : [];

        $proveedores = Proveedor::query()
            ->withCount(['productos' => function ($query): void {
                $query->where('activo', true);
            }])
            ->orderBy('razon_social')
            ->get(['id', 'razon_social', 'ruc']);

        return Inertia::render('Inventario/Precios/Index', [
            'proveedores' => $proveedores,
            'marcas' => Marca::where('tipo', TipoMarca::Producto->value)
                ->orderBy('nombre')
                ->get(['id', 'nombre']),
            'categorias' => Categoria::orderBy('nombre')->get(['id', 'nombre', 'tipo']),
            'configuracion' => [
                'cotizacion_dolar' => isset($config['precios_cotizacion_dolar']) ? (float) $config['precios_cotizacion_dolar'] : 7500.0,
                'cotizacion_actualizada_at' => $config['precios_cotizacion_actualizada_at'] ?? null,
                'modo_margen' => $config['precios_modo_margen'] ?? ModoMargenPrecio::MantenerActual->value,
                'margen_porcentaje' => isset($config['precios_margen_porcentaje']) ? (float) $config['precios_margen_porcentaje'] : 30.0,
                'redondeo_gs' => isset($config['precios_redondeo_gs']) ? (int) $config['precios_redondeo_gs'] : 5000,
                'ultimo_proveedor_id' => isset($config['precios_ultimo_proveedor_id']) ? (int) $config['precios_ultimo_proveedor_id'] : null,
            ],
        ]);
    }

    public function analyze(AnalyzePriceListRequest $request, AnalyzePriceListAction $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Tenant $tenant */
        $tenant = Tenant::findOrFail((int) $user->tenant_id);

        /** @var array{
         *     proveedor_id: int,
         *     texto_lista: string,
         *     cotizacion_dolar: float|int,
         *     modo_margen: string,
         *     margen_porcentaje: float|int,
         *     redondeo_gs: int
         * } $validated */
        $validated = $request->validated();

        $resultado = $action->execute(
            tenant: $tenant,
            proveedorId: (int) $validated['proveedor_id'],
            rawText: $validated['texto_lista'],
            cotizacionDolar: (float) $validated['cotizacion_dolar'],
            modoMargen: ModoMargenPrecio::from($validated['modo_margen']),
            margenPorcentaje: (float) $validated['margen_porcentaje'],
            redondeoGs: (int) $validated['redondeo_gs'],
        );

        return response()->json($resultado);
    }

    public function bulkUpdate(BulkUpdatePricesRequest $request, BulkUpdateProductPricesAction $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Tenant $tenant */
        $tenant = Tenant::findOrFail((int) $user->tenant_id);

        /** @var array{
         *     items: list<array{
         *         producto_id: int,
         *         costo_unitario_actual: float|int,
         *         precio_venta_sugerido: float|int
         *     }>,
         *     proveedor_id?: int|null,
         *     cotizacion_dolar?: float|int|null,
         *     modo_margen?: string|null,
         *     margen_porcentaje?: float|int|null,
         *     redondeo_gs?: int|null
         * } $validated */
        $validated = $request->validated();

        $preferences = [
            'proveedor_id' => isset($validated['proveedor_id']) ? (int) $validated['proveedor_id'] : null,
            'cotizacion_dolar' => isset($validated['cotizacion_dolar']) ? (float) $validated['cotizacion_dolar'] : null,
            'modo_margen' => $validated['modo_margen'] ?? null,
            'margen_porcentaje' => isset($validated['margen_porcentaje']) ? (float) $validated['margen_porcentaje'] : null,
            'redondeo_gs' => isset($validated['redondeo_gs']) ? (int) $validated['redondeo_gs'] : null,
        ];

        $resultado = $action->execute($tenant, $validated['items'], $preferences);

        return response()->json([
            'message' => "Se actualizaron {$resultado['actualizados']} producto(s) exitosamente.",
            'actualizados' => $resultado['actualizados'],
            'productos' => $resultado['productos'],
        ]);
    }

    public function quickStoreProducto(QuickStoreProductoFromPriceListRequest $request, CreateProductoAction $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     nombre: string,
         *     codigo_sku?: string|null,
         *     medida_cubierta: string,
         *     categoria_id?: int|null,
         *     marca_id?: int|null,
         *     proveedor_habitual_id: int,
         *     costo_unitario_actual: float|int,
         *     precio_venta_sugerido: float|int,
         *     tasa_iva?: int,
         *     stock_minimo?: float|int,
         *     stock_inicial?: float|int
         * } $validated */
        $validated = $request->validated();

        $producto = $action->execute($tenantId, (int) $user->id, [
            ...$validated,
            'activo' => true,
        ]);

        $producto->load(['marca:id,nombre', 'categoria:id,nombre']);
        $marca = $producto->marca instanceof Marca ? $producto->marca : null;
        $categoria = $producto->categoria instanceof Categoria ? $producto->categoria : null;

        return response()->json([
            'message' => "Producto \"{$producto->nombre}\" agregado al catálogo.",
            'producto' => [
                'id' => $producto->id,
                'nombre' => $producto->nombre,
                'codigo_sku' => $producto->codigo_sku,
                'medida_cubierta' => $producto->medida_cubierta,
                'marca' => $marca?->nombre,
                'categoria' => $categoria?->nombre,
                'stock_actual' => (float) $producto->stock_actual,
                'costo_unitario_actual' => (float) $producto->costo_unitario_actual,
                'precio_venta_sugerido' => (float) $producto->precio_venta_sugerido,
            ],
        ], 201);
    }
}
