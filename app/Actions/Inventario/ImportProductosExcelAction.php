<?php

namespace App\Actions\Inventario;

use App\Enums\TipoCategoria;
use App\Enums\TipoMarca;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Services\SimpleXlsxService;
use DomainException;
use Illuminate\Support\Facades\DB;

class ImportProductosExcelAction
{
    public const int MAX_ROWS = 1000;

    /** @var list<string> */
    public const array TEMPLATE_HEADERS = [
        'nombre',
        'codigo_sku',
        'categoria',
        'marca',
        'proveedor',
        'medida_cubierta',
        'costo_unitario',
        'precio_venta',
        'tasa_iva',
        'stock_inicial',
        'stock_minimo',
        'activo',
    ];

    /** @var list<string> */
    private const array REQUIRED_HEADERS = [
        'nombre',
        'precio_venta',
    ];

    public function __construct(
        private SimpleXlsxService $xlsxService,
        private CreateProductoAction $createProductoAction,
        private UpdateProductoAction $updateProductoAction,
    ) {}

    /**
     * Genera el archivo .xlsx oficial de plantilla para importar productos.
     */
    public function generateTemplate(int $tenantId): string
    {
        $categorias = Categoria::where('tenant_id', $tenantId)
            ->orderBy('nombre')
            ->pluck('nombre')
            ->all();

        $marcas = Marca::where('tenant_id', $tenantId)
            ->where('tipo', TipoMarca::Producto->value)
            ->orderBy('nombre')
            ->pluck('nombre')
            ->all();

        $proveedores = Proveedor::where('tenant_id', $tenantId)
            ->orderBy('razon_social')
            ->get(['razon_social', 'ruc'])
            ->map(fn (Proveedor $p) => "{$p->razon_social} ({$p->ruc})")
            ->all();

        $ejemploCategoria = $categorias[0] ?? 'Cubiertas Auto y Camioneta';
        $ejemploMarca = $marcas[0] ?? 'Pirelli';
        $ejemploProveedor = Proveedor::where('tenant_id', $tenantId)->orderBy('razon_social')->value('razon_social') ?? '';

        $instruccionesRows = [
            ['nombre', 'Sí', 'Nombre del producto (máx. 180 caracteres).', 'Neumático Pirelli 205/55 R16'],
            ['codigo_sku', 'No', 'Código único por empresa (máx. 60). Se usa para identificar duplicados o actualizar.', 'CUB-PIR-2055516'],
            ['categoria', 'No', 'Nombre de categoría. Si no existe en su empresa, se creará automáticamente.', $ejemploCategoria],
            ['marca', 'No', 'Marca del producto. Si no existe en su empresa, se creará automáticamente.', $ejemploMarca],
            ['proveedor', 'No', 'Razón social o RUC de un proveedor ya registrado en el sistema (puede dejarse vacío).', $ejemploProveedor],
            ['medida_cubierta', 'No', 'Medida de cubierta si corresponde (máx. 40 caracteres).', '205/55 R16'],
            ['costo_unitario', 'No', 'Costo unitario en Gs. Número mayor o igual a 0 (por defecto 0).', '420000'],
            ['precio_venta', 'Sí', 'Precio de venta sugerido con IVA en Gs. Número mayor o igual a 0.', '650000'],
            ['tasa_iva', 'No', 'Solo se permite 10, 5 o 0 (por defecto 10).', '10'],
            ['stock_inicial', 'No', 'Stock inicial al crear el producto (genera movimiento en Kardex). No modifica stock al actualizar.', '12'],
            ['stock_minimo', 'No', 'Umbral de alerta de bajo stock. Número mayor o igual a 0 (por defecto 0).', '4'],
            ['activo', 'No', 'SI o NO (por defecto SI).', 'SI'],
            ['', '', '', ''],
            ['CATÁLOGOS ACTUALES EN SU EMPRESA', '', '', ''],
            ['Categorías disponibles', '', $categorias !== [] ? implode(', ', $categorias) : 'Aún no registradas (se crearán automáticamente)', ''],
            ['Marcas disponibles', '', $marcas !== [] ? implode(', ', $marcas) : 'Aún no registradas (se crearán automáticamente)', ''],
            ['Proveedores registrados', '', $proveedores !== [] ? implode(', ', $proveedores) : 'Sin proveedores registrados (dejar columna vacía)', ''],
        ];

        return $this->xlsxService->generate([
            [
                'name' => 'Productos',
                'headers' => self::TEMPLATE_HEADERS,
                'rows' => [
                    [
                        'Neumático Ejemplo 205/55 R16 91V',
                        'EJ-CUB-2055516',
                        $ejemploCategoria,
                        $ejemploMarca,
                        $ejemploProveedor,
                        '205/55 R16',
                        480000,
                        690000,
                        10,
                        16,
                        4,
                        'SI',
                    ],
                    [
                        'Válvula Tubeless TR414 Ejemplo',
                        'EJ-ACC-TR414',
                        'Accesorios y Válvulas',
                        '',
                        $ejemploProveedor,
                        '',
                        3500,
                        10000,
                        10,
                        100,
                        20,
                        'SI',
                    ],
                ],
            ],
            [
                'name' => 'Instrucciones',
                'headers' => ['Columna', 'Obligatorio', 'Regla / Descripción', 'Ejemplo'],
                'rows' => $instruccionesRows,
            ],
        ]);
    }

    /**
     * Valida e importa todos los productos de un archivo .xlsx dentro de una transacción atómica.
     *
     * @return array{
     *     ok: bool,
     *     created: int,
     *     updated: int,
     *     errors: list<string>
     * }
     */
    public function execute(int $tenantId, int $userId, string $filePath, bool $actualizarExistentes = false): array
    {
        try {
            $parsed = $this->xlsxService->readFirstSheet($filePath);
        } catch (DomainException $e) {
            return [
                'ok' => false,
                'created' => 0,
                'updated' => 0,
                'errors' => [$e->getMessage()],
            ];
        }

        $headerErrors = $this->validateHeaders($parsed['headers']);
        if ($headerErrors !== []) {
            return [
                'ok' => false,
                'created' => 0,
                'updated' => 0,
                'errors' => $headerErrors,
            ];
        }

        if ($parsed['rows'] === []) {
            return [
                'ok' => false,
                'created' => 0,
                'updated' => 0,
                'errors' => ['El archivo Excel no contiene filas de datos debajo de los encabezados.'],
            ];
        }

        if (count($parsed['rows']) > self::MAX_ROWS) {
            return [
                'ok' => false,
                'created' => 0,
                'updated' => 0,
                'errors' => ['El archivo supera el máximo permitido de '.self::MAX_ROWS.' filas por importación.'],
            ];
        }

        // Pre-cargar catálogos del tenant para evitar consultas N+1
        /** @var array<string, Categoria> $categoriasMap */
        $categoriasMap = [];
        foreach (Categoria::where('tenant_id', $tenantId)->get() as $categoria) {
            $categoriasMap[mb_strtolower(trim($categoria->nombre), 'UTF-8')] = $categoria;
        }

        /** @var array<string, Marca> $marcasMap */
        $marcasMap = [];
        foreach (Marca::where('tenant_id', $tenantId)->where('tipo', TipoMarca::Producto->value)->get() as $marca) {
            $marcasMap[mb_strtolower(trim($marca->nombre), 'UTF-8')] = $marca;
        }

        /** @var array<string, Proveedor> $proveedoresByNombre */
        $proveedoresByNombre = [];
        /** @var array<string, Proveedor> $proveedoresByRuc */
        $proveedoresByRuc = [];
        foreach (Proveedor::where('tenant_id', $tenantId)->get() as $proveedor) {
            $proveedoresByNombre[mb_strtolower(trim($proveedor->razon_social), 'UTF-8')] = $proveedor;
            if (! empty($proveedor->ruc)) {
                $proveedoresByRuc[mb_strtolower(trim($proveedor->ruc), 'UTF-8')] = $proveedor;
            }
        }

        /** @var array<string, Producto> $productosBySku */
        $productosBySku = [];
        foreach (Producto::where('tenant_id', $tenantId)->whereNotNull('codigo_sku')->get() as $producto) {
            $skuKey = mb_strtolower(trim((string) $producto->codigo_sku), 'UTF-8');
            if ($skuKey !== '') {
                $productosBySku[$skuKey] = $producto;
            }
        }

        $errors = [];
        $preparedRows = [];
        /** @var array<string, int> $seenSkusInFile */
        $seenSkusInFile = [];

        foreach ($parsed['rows'] as $row) {
            $rowNum = $row['row_number'];
            $v = $row['values'];

            $nombre = trim($v['nombre'] ?? '');
            $sku = trim($v['codigo_sku'] ?? '');
            $categoriaNombre = trim($v['categoria'] ?? '');
            $marcaNombre = trim($v['marca'] ?? '');
            $proveedorRef = trim($v['proveedor'] ?? '');
            $medida = trim($v['medida_cubierta'] ?? '');
            $costoRaw = trim($v['costo_unitario'] ?? '');
            $precioRaw = trim($v['precio_venta'] ?? '');
            $ivaRaw = trim($v['tasa_iva'] ?? '');
            $stockInicialRaw = trim($v['stock_inicial'] ?? '');
            $stockMinimoRaw = trim($v['stock_minimo'] ?? '');
            $activoRaw = trim($v['activo'] ?? '');

            $rowHasError = false;

            if ($nombre === '') {
                $errors[] = "Fila {$rowNum}: El campo 'nombre' es obligatorio.";
                $rowHasError = true;
            } elseif (mb_strlen($nombre, 'UTF-8') > 180) {
                $errors[] = "Fila {$rowNum}: El 'nombre' no puede superar los 180 caracteres.";
                $rowHasError = true;
            }

            if ($sku !== '' && mb_strlen($sku, 'UTF-8') > 60) {
                $errors[] = "Fila {$rowNum}: El 'codigo_sku' no puede superar los 60 caracteres.";
                $rowHasError = true;
            }

            $existingProduct = null;
            if ($sku !== '') {
                $skuLower = mb_strtolower($sku, 'UTF-8');
                if (isset($seenSkusInFile[$skuLower])) {
                    $errors[] = "Fila {$rowNum}: El 'codigo_sku' ({$sku}) está duplicado dentro del archivo (ya apareció en la fila {$seenSkusInFile[$skuLower]}).";
                    $rowHasError = true;
                } else {
                    $seenSkusInFile[$skuLower] = $rowNum;
                }

                if (isset($productosBySku[$skuLower])) {
                    if (! $actualizarExistentes) {
                        $errors[] = "Fila {$rowNum}: El 'codigo_sku' ({$sku}) ya existe en el catálogo. Active 'Actualizar existentes' si desea modificarlo.";
                        $rowHasError = true;
                    } else {
                        $existingProduct = $productosBySku[$skuLower];
                    }
                }
            }

            if ($medida !== '' && mb_strlen($medida, 'UTF-8') > 40) {
                $errors[] = "Fila {$rowNum}: La 'medida_cubierta' no puede superar los 40 caracteres.";
                $rowHasError = true;
            }

            $precioVenta = $this->xlsxService->parseNumber($precioRaw);
            if ($precioVenta === null || $precioVenta < 0) {
                $errors[] = "Fila {$rowNum}: El campo 'precio_venta' es obligatorio y debe ser un número mayor o igual a 0.";
                $rowHasError = true;
            }

            $costoUnitario = 0.0;
            if ($costoRaw !== '') {
                $parsedCosto = $this->xlsxService->parseNumber($costoRaw);
                if ($parsedCosto === null || $parsedCosto < 0) {
                    $errors[] = "Fila {$rowNum}: El campo 'costo_unitario' debe ser un número mayor o igual a 0.";
                    $rowHasError = true;
                } else {
                    $costoUnitario = $parsedCosto;
                }
            }

            $tasaIva = 10;
            if ($ivaRaw !== '') {
                $parsedIva = $this->xlsxService->parseNumber(str_replace('%', '', $ivaRaw));
                if ($parsedIva === null || ! in_array((int) $parsedIva, [0, 5, 10], true) || (float) ((int) $parsedIva) !== $parsedIva) {
                    $errors[] = "Fila {$rowNum}: La 'tasa_iva' debe ser 10, 5 o 0.";
                    $rowHasError = true;
                } else {
                    $tasaIva = (int) $parsedIva;
                }
            }

            $stockInicial = 0.0;
            if ($stockInicialRaw !== '') {
                $parsedStock = $this->xlsxService->parseNumber($stockInicialRaw);
                if ($parsedStock === null || $parsedStock < 0) {
                    $errors[] = "Fila {$rowNum}: El campo 'stock_inicial' debe ser un número mayor o igual a 0.";
                    $rowHasError = true;
                } else {
                    $stockInicial = $parsedStock;
                }
            }

            $stockMinimo = 0.0;
            if ($stockMinimoRaw !== '') {
                $parsedMin = $this->xlsxService->parseNumber($stockMinimoRaw);
                if ($parsedMin === null || $parsedMin < 0) {
                    $errors[] = "Fila {$rowNum}: El campo 'stock_minimo' debe ser un número mayor o igual a 0.";
                    $rowHasError = true;
                } else {
                    $stockMinimo = $parsedMin;
                }
            }

            $activo = $this->xlsxService->parseBoolean($activoRaw, true);
            if ($activo === null) {
                $errors[] = "Fila {$rowNum}: El campo 'activo' debe ser SI o NO.";
                $rowHasError = true;
            }

            $proveedorId = null;
            if ($proveedorRef !== '') {
                $provKey = mb_strtolower($proveedorRef, 'UTF-8');
                $proveedorMatch = $proveedoresByNombre[$provKey] ?? $proveedoresByRuc[$provKey] ?? null;
                if ($proveedorMatch === null) {
                    $errors[] = "Fila {$rowNum}: El proveedor '{$proveedorRef}' no se encuentra registrado. Regístrelo primero o deje la celda vacía.";
                    $rowHasError = true;
                } else {
                    $proveedorId = (int) $proveedorMatch->id;
                }
            }

            if ($categoriaNombre !== '' && mb_strlen($categoriaNombre, 'UTF-8') > 100) {
                $errors[] = "Fila {$rowNum}: La 'categoria' no puede superar los 100 caracteres.";
                $rowHasError = true;
            }

            if ($marcaNombre !== '' && mb_strlen($marcaNombre, 'UTF-8') > 100) {
                $errors[] = "Fila {$rowNum}: La 'marca' no puede superar los 100 caracteres.";
                $rowHasError = true;
            }

            if (! $rowHasError) {
                $preparedRows[] = [
                    'existing' => $existingProduct,
                    'categoria_nombre' => $categoriaNombre,
                    'marca_nombre' => $marcaNombre,
                    'payload' => [
                        'nombre' => $nombre,
                        'codigo_sku' => $sku !== '' ? $sku : null,
                        'proveedor_habitual_id' => $proveedorId,
                        'medida_cubierta' => $medida !== '' ? $medida : null,
                        'costo_unitario_actual' => round($costoUnitario, 2),
                        'precio_venta_sugerido' => round((float) $precioVenta, 2),
                        'tasa_iva' => $tasaIva,
                        'stock_inicial' => round($stockInicial, 2),
                        'stock_minimo' => round($stockMinimo, 2),
                        'activo' => (bool) $activo,
                    ],
                ];
            }
        }

        if ($errors !== []) {
            return [
                'ok' => false,
                'created' => 0,
                'updated' => 0,
                'errors' => $errors,
            ];
        }

        $created = 0;
        $updated = 0;

        DB::transaction(function () use (
            $tenantId,
            $userId,
            $preparedRows,
            &$categoriasMap,
            &$marcasMap,
            &$created,
            &$updated
        ): void {
            foreach ($preparedRows as $item) {
                $categoriaId = null;
                if ($item['categoria_nombre'] !== '') {
                    $catKey = mb_strtolower($item['categoria_nombre'], 'UTF-8');
                    if (! isset($categoriasMap[$catKey])) {
                        $tipoCat = $item['payload']['medida_cubierta'] !== null
                            ? TipoCategoria::Cubierta
                            : TipoCategoria::Accesorio;

                        $categoriasMap[$catKey] = Categoria::create([
                            'tenant_id' => $tenantId,
                            'nombre' => $item['categoria_nombre'],
                            'tipo' => $tipoCat,
                        ]);
                    }
                    $categoriaId = (int) $categoriasMap[$catKey]->id;
                }

                $marcaId = null;
                if ($item['marca_nombre'] !== '') {
                    $marcaKey = mb_strtolower($item['marca_nombre'], 'UTF-8');
                    if (! isset($marcasMap[$marcaKey])) {
                        $marcasMap[$marcaKey] = Marca::create([
                            'tenant_id' => $tenantId,
                            'nombre' => $item['marca_nombre'],
                            'tipo' => TipoMarca::Producto,
                        ]);
                    }
                    $marcaId = (int) $marcasMap[$marcaKey]->id;
                }

                $payload = [
                    ...$item['payload'],
                    'categoria_id' => $categoriaId,
                    'marca_id' => $marcaId,
                ];

                if ($item['existing'] instanceof Producto) {
                    $this->updateProductoAction->execute($item['existing'], $payload);
                    $updated++;
                } else {
                    $this->createProductoAction->execute($tenantId, $userId, $payload);
                    $created++;
                }
            }
        });

        return [
            'ok' => true,
            'created' => $created,
            'updated' => $updated,
            'errors' => [],
        ];
    }

    /**
     * @param  list<string>  $headers
     * @return list<string>
     */
    private function validateHeaders(array $headers): array
    {
        $errors = [];

        $missingRequired = array_values(array_diff(self::REQUIRED_HEADERS, $headers));
        if ($missingRequired !== []) {
            $errors[] = 'Faltan columnas obligatorias en el Excel de Productos: '.implode(', ', $missingRequired).'. Descargue y utilice la plantilla oficial.';
        }

        $unknownHeaders = array_values(array_diff($headers, self::TEMPLATE_HEADERS));
        if ($unknownHeaders !== []) {
            $errors[] = 'El archivo contiene columnas no reconocidas para Productos: '.implode(', ', $unknownHeaders).'. Verifique que esté usando la plantilla oficial de Productos.';
        }

        return $errors;
    }
}
