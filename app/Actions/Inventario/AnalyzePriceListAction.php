<?php

namespace App\Actions\Inventario;

use App\Enums\ModoMargenPrecio;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\Tenant;
use App\Services\PriceListParserService;

class AnalyzePriceListAction
{
    public function __construct(
        private readonly PriceListParserService $parser,
    ) {}

    /**
     * Analiza una lista de precios en texto plano, persiste los parámetros y cruza con los productos del distribuidor.
     *
     * @return array{
     *     coincidencias: list<array{
     *         producto_id: int,
     *         nombre: string,
     *         codigo_sku: ?string,
     *         medida_cubierta: string,
     *         marca: ?string,
     *         categoria: ?string,
     *         stock_actual: float,
     *         costo_actual_gs: float,
     *         precio_venta_actual_gs: float,
     *         margen_actual_porcentaje: ?float,
     *         precio_usd: float,
     *         medida_lista: string,
     *         aro: ?string,
     *         tipo_coincidencia: string,
     *         costo_nuevo_gs: int,
     *         precio_venta_nuevo_gs: int,
     *         margen_aplicado_porcentaje: float,
     *         diferencia_costo_gs: float,
     *         diferencia_costo_porcentaje: ?float
     *     }>,
     *     no_registrados: list<array{
     *         index: int,
     *         linea_numero: int,
     *         aro: ?string,
     *         medida_display: string,
     *         medida_base: string,
     *         sufijo: ?string,
     *         medida_normalizada: string,
     *         medida_base_normalizada: string,
     *         precio_usd: float,
     *         costo_nuevo_gs: int,
     *         precio_venta_nuevo_gs: int
     *     }>,
     *     lineas_no_reconocidas: list<array{linea_numero: int, texto: string}>,
     *     advertencias: list<string>,
     *     resumen: array{
     *         total_items_lista: int,
     *         total_coincidencias: int,
     *         total_con_stock: int,
     *         total_no_registrados: int,
     *         total_no_reconocidas: int
     *     },
     *     parametros: array{
     *         proveedor_id: int,
     *         cotizacion_dolar: float,
     *         cotizacion_actualizada_at: string,
     *         modo_margen: string,
     *         margen_porcentaje: float,
     *         redondeo_gs: int
     *     }
     * }
     */
    public function execute(
        Tenant $tenant,
        int $proveedorId,
        string $rawText,
        float $cotizacionDolar,
        ModoMargenPrecio $modoMargen,
        float $margenPorcentaje,
        int $redondeoGs,
    ): array {
        $nowIso = now()->toIso8601String();
        $this->persistPreferences($tenant, $proveedorId, $cotizacionDolar, $modoMargen, $margenPorcentaje, $redondeoGs, $nowIso);

        $parsed = $this->parser->parse($rawText);

        $productos = Producto::query()
            ->with(['marca:id,nombre', 'categoria:id,nombre'])
            ->where('proveedor_habitual_id', $proveedorId)
            ->where('activo', true)
            ->whereNotNull('medida_cubierta')
            ->orderBy('nombre')
            ->get();

        $indexedProducts = [];
        foreach ($productos as $producto) {
            $medidaRaw = (string) $producto->medida_cubierta;
            if (trim($medidaRaw) === '') {
                continue;
            }

            $parts = $this->parser->extractBaseAndSuffix($medidaRaw);
            $sufijoNorm = $parts['sufijo'] !== null
                ? str_replace('/', '', $this->parser->normalizeMeasure($parts['sufijo']))
                : null;
            $fullNorm = $sufijoNorm !== null ? "{$parts['base']}{$sufijoNorm}" : $parts['base'];

            $indexedProducts[] = [
                'producto' => $producto,
                'base_norm' => $parts['base'],
                'sufijo_norm' => $sufijoNorm,
                'full_norm' => $fullNorm,
                'nombre_upper' => str_replace('/', '', strtoupper($producto->nombre)),
            ];
        }

        $coincidencias = [];
        $noRegistrados = [];

        foreach ($parsed['items'] as $item) {
            $matchedEntries = $this->matchProductsForItem($item, $indexedProducts);

            if ($matchedEntries === []) {
                $costoNuevoGs = $this->parser->roundUpGuaranies($item['precio_usd'] * $cotizacionDolar, $redondeoGs);
                $precioVentaNuevoGs = $this->parser->roundUpGuaranies($costoNuevoGs * (1 + ($margenPorcentaje / 100)), $redondeoGs);

                $noRegistrados[] = [
                    'index' => $item['index'],
                    'linea_numero' => $item['linea_numero'],
                    'aro' => $item['aro'],
                    'medida_display' => $item['medida_display'],
                    'medida_base' => $item['medida_base'],
                    'sufijo' => $item['sufijo'],
                    'medida_normalizada' => $item['medida_normalizada'],
                    'medida_base_normalizada' => $item['medida_base_normalizada'],
                    'precio_usd' => $item['precio_usd'],
                    'costo_nuevo_gs' => $costoNuevoGs,
                    'precio_venta_nuevo_gs' => $precioVentaNuevoGs,
                ];

                continue;
            }

            foreach ($matchedEntries as $match) {
                /** @var Producto $producto */
                $producto = $match['producto'];
                $costoActual = (float) $producto->costo_unitario_actual;
                $precioVentaActual = (float) $producto->precio_venta_sugerido;

                $margenActualPorcentaje = ($costoActual > 0 && $precioVentaActual > $costoActual)
                    ? round((($precioVentaActual - $costoActual) / $costoActual) * 100, 2)
                    : null;

                $costoNuevoGs = $this->parser->roundUpGuaranies($item['precio_usd'] * $cotizacionDolar, $redondeoGs);

                $margenAplicado = ($modoMargen === ModoMargenPrecio::MantenerActual && $margenActualPorcentaje !== null)
                    ? $margenActualPorcentaje
                    : $margenPorcentaje;

                $precioVentaNuevoGs = $this->parser->roundUpGuaranies(
                    $costoNuevoGs * (1 + ($margenAplicado / 100)),
                    $redondeoGs
                );

                $diferenciaCostoGs = (float) ($costoNuevoGs - round($costoActual));
                $diferenciaCostoPorcentaje = $costoActual > 0
                    ? round((($costoNuevoGs - $costoActual) / $costoActual) * 100, 2)
                    : null;

                $marca = $producto->marca instanceof Marca ? $producto->marca : null;
                $categoria = $producto->categoria instanceof Categoria ? $producto->categoria : null;

                $coincidencias[] = [
                    'producto_id' => $producto->id,
                    'nombre' => $producto->nombre,
                    'codigo_sku' => $producto->codigo_sku,
                    'medida_cubierta' => (string) $producto->medida_cubierta,
                    'marca' => $marca?->nombre,
                    'categoria' => $categoria?->nombre,
                    'stock_actual' => (float) $producto->stock_actual,
                    'costo_actual_gs' => $costoActual,
                    'precio_venta_actual_gs' => $precioVentaActual,
                    'margen_actual_porcentaje' => $margenActualPorcentaje,
                    'precio_usd' => $item['precio_usd'],
                    'medida_lista' => $item['medida_display'],
                    'aro' => $item['aro'],
                    'tipo_coincidencia' => $match['tipo'],
                    'costo_nuevo_gs' => $costoNuevoGs,
                    'precio_venta_nuevo_gs' => $precioVentaNuevoGs,
                    'margen_aplicado_porcentaje' => round($margenAplicado, 2),
                    'diferencia_costo_gs' => $diferenciaCostoGs,
                    'diferencia_costo_porcentaje' => $diferenciaCostoPorcentaje,
                ];
            }
        }

        $totalConStock = count(array_filter(
            $coincidencias,
            static fn (array $c): bool => $c['stock_actual'] > 0
        ));

        return [
            'coincidencias' => $coincidencias,
            'no_registrados' => $noRegistrados,
            'lineas_no_reconocidas' => $parsed['lineas_no_reconocidas'],
            'advertencias' => $parsed['advertencias'],
            'resumen' => [
                'total_items_lista' => count($parsed['items']),
                'total_coincidencias' => count($coincidencias),
                'total_con_stock' => $totalConStock,
                'total_no_registrados' => count($noRegistrados),
                'total_no_reconocidas' => count($parsed['lineas_no_reconocidas']),
            ],
            'parametros' => [
                'proveedor_id' => $proveedorId,
                'cotizacion_dolar' => $cotizacionDolar,
                'cotizacion_actualizada_at' => $nowIso,
                'modo_margen' => $modoMargen->value,
                'margen_porcentaje' => $margenPorcentaje,
                'redondeo_gs' => $redondeoGs,
            ],
        ];
    }

    /**
     * @param array{
     *     sufijo: ?string,
     *     medida_normalizada: string,
     *     medida_base_normalizada: string
     * } $item
     * @param list<array{
     *     producto: Producto,
     *     base_norm: string,
     *     sufijo_norm: ?string,
     *     full_norm: string,
     *     nombre_upper: string
     * }> $indexedProducts
     * @return list<array{producto: Producto, tipo: string}>
     */
    private function matchProductsForItem(array $item, array $indexedProducts): array
    {
        $exactos = [];
        $exactosNombre = [];
        $baseFallback = [];

        $itemFullNorm = $item['medida_normalizada'];
        $itemBaseNorm = $item['medida_base_normalizada'];
        $itemSuffixNorm = $item['sufijo'] !== null
            ? str_replace('/', '', $this->parser->normalizeMeasure($item['sufijo']))
            : null;

        foreach ($indexedProducts as $entry) {
            if ($entry['full_norm'] === $itemFullNorm) {
                $exactos[] = ['producto' => $entry['producto'], 'tipo' => 'exacto'];

                continue;
            }

            if ($entry['base_norm'] !== $itemBaseNorm) {
                continue;
            }

            if ($itemSuffixNorm !== null) {
                if ($entry['sufijo_norm'] === null) {
                    if (preg_match('/\b'.preg_quote($itemSuffixNorm, '/').'\b/', $entry['nombre_upper']) === 1) {
                        $exactosNombre[] = ['producto' => $entry['producto'], 'tipo' => 'exacto_nombre'];
                    } else {
                        $baseFallback[] = ['producto' => $entry['producto'], 'tipo' => 'medida_base'];
                    }
                }
            } else {
                $baseFallback[] = ['producto' => $entry['producto'], 'tipo' => 'medida_base'];
            }
        }

        if ($exactos !== [] || $exactosNombre !== []) {
            return array_merge($exactos, $exactosNombre);
        }

        return $baseFallback;
    }

    private function persistPreferences(
        Tenant $tenant,
        int $proveedorId,
        float $cotizacionDolar,
        ModoMargenPrecio $modoMargen,
        float $margenPorcentaje,
        int $redondeoGs,
        string $nowIso,
    ): void {
        $rawConfig = $tenant->getAttribute('configuracion');
        $config = is_array($rawConfig) ? $rawConfig : [];
        $config['precios_cotizacion_dolar'] = $cotizacionDolar;
        $config['precios_cotizacion_actualizada_at'] = $nowIso;
        $config['precios_modo_margen'] = $modoMargen->value;
        $config['precios_margen_porcentaje'] = $margenPorcentaje;
        $config['precios_redondeo_gs'] = $redondeoGs;
        $config['precios_ultimo_proveedor_id'] = $proveedorId;

        $tenant->update(['configuracion' => $config]);
    }
}
