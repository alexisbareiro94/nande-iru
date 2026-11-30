<?php

namespace App\Actions\Inventario;

use App\Enums\TipoCategoria;
use App\Models\CatalogoServicio;
use App\Models\Categoria;
use App\Services\SimpleXlsxService;
use DomainException;
use Illuminate\Support\Facades\DB;

class ImportServiciosExcelAction
{
    public const int MAX_ROWS = 1000;

    /** @var list<string> */
    public const array TEMPLATE_HEADERS = [
        'nombre',
        'codigo',
        'categoria',
        'descripcion',
        'precio_base',
        'costo_operativo',
        'tasa_iva',
        'duracion_min',
        'activo',
    ];

    /** @var list<string> */
    private const array REQUIRED_HEADERS = [
        'nombre',
        'precio_base',
    ];

    public function __construct(
        private SimpleXlsxService $xlsxService,
        private CreateCatalogoServicioAction $createServicioAction,
        private UpdateCatalogoServicioAction $updateServicioAction,
    ) {}

    /**
     * Genera el archivo .xlsx oficial de plantilla para importar servicios.
     */
    public function generateTemplate(int $tenantId): string
    {
        $categorias = Categoria::where('tenant_id', $tenantId)
            ->orderBy('nombre')
            ->pluck('nombre')
            ->all();

        $ejemploCategoria = Categoria::where('tenant_id', $tenantId)
            ->where('tipo', TipoCategoria::Servicio->value)
            ->orderBy('nombre')
            ->value('nombre') ?? ($categorias[0] ?? 'Alineación y Balanceo');

        $instruccionesRows = [
            ['nombre', 'Sí', 'Nombre del servicio, único por empresa (máx. 150 caracteres).', 'Alineación 3D Camioneta'],
            ['codigo', 'No', 'Código interno único por empresa (máx. 40 caracteres).', 'SRV-ALIN-CAM'],
            ['categoria', 'No', 'Nombre de categoría. Si no existe en su empresa, se creará automáticamente como categoría de servicio.', $ejemploCategoria],
            ['descripcion', 'No', 'Detalle técnico del servicio (máx. 1000 caracteres).', 'Alineación láser 3D completa para camionetas 4x4.'],
            ['precio_base', 'Sí', 'Precio base del servicio con IVA en Gs. Número mayor o igual a 0.', '180000'],
            ['costo_operativo', 'No', 'Costo operativo estimado en Gs. Número mayor o igual a 0 (por defecto 0).', '25000'],
            ['tasa_iva', 'No', 'Solo se permite 10, 5 o 0 (por defecto 10).', '10'],
            ['duracion_min', 'No', 'Duración estimada en minutos. Número entero mayor o igual a 1 (opcional).', '45'],
            ['activo', 'No', 'SI o NO (por defecto SI).', 'SI'],
            ['', '', '', ''],
            ['CATÁLOGOS ACTUALES EN SU EMPRESA', '', '', ''],
            ['Categorías disponibles', '', $categorias !== [] ? implode(', ', $categorias) : 'Aún no registradas (se crearán automáticamente)', ''],
        ];

        return $this->xlsxService->generate([
            [
                'name' => 'Servicios',
                'headers' => self::TEMPLATE_HEADERS,
                'rows' => [
                    [
                        'Alineación 3D Camioneta 4x4 (Ejemplo)',
                        'EJ-SRV-ALIN4X4',
                        $ejemploCategoria,
                        'Alineación láser computarizada en eje delantero y trasero para camionetas.',
                        180000,
                        25000,
                        10,
                        45,
                        'SI',
                    ],
                    [
                        'Balanceo Computarizado Camión Liviano (Ejemplo)',
                        'EJ-SRV-BALCAM',
                        $ejemploCategoria,
                        'Balanceo dinámico por rueda para camiones livianos y utilitarios.',
                        45000,
                        8000,
                        10,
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
     * Valida e importa todos los servicios de un archivo .xlsx dentro de una transacción atómica.
     *
     * @return array{
     *     ok: bool,
     *     created: int,
     *     updated: int,
     *     errors: list<string>
     * }
     */
    public function execute(int $tenantId, string $filePath, bool $actualizarExistentes = false): array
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

        // Pre-cargar catálogos del tenant
        /** @var array<string, Categoria> $categoriasMap */
        $categoriasMap = [];
        foreach (Categoria::where('tenant_id', $tenantId)->get() as $categoria) {
            $categoriasMap[mb_strtolower(trim($categoria->nombre), 'UTF-8')] = $categoria;
        }

        /** @var array<string, CatalogoServicio> $serviciosByNombre */
        $serviciosByNombre = [];
        /** @var array<string, CatalogoServicio> $serviciosByCodigo */
        $serviciosByCodigo = [];
        foreach (CatalogoServicio::where('tenant_id', $tenantId)->get() as $servicio) {
            $serviciosByNombre[mb_strtolower(trim($servicio->nombre), 'UTF-8')] = $servicio;
            if (! empty($servicio->codigo)) {
                $serviciosByCodigo[mb_strtolower(trim((string) $servicio->codigo), 'UTF-8')] = $servicio;
            }
        }

        $errors = [];
        $preparedRows = [];
        /** @var array<string, int> $seenNombresInFile */
        $seenNombresInFile = [];
        /** @var array<string, int> $seenCodigosInFile */
        $seenCodigosInFile = [];

        foreach ($parsed['rows'] as $row) {
            $rowNum = $row['row_number'];
            $v = $row['values'];

            $nombre = trim($v['nombre'] ?? '');
            $codigo = trim($v['codigo'] ?? '');
            $categoriaNombre = trim($v['categoria'] ?? '');
            $descripcion = trim($v['descripcion'] ?? '');
            $precioRaw = trim($v['precio_base'] ?? '');
            $costoRaw = trim($v['costo_operativo'] ?? '');
            $ivaRaw = trim($v['tasa_iva'] ?? '');
            $duracionRaw = trim($v['duracion_min'] ?? '');
            $activoRaw = trim($v['activo'] ?? '');

            $rowHasError = false;

            if ($nombre === '') {
                $errors[] = "Fila {$rowNum}: El campo 'nombre' es obligatorio.";
                $rowHasError = true;
            } elseif (mb_strlen($nombre, 'UTF-8') > 150) {
                $errors[] = "Fila {$rowNum}: El 'nombre' no puede superar los 150 caracteres.";
                $rowHasError = true;
            }

            if ($codigo !== '' && mb_strlen($codigo, 'UTF-8') > 40) {
                $errors[] = "Fila {$rowNum}: El 'codigo' no puede superar los 40 caracteres.";
                $rowHasError = true;
            }

            if ($descripcion !== '' && mb_strlen($descripcion, 'UTF-8') > 1000) {
                $errors[] = "Fila {$rowNum}: La 'descripcion' no puede superar los 1000 caracteres.";
                $rowHasError = true;
            }

            if ($nombre !== '') {
                $nombreLower = mb_strtolower($nombre, 'UTF-8');
                if (isset($seenNombresInFile[$nombreLower])) {
                    $errors[] = "Fila {$rowNum}: El servicio '{$nombre}' está duplicado dentro del archivo (ya apareció en la fila {$seenNombresInFile[$nombreLower]}).";
                    $rowHasError = true;
                } else {
                    $seenNombresInFile[$nombreLower] = $rowNum;
                }
            }

            if ($codigo !== '') {
                $codigoLower = mb_strtolower($codigo, 'UTF-8');
                if (isset($seenCodigosInFile[$codigoLower])) {
                    $errors[] = "Fila {$rowNum}: El 'codigo' ({$codigo}) está duplicado dentro del archivo (ya apareció en la fila {$seenCodigosInFile[$codigoLower]}).";
                    $rowHasError = true;
                } else {
                    $seenCodigosInFile[$codigoLower] = $rowNum;
                }
            }

            $existingByCodigo = $codigo !== '' ? ($serviciosByCodigo[mb_strtolower($codigo, 'UTF-8')] ?? null) : null;
            $existingByNombre = $nombre !== '' ? ($serviciosByNombre[mb_strtolower($nombre, 'UTF-8')] ?? null) : null;
            $existingService = null;

            if ($existingByCodigo !== null && $existingByNombre !== null && $existingByCodigo->id !== $existingByNombre->id) {
                $errors[] = "Fila {$rowNum}: Conflicto entre el código '{$codigo}' y el nombre '{$nombre}', ya que pertenecen a servicios distintos en el catálogo.";
                $rowHasError = true;
            } elseif ($existingByCodigo !== null || $existingByNombre !== null) {
                $matched = $existingByCodigo ?? $existingByNombre;
                if (! $actualizarExistentes) {
                    $errors[] = "Fila {$rowNum}: El servicio '{$nombre}'".($codigo !== '' ? " (código {$codigo})" : '')." ya existe en el catálogo. Active 'Actualizar existentes' si desea modificarlo.";
                    $rowHasError = true;
                } else {
                    $existingService = $matched;
                }
            }

            $precioBase = $this->xlsxService->parseNumber($precioRaw);
            if ($precioBase === null || $precioBase < 0) {
                $errors[] = "Fila {$rowNum}: El campo 'precio_base' es obligatorio y debe ser un número mayor o igual a 0.";
                $rowHasError = true;
            }

            $costoOperativo = 0.0;
            if ($costoRaw !== '') {
                $parsedCosto = $this->xlsxService->parseNumber($costoRaw);
                if ($parsedCosto === null || $parsedCosto < 0) {
                    $errors[] = "Fila {$rowNum}: El campo 'costo_operativo' debe ser un número mayor o igual a 0.";
                    $rowHasError = true;
                } else {
                    $costoOperativo = $parsedCosto;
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

            $duracionMin = null;
            if ($duracionRaw !== '') {
                $parsedDur = $this->xlsxService->parseNumber($duracionRaw);
                if ($parsedDur === null || $parsedDur < 1 || (float) ((int) $parsedDur) !== $parsedDur) {
                    $errors[] = "Fila {$rowNum}: El campo 'duracion_min' debe ser un número entero mayor o igual a 1.";
                    $rowHasError = true;
                } else {
                    $duracionMin = (int) $parsedDur;
                }
            }

            $activo = $this->xlsxService->parseBoolean($activoRaw, true);
            if ($activo === null) {
                $errors[] = "Fila {$rowNum}: El campo 'activo' debe ser SI o NO.";
                $rowHasError = true;
            }

            if ($categoriaNombre !== '' && mb_strlen($categoriaNombre, 'UTF-8') > 100) {
                $errors[] = "Fila {$rowNum}: La 'categoria' no puede superar los 100 caracteres.";
                $rowHasError = true;
            }

            if (! $rowHasError) {
                $preparedRows[] = [
                    'existing' => $existingService,
                    'categoria_nombre' => $categoriaNombre,
                    'payload' => [
                        'nombre' => $nombre,
                        'codigo' => $codigo !== '' ? $codigo : null,
                        'descripcion' => $descripcion !== '' ? $descripcion : null,
                        'precio_base' => round((float) $precioBase, 2),
                        'costo_operativo_estimado' => round($costoOperativo, 2),
                        'tasa_iva' => $tasaIva,
                        'duracion_estimada_min' => $duracionMin,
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
            $preparedRows,
            &$categoriasMap,
            &$created,
            &$updated
        ): void {
            foreach ($preparedRows as $item) {
                $categoriaId = null;
                if ($item['categoria_nombre'] !== '') {
                    $catKey = mb_strtolower($item['categoria_nombre'], 'UTF-8');
                    if (! isset($categoriasMap[$catKey])) {
                        $categoriasMap[$catKey] = Categoria::create([
                            'tenant_id' => $tenantId,
                            'nombre' => $item['categoria_nombre'],
                            'tipo' => TipoCategoria::Servicio,
                        ]);
                    }
                    $categoriaId = (int) $categoriasMap[$catKey]->id;
                }

                $payload = [
                    ...$item['payload'],
                    'categoria_id' => $categoriaId,
                ];

                if ($item['existing'] instanceof CatalogoServicio) {
                    $this->updateServicioAction->execute($item['existing'], $payload);
                    $updated++;
                } else {
                    $this->createServicioAction->execute($tenantId, $payload);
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
            $errors[] = 'Faltan columnas obligatorias en el Excel de Servicios: '.implode(', ', $missingRequired).'. Descargue y utilice la plantilla oficial.';
        }

        $unknownHeaders = array_values(array_diff($headers, self::TEMPLATE_HEADERS));
        if ($unknownHeaders !== []) {
            $errors[] = 'El archivo contiene columnas no reconocidas para Servicios: '.implode(', ', $unknownHeaders).'. Verifique que esté usando la plantilla oficial de Servicios.';
        }

        return $errors;
    }
}
