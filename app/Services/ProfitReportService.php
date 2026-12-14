<?php

namespace App\Services;

use App\Enums\EstadoGastoOperativo;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\MetodoPago;
use App\Enums\OrigenOrden;
use App\Enums\TipoItem;
use App\Models\Cobro;
use App\Models\CobroMetodo;
use App\Models\GastoOperativo;
use App\Models\LiquidacionSalario;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\Producto;
use App\Models\SesionCaja;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ProfitReportService
{
    public function __construct(
        protected IvaCalculatorService $ivaCalculator
    ) {}

    /**
     * Genera el reporte de Utilidad Neta Real y balance financiero del negocio.
     * Fórmula: Ingresos - CMV (Costo Histórico Congelado) - Gastos Operativos - Sueldos = Utilidad Neta Real.
     *
     * @param array{
     *     fecha_desde?: ?string,
     *     fecha_hasta?: ?string,
     *     con_iva?: bool|string|int
     * } $filters
     * @return array<string, mixed>
     */
    public function generateProfitReport(int $tenantId, array $filters = []): array
    {
        $fechaDesde = ! empty($filters['fecha_desde'])
            ? (string) $filters['fecha_desde']
            : now()->startOfMonth()->toDateString();

        $fechaHasta = ! empty($filters['fecha_hasta'])
            ? (string) $filters['fecha_hasta']
            : now()->toDateString();

        $conIva = isset($filters['con_iva'])
            ? filter_var($filters['con_iva'], FILTER_VALIDATE_BOOLEAN)
            : true;

        $startDateTime = Carbon::parse($fechaDesde)->startOfDay();
        $endDateTime = Carbon::parse($fechaHasta)->endOfDay();

        // 1. Consulta consolidada de Órdenes Completadas (Ventas)
        $ordenesQuery = Orden::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('estado_operativo', EstadoOperativoOrden::Completada->value)
            ->whereBetween('fecha_emision', [$startDateTime, $endDateTime]);

        $ordenesTotales = (clone $ordenesQuery)->selectRaw('
            COUNT(id) as cantidad,
            COALESCE(SUM(total_general), 0) as total_general,
            COALESCE(SUM(total_neto_sin_iva), 0) as total_neto_sin_iva,
            COALESCE(SUM(costo_total_historico), 0) as costo_total_historico,
            COALESCE(SUM(total_gravado_10), 0) as gravado_10,
            COALESCE(SUM(total_iva_10), 0) as iva_10,
            COALESCE(SUM(total_gravado_5), 0) as gravado_5,
            COALESCE(SUM(total_iva_5), 0) as iva_5,
            COALESCE(SUM(total_exento), 0) as exento
        ')->first();

        $cantOrdenes = (int) ($ordenesTotales->cantidad ?? 0);
        $totalGeneral = round((float) ($ordenesTotales->total_general ?? 0), 2);
        $totalNetoSinIva = round((float) ($ordenesTotales->total_neto_sin_iva ?? 0), 2);
        $cmvTotal = round((float) ($ordenesTotales->costo_total_historico ?? 0), 2);

        // Desglose de ingresos por origen (Taller, Mostrador, Caja Rápida)
        $ingresosPorOrigenRaw = (clone $ordenesQuery)
            ->selectRaw('
                origen,
                COUNT(id) as cantidad,
                COALESCE(SUM(total_general), 0) as total_con_iva,
                COALESCE(SUM(total_neto_sin_iva), 0) as total_sin_iva,
                COALESCE(SUM(costo_total_historico), 0) as costo_historico
            ')
            ->groupBy('origen')
            ->get();

        $ingresosPorOrigen = $ingresosPorOrigenRaw->map(function ($row) {
            $conIvaVal = round((float) $row->total_con_iva, 2);
            $sinIvaVal = round((float) $row->total_sin_iva, 2);
            $costoVal = round((float) $row->costo_historico, 2);

            $origenStr = $row->origen instanceof OrigenOrden ? $row->origen->value : (string) $row->origen;

            return [
                'origen' => $origenStr,
                'cantidad' => (int) $row->cantidad,
                'total_con_iva' => $conIvaVal,
                'total_sin_iva' => $sinIvaVal,
                'costo_historico' => $costoVal,
                'utilidad_sin_iva' => round($sinIvaVal - $costoVal, 2),
            ];
        })->values()->all();

        // Desglose por tipo de ítem (Productos vs Servicios de taller)
        $itemsBreakdownRaw = OrdenItem::withoutGlobalScopes()
            ->join('ordenes', 'orden_items.orden_id', '=', 'ordenes.id')
            ->where('orden_items.tenant_id', $tenantId)
            ->where('ordenes.estado_operativo', EstadoOperativoOrden::Completada->value)
            ->whereBetween('ordenes.fecha_emision', [$startDateTime, $endDateTime])
            ->selectRaw('
                orden_items.tipo_item,
                COALESCE(SUM(orden_items.cantidad), 0) as cantidad,
                COALESCE(SUM(orden_items.subtotal_bruto), 0) as subtotal_bruto,
                COALESCE(SUM(orden_items.subtotal_neto_sin_iva), 0) as subtotal_neto,
                COALESCE(SUM(orden_items.costo_total_historico), 0) as costo_historico,
                COALESCE(SUM(orden_items.utilidad_bruta_con_iva), 0) as utilidad_con_iva,
                COALESCE(SUM(orden_items.utilidad_bruta_sin_iva), 0) as utilidad_sin_iva
            ')
            ->groupBy('orden_items.tipo_item')
            ->get()
            ->keyBy(fn ($item) => $item->tipo_item instanceof TipoItem ? $item->tipo_item->value : (string) $item->tipo_item);

        $prodRow = $itemsBreakdownRaw->get(TipoItem::Producto->value);
        $servRow = $itemsBreakdownRaw->get(TipoItem::Servicio->value);

        $porTipoItem = [
            'productos' => [
                'unidades' => round((float) ($prodRow->cantidad ?? 0), 2),
                'total_con_iva' => round((float) ($prodRow->subtotal_bruto ?? 0), 2),
                'total_sin_iva' => round((float) ($prodRow->subtotal_neto ?? 0), 2),
                'costo_historico' => round((float) ($prodRow->costo_historico ?? 0), 2),
                'utilidad_con_iva' => round((float) ($prodRow->utilidad_con_iva ?? 0), 2),
                'utilidad_sin_iva' => round((float) ($prodRow->utilidad_sin_iva ?? 0), 2),
            ],
            'servicios' => [
                'unidades' => round((float) ($servRow->cantidad ?? 0), 2),
                'total_con_iva' => round((float) ($servRow->subtotal_bruto ?? 0), 2),
                'total_sin_iva' => round((float) ($servRow->subtotal_neto ?? 0), 2),
                'costo_historico' => round((float) ($servRow->costo_historico ?? 0), 2),
                'utilidad_con_iva' => round((float) ($servRow->utilidad_con_iva ?? 0), 2),
                'utilidad_sin_iva' => round((float) ($servRow->utilidad_sin_iva ?? 0), 2),
            ],
        ];

        // 2. Gastos Operativos
        $gastosQuery = GastoOperativo::withoutGlobalScopes()
            ->where('gastos_operativos.tenant_id', $tenantId)
            ->where('gastos_operativos.estado', EstadoGastoOperativo::Registrado->value)
            ->whereBetween('gastos_operativos.fecha_gasto', [$fechaDesde, $fechaHasta]);

        $gastosTotales = (clone $gastosQuery)->selectRaw('
            COUNT(gastos_operativos.id) as cantidad,
            COALESCE(SUM(gastos_operativos.monto_total), 0) as total_con_iva,
            COALESCE(SUM(gastos_operativos.monto_neto_sin_iva), 0) as total_sin_iva,
            COALESCE(SUM(gastos_operativos.monto_iva_credito), 0) as total_iva_credito
        ')->first();

        $gastosConIva = round((float) ($gastosTotales->total_con_iva ?? 0), 2);
        $gastosSinIva = round((float) ($gastosTotales->total_sin_iva ?? 0), 2);
        $gastosIvaCredito = round((float) ($gastosTotales->total_iva_credito ?? 0), 2);
        $gastosCount = (int) ($gastosTotales->cantidad ?? 0);

        // Gastos por categoría y tipo fijo/variable
        $gastosPorCategoriaRaw = (clone $gastosQuery)
            ->join('categorias_gasto', 'gastos_operativos.categoria_gasto_id', '=', 'categorias_gasto.id')
            ->selectRaw('
                categorias_gasto.id as categoria_id,
                categorias_gasto.nombre,
                categorias_gasto.es_fijo,
                COUNT(gastos_operativos.id) as cantidad,
                COALESCE(SUM(gastos_operativos.monto_total), 0) as total_con_iva,
                COALESCE(SUM(gastos_operativos.monto_neto_sin_iva), 0) as total_sin_iva
            ')
            ->groupBy('categorias_gasto.id', 'categorias_gasto.nombre', 'categorias_gasto.es_fijo')
            ->orderByDesc('total_con_iva')
            ->get();

        $gastosFijosConIva = 0.0;
        $gastosFijosSinIva = 0.0;
        $gastosVariablesConIva = 0.0;
        $gastosVariablesSinIva = 0.0;

        $porCategoria = $gastosPorCategoriaRaw->map(function ($row) use (
            &$gastosFijosConIva,
            &$gastosFijosSinIva,
            &$gastosVariablesConIva,
            &$gastosVariablesSinIva
        ) {
            $conIvaVal = round((float) $row->total_con_iva, 2);
            $sinIvaVal = round((float) $row->total_sin_iva, 2);

            if ((bool) $row->es_fijo) {
                $gastosFijosConIva += $conIvaVal;
                $gastosFijosSinIva += $sinIvaVal;
            } else {
                $gastosVariablesConIva += $conIvaVal;
                $gastosVariablesSinIva += $sinIvaVal;
            }

            return [
                'categoria_id' => (int) $row->categoria_id,
                'nombre' => (string) $row->nombre,
                'es_fijo' => (bool) $row->es_fijo,
                'cantidad' => (int) $row->cantidad,
                'total_con_iva' => $conIvaVal,
                'total_sin_iva' => $sinIvaVal,
            ];
        })->values()->all();

        // 3. Liquidaciones de Salarios
        $sueldosQuery = LiquidacionSalario::withoutGlobalScopes()
            ->where('liquidaciones_salarios.tenant_id', $tenantId)
            ->whereBetween('liquidaciones_salarios.fecha_pago', [$fechaDesde, $fechaHasta]);

        $sueldosTotales = (clone $sueldosQuery)->selectRaw('
            COUNT(id) as cantidad,
            COALESCE(SUM(monto), 0) as total_sueldos
        ')->first();

        $sueldosTotal = round((float) ($sueldosTotales->total_sueldos ?? 0), 2);
        $sueldosCount = (int) ($sueldosTotales->cantidad ?? 0);

        // Sueldos por tipo
        $sueldosPorTipoRaw = (clone $sueldosQuery)
            ->selectRaw('tipo, COUNT(id) as cantidad, COALESCE(SUM(monto), 0) as total')
            ->groupBy('tipo')
            ->get();

        $sueldosPorTipo = $sueldosPorTipoRaw->map(function ($row) {
            $tipoStr = is_object($row->tipo) && property_exists($row->tipo, 'value') ? $row->tipo->value : (string) $row->tipo;

            return [
                'tipo' => $tipoStr,
                'cantidad' => (int) $row->cantidad,
                'total' => round((float) $row->total, 2),
            ];
        })->values()->all();

        // Sueldos por empleado
        $sueldosPorEmpleadoRaw = (clone $sueldosQuery)
            ->join('empleados', 'liquidaciones_salarios.empleado_id', '=', 'empleados.id')
            ->selectRaw('
                empleados.id as empleado_id,
                empleados.nombre_completo,
                empleados.cargo,
                COUNT(liquidaciones_salarios.id) as cantidad,
                COALESCE(SUM(liquidaciones_salarios.monto), 0) as total
            ')
            ->groupBy('empleados.id', 'empleados.nombre_completo', 'empleados.cargo')
            ->orderByDesc('total')
            ->get();

        $sueldosPorEmpleado = $sueldosPorEmpleadoRaw->map(function ($row) {
            return [
                'empleado_id' => (int) $row->empleado_id,
                'nombre_completo' => (string) $row->nombre_completo,
                'cargo' => (string) $row->cargo,
                'cantidad' => (int) $row->cantidad,
                'total' => round((float) $row->total, 2),
            ];
        })->values()->all();

        // 4. Cálculos Financieros según el conmutador Con IVA / Sin IVA
        $ingresosBase = $conIva ? $totalGeneral : $totalNetoSinIva;
        $gastosBase = $conIva ? $gastosConIva : $gastosSinIva;

        $utilidadBruta = round($ingresosBase - $cmvTotal, 2);
        $margenBrutoPct = $ingresosBase > 0 ? round(($utilidadBruta / $ingresosBase) * 100, 2) : 0.0;

        $utilidadNetaReal = round($utilidadBruta - $gastosBase - $sueldosTotal, 2);
        $margenNetoPct = $ingresosBase > 0 ? round(($utilidadNetaReal / $ingresosBase) * 100, 2) : 0.0;

        // 5. Balance Fiscal de IVA
        $fiscalSummary = $this->ivaCalculator->calculateFiscalSummary($tenantId, $fechaDesde, $fechaHasta);

        // 6. Evolución Diaria (para timeline / gráficos)
        $tendenciaDiaria = $this->buildDailyTimeline(
            tenantId: $tenantId,
            fechaDesde: $fechaDesde,
            fechaHasta: $fechaHasta,
            conIva: $conIva
        );

        return [
            'filtros' => [
                'fecha_desde' => $fechaDesde,
                'fecha_hasta' => $fechaHasta,
                'con_iva' => $conIva,
            ],
            'resumen' => [
                'ingresos_totales' => $ingresosBase,
                'cmv_total' => $cmvTotal,
                'utilidad_bruta' => $utilidadBruta,
                'margen_bruto_porcentaje' => $margenBrutoPct,
                'gastos_operativos_totales' => $gastosBase,
                'sueldos_totales' => $sueldosTotal,
                'utilidad_neta' => $utilidadNetaReal,
                'margen_neto_porcentaje' => $margenNetoPct,
            ],
            'ingresos_desglose' => [
                'cantidad_ordenes' => $cantOrdenes,
                'por_origen' => $ingresosPorOrigen,
                'por_tipo_item' => $porTipoItem,
                'fiscal' => [
                    'total_gravado_10' => round((float) ($ordenesTotales->gravado_10 ?? 0), 2),
                    'total_iva_10' => round((float) ($ordenesTotales->iva_10 ?? 0), 2),
                    'total_gravado_5' => round((float) ($ordenesTotales->gravado_5 ?? 0), 2),
                    'total_iva_5' => round((float) ($ordenesTotales->iva_5 ?? 0), 2),
                    'total_exento' => round((float) ($ordenesTotales->exento ?? 0), 2),
                    'total_debito_fiscal' => round(
                        (float) ($ordenesTotales->iva_10 ?? 0) + (float) ($ordenesTotales->iva_5 ?? 0),
                        2
                    ),
                ],
            ],
            'gastos_desglose' => [
                'total_con_iva' => $gastosConIva,
                'total_sin_iva' => $gastosSinIva,
                'total_iva_credito' => $gastosIvaCredito,
                'cantidad' => $gastosCount,
                'fijos_con_iva' => round($gastosFijosConIva, 2),
                'fijos_sin_iva' => round($gastosFijosSinIva, 2),
                'variables_con_iva' => round($gastosVariablesConIva, 2),
                'variables_sin_iva' => round($gastosVariablesSinIva, 2),
                'por_categoria' => $porCategoria,
            ],
            'sueldos_desglose' => [
                'total_pagado' => $sueldosTotal,
                'cantidad' => $sueldosCount,
                'por_tipo' => $sueldosPorTipo,
                'por_empleado' => $sueldosPorEmpleado,
            ],
            'iva_resumen' => $fiscalSummary,
            'tendencia_diaria' => $tendenciaDiaria,
        ];
    }

    /**
     * Construye la serie temporal diaria de ingresos, CMV, gastos y utilidad.
     *
     * @return list<array{
     *     fecha: string,
     *     ingresos: float,
     *     cmv: float,
     *     gastos: float,
     *     sueldos: float,
     *     utilidad_neta: float
     * }>
     */
    protected function buildDailyTimeline(int $tenantId, string $fechaDesde, string $fechaHasta, bool $conIva): array
    {
        $start = Carbon::parse($fechaDesde)->startOfDay();
        $end = Carbon::parse($fechaHasta)->endOfDay();

        // No generar más de 62 días para evitar payloads excesivos
        if ($start->diffInDays($end) > 62) {
            return [];
        }

        // 1. Ingresos y CMV por día
        $colIngresos = $conIva ? 'total_general' : 'total_neto_sin_iva';

        $ordenesPorDia = Orden::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('estado_operativo', EstadoOperativoOrden::Completada->value)
            ->whereBetween('fecha_emision', [$start, $end])
            ->selectRaw("
                DATE(fecha_emision) as dia,
                COALESCE(SUM({$colIngresos}), 0) as ingresos,
                COALESCE(SUM(costo_total_historico), 0) as cmv
            ")
            ->groupBy(DB::raw('DATE(fecha_emision)'))
            ->get()
            ->keyBy(fn ($item) => Carbon::parse($item->dia)->toDateString());

        // 2. Gastos por día
        $colGastos = $conIva ? 'monto_total' : 'monto_neto_sin_iva';

        $gastosPorDia = GastoOperativo::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('estado', EstadoGastoOperativo::Registrado->value)
            ->whereBetween('fecha_gasto', [$fechaDesde, $fechaHasta])
            ->selectRaw("
                fecha_gasto as dia,
                COALESCE(SUM({$colGastos}), 0) as gastos
            ")
            ->groupBy('fecha_gasto')
            ->get()
            ->keyBy(fn ($item) => Carbon::parse($item->dia)->toDateString());

        // 3. Sueldos por día
        $sueldosPorDia = LiquidacionSalario::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereBetween('fecha_pago', [$fechaDesde, $fechaHasta])
            ->selectRaw('
                fecha_pago as dia,
                COALESCE(SUM(monto), 0) as sueldos
            ')
            ->groupBy('fecha_pago')
            ->get()
            ->keyBy(fn ($item) => Carbon::parse($item->dia)->toDateString());

        $timeline = [];
        $period = CarbonPeriod::create($fechaDesde, $fechaHasta);

        foreach ($period as $date) {
            $dStr = $date->toDateString();

            $ing = round((float) ($ordenesPorDia->get($dStr)?->ingresos ?? 0), 2);
            $cost = round((float) ($ordenesPorDia->get($dStr)?->cmv ?? 0), 2);
            $gast = round((float) ($gastosPorDia->get($dStr)?->gastos ?? 0), 2);
            $suel = round((float) ($sueldosPorDia->get($dStr)?->sueldos ?? 0), 2);

            $utilidad = round($ing - $cost - $gast - $suel, 2);

            $timeline[] = [
                'fecha' => $dStr,
                'ingresos' => $ing,
                'cmv' => $cost,
                'gastos' => $gast,
                'sueldos' => $suel,
                'utilidad_neta' => $utilidad,
            ];
        }

        return $timeline;
    }

    /**
     * Métricas de taller: Clientes frecuentes, ranking de servicios y rotación de cubiertas.
     *
     * @param array{
     *     fecha_desde?: ?string,
     *     fecha_hasta?: ?string,
     *     limit?: int
     * } $filters
     * @return array<string, mixed>
     */
    public function getWorkshopAnalytics(int $tenantId, array $filters = []): array
    {
        $fechaDesde = ! empty($filters['fecha_desde'])
            ? (string) $filters['fecha_desde']
            : now()->startOfMonth()->toDateString();

        $fechaHasta = ! empty($filters['fecha_hasta'])
            ? (string) $filters['fecha_hasta']
            : now()->toDateString();

        $limit = isset($filters['limit']) ? max(1, min(50, (int) $filters['limit'])) : 10;

        $startDateTime = Carbon::parse($fechaDesde)->startOfDay();
        $endDateTime = Carbon::parse($fechaHasta)->endOfDay();

        // 1. Clientes más frecuentes
        $clientesFrecuentesRaw = Orden::withoutGlobalScopes()
            ->join('clientes', 'ordenes.cliente_id', '=', 'clientes.id')
            ->where('ordenes.tenant_id', $tenantId)
            ->where('ordenes.estado_operativo', EstadoOperativoOrden::Completada->value)
            ->whereBetween('ordenes.fecha_emision', [$startDateTime, $endDateTime])
            ->selectRaw('
                clientes.id as cliente_id,
                clientes.nombre_razon_social,
                clientes.ruc_ci,
                clientes.telefono,
                COUNT(ordenes.id) as total_visitas,
                COALESCE(SUM(ordenes.total_general), 0) as total_consumido,
                MAX(ordenes.fecha_emision) as ultima_visita
            ')
            ->groupBy('clientes.id', 'clientes.nombre_razon_social', 'clientes.ruc_ci', 'clientes.telefono')
            ->orderByDesc('total_visitas')
            ->orderByDesc('total_consumido')
            ->limit($limit)
            ->get();

        $clientesFrecuentes = $clientesFrecuentesRaw->map(function ($row) {
            return [
                'cliente_id' => (int) $row->cliente_id,
                'nombre_razon_social' => (string) $row->nombre_razon_social,
                'ruc_ci' => (string) ($row->ruc_ci ?? 'S/D'),
                'telefono' => (string) ($row->telefono ?? ''),
                'total_visitas' => (int) $row->total_visitas,
                'total_consumido' => round((float) $row->total_consumido, 2),
                'ultima_visita' => $row->ultima_visita ? Carbon::parse($row->ultima_visita)->format('d/m/Y H:i') : null,
            ];
        })->values()->all();

        // 2. Ranking de Servicios de Mano de Obra
        $rankingServiciosRaw = OrdenItem::withoutGlobalScopes()
            ->join('ordenes', 'orden_items.orden_id', '=', 'ordenes.id')
            ->join('catalogo_servicios', 'orden_items.catalogo_servicio_id', '=', 'catalogo_servicios.id')
            ->where('orden_items.tenant_id', $tenantId)
            ->where('ordenes.estado_operativo', EstadoOperativoOrden::Completada->value)
            ->where('orden_items.tipo_item', TipoItem::Servicio->value)
            ->whereBetween('ordenes.fecha_emision', [$startDateTime, $endDateTime])
            ->selectRaw('
                catalogo_servicios.id as servicio_id,
                catalogo_servicios.nombre,
                catalogo_servicios.codigo,
                COALESCE(SUM(orden_items.cantidad), 0) as total_cantidad,
                COALESCE(SUM(orden_items.subtotal_bruto), 0) as total_ingresos_con_iva,
                COALESCE(SUM(orden_items.subtotal_neto_sin_iva), 0) as total_ingresos_sin_iva,
                COALESCE(SUM(orden_items.costo_total_historico), 0) as total_costo_historico,
                COALESCE(SUM(orden_items.utilidad_bruta_sin_iva), 0) as total_utilidad_sin_iva
            ')
            ->groupBy('catalogo_servicios.id', 'catalogo_servicios.nombre', 'catalogo_servicios.codigo')
            ->orderByDesc('total_cantidad')
            ->orderByDesc('total_ingresos_con_iva')
            ->limit($limit)
            ->get();

        $rankingServicios = $rankingServiciosRaw->map(function ($row) {
            return [
                'servicio_id' => (int) $row->servicio_id,
                'nombre' => (string) $row->nombre,
                'codigo' => (string) ($row->codigo ?? ''),
                'total_cantidad' => round((float) $row->total_cantidad, 2),
                'total_ingresos_con_iva' => round((float) $row->total_ingresos_con_iva, 2),
                'total_ingresos_sin_iva' => round((float) $row->total_ingresos_sin_iva, 2),
                'total_costo_historico' => round((float) $row->total_costo_historico, 2),
                'total_utilidad_sin_iva' => round((float) $row->total_utilidad_sin_iva, 2),
            ];
        })->values()->all();

        // 3. Medidas de Cubiertas con Mayor Rotación
        $rotacionCubiertasRaw = OrdenItem::withoutGlobalScopes()
            ->join('ordenes', 'orden_items.orden_id', '=', 'ordenes.id')
            ->join('productos', 'orden_items.producto_id', '=', 'productos.id')
            ->where('orden_items.tenant_id', $tenantId)
            ->where('ordenes.estado_operativo', EstadoOperativoOrden::Completada->value)
            ->where('orden_items.tipo_item', TipoItem::Producto->value)
            ->whereBetween('ordenes.fecha_emision', [$startDateTime, $endDateTime])
            ->selectRaw("
                COALESCE(NULLIF(TRIM(productos.medida_cubierta), ''), 'Otras Mercaderías') as medida_cubierta,
                COALESCE(SUM(orden_items.cantidad), 0) as total_cubiertas_vendidas,
                COALESCE(SUM(orden_items.subtotal_bruto), 0) as total_ingresos_con_iva,
                COALESCE(SUM(orden_items.subtotal_neto_sin_iva), 0) as total_ingresos_sin_iva,
                COALESCE(SUM(orden_items.costo_total_historico), 0) as total_costo_historico,
                COALESCE(SUM(orden_items.utilidad_bruta_sin_iva), 0) as total_utilidad_sin_iva
            ")
            ->groupBy(DB::raw("COALESCE(NULLIF(TRIM(productos.medida_cubierta), ''), 'Otras Mercaderías')"))
            ->orderByDesc('total_cubiertas_vendidas')
            ->orderByDesc('total_ingresos_con_iva')
            ->limit($limit)
            ->get();

        $rotacionCubiertas = $rotacionCubiertasRaw->map(function ($row) {
            return [
                'medida_cubierta' => (string) $row->medida_cubierta,
                'total_cubiertas_vendidas' => round((float) $row->total_cubiertas_vendidas, 2),
                'total_ingresos_con_iva' => round((float) $row->total_ingresos_con_iva, 2),
                'total_ingresos_sin_iva' => round((float) $row->total_ingresos_sin_iva, 2),
                'total_costo_historico' => round((float) $row->total_costo_historico, 2),
                'total_utilidad_sin_iva' => round((float) $row->total_utilidad_sin_iva, 2),
            ];
        })->values()->all();

        return [
            'periodo' => [
                'desde' => $fechaDesde,
                'hasta' => $fechaHasta,
            ],
            'clientes_frecuentes' => $clientesFrecuentes,
            'ranking_servicios' => $rankingServicios,
            'rotacion_cubiertas' => $rotacionCubiertas,
        ];
    }

    /**
     * Construye el resumen ejecutivo visual para la Vista Resumida de /reportes:
     * Top productos y servicios, formas de pago, evolución gráfica, ticket promedio y comparativa.
     *
     * @param array{
     *     fecha_desde?: ?string,
     *     fecha_hasta?: ?string,
     *     con_iva?: bool|string|int
     * } $filters
     * @param  array<string, mixed>  $reporteActual
     * @param  array<string, mixed>  $tallerActual
     * @return array<string, mixed>
     */
    public function getExecutiveSummary(
        int $tenantId,
        array $filters,
        array $reporteActual,
        array $tallerActual
    ): array {
        $fechaDesde = (string) ($reporteActual['filtros']['fecha_desde'] ?? now()->startOfMonth()->toDateString());
        $fechaHasta = (string) ($reporteActual['filtros']['fecha_hasta'] ?? now()->toDateString());
        $conIva = (bool) ($reporteActual['filtros']['con_iva'] ?? true);

        $startDateTime = Carbon::parse($fechaDesde)->startOfDay();
        $endDateTime = Carbon::parse($fechaHasta)->endOfDay();

        // 1. Top Productos Más Vendidos (hasta Top 10 por unidades y por ingresos)
        $productosBaseQuery = OrdenItem::withoutGlobalScopes()
            ->join('ordenes', 'orden_items.orden_id', '=', 'ordenes.id')
            ->join('productos', 'orden_items.producto_id', '=', 'productos.id')
            ->leftJoin('marcas', 'productos.marca_id', '=', 'marcas.id')
            ->where('orden_items.tenant_id', $tenantId)
            ->where('ordenes.estado_operativo', EstadoOperativoOrden::Completada->value)
            ->where('orden_items.tipo_item', TipoItem::Producto->value)
            ->whereBetween('ordenes.fecha_emision', [$startDateTime, $endDateTime])
            ->selectRaw("
                productos.id as producto_id,
                productos.nombre,
                COALESCE(marcas.nombre, '') as marca,
                COALESCE(productos.codigo_sku, '') as codigo_sku,
                COALESCE(productos.medida_cubierta, '') as medida_cubierta,
                COALESCE(SUM(orden_items.cantidad), 0) as total_unidades,
                COALESCE(SUM(orden_items.subtotal_bruto), 0) as total_ingresos_con_iva,
                COALESCE(SUM(orden_items.subtotal_neto_sin_iva), 0) as total_ingresos_sin_iva,
                COALESCE(SUM(orden_items.costo_total_historico), 0) as total_costo_historico,
                COALESCE(SUM(orden_items.utilidad_bruta_sin_iva), 0) as total_utilidad_sin_iva
            ")
            ->groupBy('productos.id', 'productos.nombre', 'marcas.nombre', 'productos.codigo_sku', 'productos.medida_cubierta');

        $totalProdUnidades = (float) ($reporteActual['ingresos_desglose']['por_tipo_item']['productos']['unidades'] ?? 0);
        $totalProdIngresos = (float) ($conIva
            ? ($reporteActual['ingresos_desglose']['por_tipo_item']['productos']['total_con_iva'] ?? 0)
            : ($reporteActual['ingresos_desglose']['por_tipo_item']['productos']['total_sin_iva'] ?? 0));

        $mapProductRow = static function (object $row) use ($conIva, $totalProdUnidades, $totalProdIngresos): array {
            $unidades = round((float) $row->total_unidades, 2);
            $ingConIva = round((float) $row->total_ingresos_con_iva, 2);
            $ingSinIva = round((float) $row->total_ingresos_sin_iva, 2);
            $ingBase = $conIva ? $ingConIva : $ingSinIva;

            return [
                'producto_id' => (int) $row->producto_id,
                'nombre' => (string) $row->nombre,
                'marca' => (string) $row->marca,
                'codigo_sku' => (string) $row->codigo_sku,
                'medida_cubierta' => (string) $row->medida_cubierta,
                'total_unidades' => $unidades,
                'total_ingresos_con_iva' => $ingConIva,
                'total_ingresos_sin_iva' => $ingSinIva,
                'total_ingresos' => $ingBase,
                'total_costo_historico' => round((float) $row->total_costo_historico, 2),
                'total_utilidad_sin_iva' => round((float) $row->total_utilidad_sin_iva, 2),
                'porcentaje_unidades' => $totalProdUnidades > 0 ? round(($unidades / $totalProdUnidades) * 100, 1) : 0.0,
                'porcentaje_ingresos' => $totalProdIngresos > 0 ? round(($ingBase / $totalProdIngresos) * 100, 1) : 0.0,
            ];
        };

        $topProductosUnidades = (clone $productosBaseQuery)
            ->orderByDesc('total_unidades')
            ->orderByDesc('total_ingresos_con_iva')
            ->limit(10)
            ->get()
            ->map($mapProductRow)
            ->values()
            ->all();

        $orderColIngresos = $conIva ? 'total_ingresos_con_iva' : 'total_ingresos_sin_iva';
        $topProductosIngresos = (clone $productosBaseQuery)
            ->orderByDesc($orderColIngresos)
            ->orderByDesc('total_unidades')
            ->limit(10)
            ->get()
            ->map($mapProductRow)
            ->values()
            ->all();

        // 2. Top Servicios Más Realizados (enriquecido con porcentajes)
        $serviciosRaw = collect($tallerActual['ranking_servicios'] ?? []);
        $totalServCantidad = (float) ($reporteActual['ingresos_desglose']['por_tipo_item']['servicios']['unidades'] ?? 0);
        $totalServIngresos = (float) ($conIva
            ? ($reporteActual['ingresos_desglose']['por_tipo_item']['servicios']['total_con_iva'] ?? 0)
            : ($reporteActual['ingresos_desglose']['por_tipo_item']['servicios']['total_sin_iva'] ?? 0));

        $serviciosMapped = $serviciosRaw->map(function (array $row) use ($conIva, $totalServCantidad, $totalServIngresos): array {
            $cantidad = round((float) ($row['total_cantidad'] ?? 0), 2);
            $ingConIva = round((float) ($row['total_ingresos_con_iva'] ?? 0), 2);
            $ingSinIva = round((float) ($row['total_ingresos_sin_iva'] ?? 0), 2);
            $ingBase = $conIva ? $ingConIva : $ingSinIva;

            return [
                ...$row,
                'total_ingresos' => $ingBase,
                'porcentaje_cantidad' => $totalServCantidad > 0 ? round(($cantidad / $totalServCantidad) * 100, 1) : 0.0,
                'porcentaje_ingresos' => $totalServIngresos > 0 ? round(($ingBase / $totalServIngresos) * 100, 1) : 0.0,
            ];
        });

        $topServiciosCantidad = $serviciosMapped
            ->sortByDesc('total_cantidad')
            ->take(10)
            ->values()
            ->all();

        $topServiciosIngresos = $serviciosMapped
            ->sortByDesc('total_ingresos')
            ->take(10)
            ->values()
            ->all();

        // 3. Formas de Pago (Cobros confirmados en caja del período)
        $pagosPorMetodoRaw = CobroMetodo::query()
            ->join('cobros', 'cobro_metodos.cobro_id', '=', 'cobros.id')
            ->where('cobros.tenant_id', $tenantId)
            ->where('cobros.estado', 'confirmado')
            ->whereBetween('cobros.fecha_cobro', [$startDateTime, $endDateTime])
            ->selectRaw('
                cobro_metodos.metodo_pago,
                COUNT(DISTINCT cobros.id) as cantidad_cobros,
                COALESCE(SUM(cobro_metodos.monto), 0) as total_monto
            ')
            ->groupBy('cobro_metodos.metodo_pago')
            ->orderByDesc('total_monto')
            ->get();

        $totalCobradoMetodos = round((float) $pagosPorMetodoRaw->sum('total_monto'), 2);
        $totalCobrosConfirmados = Cobro::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('estado', 'confirmado')
            ->whereBetween('fecha_cobro', [$startDateTime, $endDateTime])
            ->count();

        $formasPagoItems = $pagosPorMetodoRaw->map(function (object $row) use ($totalCobradoMetodos): array {
            $metodoVal = $row->metodo_pago instanceof MetodoPago
                ? $row->metodo_pago->value
                : (string) $row->metodo_pago;
            $label = MetodoPago::tryFrom($metodoVal)?->label() ?? ucfirst(str_replace('_', ' ', $metodoVal));
            $monto = round((float) $row->total_monto, 2);

            return [
                'metodo' => $metodoVal,
                'label' => $label,
                'cantidad_cobros' => (int) $row->cantidad_cobros,
                'monto' => $monto,
                'porcentaje' => $totalCobradoMetodos > 0 ? round(($monto / $totalCobradoMetodos) * 100, 1) : 0.0,
            ];
        })->values()->all();

        $ctaCtePeriodo = Orden::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada->value)
            ->whereIn('estado_pago', [
                EstadoPagoOrden::Pendiente->value,
                EstadoPagoOrden::AcumuladoCuenta->value,
                EstadoPagoOrden::Parcial->value,
            ])
            ->whereBetween('fecha_emision', [$startDateTime, $endDateTime])
            ->selectRaw('COUNT(id) as cantidad, COALESCE(SUM(saldo_pendiente), 0) as total_saldo')
            ->first();

        // 4. Comparativa contra el período anterior equivalente
        $comparativa = $this->buildPreviousPeriodComparison(
            tenantId: $tenantId,
            startDateTime: $startDateTime,
            endDateTime: $endDateTime,
            conIva: $conIva,
            ingresosActual: (float) ($reporteActual['resumen']['ingresos_totales'] ?? 0),
            utilidadNetaActual: (float) ($reporteActual['resumen']['utilidad_neta'] ?? 0),
            ordenesActual: (int) ($reporteActual['ingresos_desglose']['cantidad_ordenes'] ?? 0)
        );

        // 5. Serie temporal para el gráfico de barras (diaria o mensual en rangos largos)
        $evolucionGrafica = $this->buildChartEvolution(
            tenantId: $tenantId,
            startDateTime: $startDateTime,
            endDateTime: $endDateTime,
            conIva: $conIva,
            tendenciaDiaria: $reporteActual['tendencia_diaria'] ?? []
        );

        // 6. KPIs Rápidos
        $cantOrdenes = (int) ($reporteActual['ingresos_desglose']['cantidad_ordenes'] ?? 0);
        $ingresosTotales = (float) ($reporteActual['resumen']['ingresos_totales'] ?? 0);
        $ticketPromedio = $cantOrdenes > 0 ? round($ingresosTotales / $cantOrdenes, 2) : 0.0;

        return [
            'top_productos' => [
                'por_unidades' => $topProductosUnidades,
                'por_ingresos' => $topProductosIngresos,
            ],
            'top_servicios' => [
                'por_cantidad' => $topServiciosCantidad,
                'por_ingresos' => $topServiciosIngresos,
            ],
            'formas_pago' => [
                'total_cobrado' => $totalCobradoMetodos,
                'cantidad_cobros' => $totalCobrosConfirmados,
                'items' => $formasPagoItems,
                'cuenta_corriente_pendiente' => round((float) ($ctaCtePeriodo->total_saldo ?? 0), 2),
                'cuenta_corriente_ordenes' => (int) ($ctaCtePeriodo->cantidad ?? 0),
            ],
            'comparativa' => $comparativa,
            'evolucion_grafica' => $evolucionGrafica,
            'kpis_rapidos' => [
                'ticket_promedio' => $ticketPromedio,
                'productos_monto' => round($totalProdIngresos, 2),
                'productos_unidades' => round($totalProdUnidades, 2),
                'servicios_monto' => round($totalServIngresos, 2),
                'servicios_unidades' => round($totalServCantidad, 2),
            ],
            'top_clientes' => array_slice($tallerActual['clientes_frecuentes'] ?? [], 0, 3),
        ];
    }

    /**
     * Calcula métricas agregadas del período anterior equivalente y las variaciones porcentuales.
     *
     * @return array{
     *     periodo_anterior: array{desde: string, hasta: string},
     *     ingresos_anterior: float,
     *     utilidad_neta_anterior: float,
     *     ordenes_anterior: int,
     *     variacion_ingresos_pct: ?float,
     *     variacion_utilidad_pct: ?float,
     *     variacion_ordenes_pct: ?float
     * }
     */
    protected function buildPreviousPeriodComparison(
        int $tenantId,
        Carbon $startDateTime,
        Carbon $endDateTime,
        bool $conIva,
        float $ingresosActual,
        float $utilidadNetaActual,
        int $ordenesActual
    ): array {
        $startDay = $startDateTime->copy()->startOfDay();
        $endDay = $endDateTime->copy()->startOfDay();

        if ($startDay->day === 1 && $endDay->isSameDay($startDay->copy()->endOfMonth()->startOfDay())) {
            $prevStart = $startDay->copy()->subMonthNoOverflow()->startOfMonth();
            $prevEnd = $prevStart->copy()->endOfMonth();
        } elseif ($startDay->day === 1 && $startDay->year === $endDay->year && $startDay->month === $endDay->month) {
            $prevStart = $startDay->copy()->subMonthNoOverflow()->startOfMonth();
            $daysDiff = $startDay->diffInDays($endDay);
            $prevEnd = $prevStart->copy()->addDays($daysDiff);
            $prevMonthEnd = $prevStart->copy()->endOfMonth()->startOfDay();
            if ($prevEnd->gt($prevMonthEnd)) {
                $prevEnd = $prevMonthEnd;
            }
        } else {
            $daysCount = $startDay->diffInDays($endDay) + 1;
            $prevEnd = $startDay->copy()->subDay();
            $prevStart = $prevEnd->copy()->subDays($daysCount - 1);
        }

        $prevStartDt = $prevStart->copy()->startOfDay();
        $prevEndDt = $prevEnd->copy()->endOfDay();
        $prevDesdeStr = $prevStart->toDateString();
        $prevHastaStr = $prevEnd->toDateString();

        $ordenesPrev = Orden::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('estado_operativo', EstadoOperativoOrden::Completada->value)
            ->whereBetween('fecha_emision', [$prevStartDt, $prevEndDt])
            ->selectRaw('
                COUNT(id) as cantidad,
                COALESCE(SUM(total_general), 0) as total_con_iva,
                COALESCE(SUM(total_neto_sin_iva), 0) as total_sin_iva,
                COALESCE(SUM(costo_total_historico), 0) as cmv
            ')
            ->first();

        $gastosPrev = GastoOperativo::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('estado', EstadoGastoOperativo::Registrado->value)
            ->whereBetween('fecha_gasto', [$prevDesdeStr, $prevHastaStr])
            ->selectRaw('
                COALESCE(SUM(monto_total), 0) as total_con_iva,
                COALESCE(SUM(monto_neto_sin_iva), 0) as total_sin_iva
            ')
            ->first();

        $sueldosPrev = (float) LiquidacionSalario::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereBetween('fecha_pago', [$prevDesdeStr, $prevHastaStr])
            ->sum('monto');

        $ingresosPrev = round((float) ($conIva ? ($ordenesPrev->total_con_iva ?? 0) : ($ordenesPrev->total_sin_iva ?? 0)), 2);
        $cmvPrev = round((float) ($ordenesPrev->cmv ?? 0), 2);
        $gastosPrevVal = round((float) ($conIva ? ($gastosPrev->total_con_iva ?? 0) : ($gastosPrev->total_sin_iva ?? 0)), 2);
        $utilidadPrev = round($ingresosPrev - $cmvPrev - $gastosPrevVal - $sueldosPrev, 2);
        $ordenesPrevCount = (int) ($ordenesPrev->cantidad ?? 0);

        $calcVariation = static function (float $actual, float $anterior): ?float {
            if (abs($anterior) < 0.01) {
                return null;
            }

            return round((($actual - $anterior) / abs($anterior)) * 100, 1);
        };

        return [
            'periodo_anterior' => [
                'desde' => $prevDesdeStr,
                'hasta' => $prevHastaStr,
            ],
            'ingresos_anterior' => $ingresosPrev,
            'utilidad_neta_anterior' => $utilidadPrev,
            'ordenes_anterior' => $ordenesPrevCount,
            'variacion_ingresos_pct' => $calcVariation($ingresosActual, $ingresosPrev),
            'variacion_utilidad_pct' => $calcVariation($utilidadNetaActual, $utilidadPrev),
            'variacion_ordenes_pct' => $calcVariation((float) $ordenesActual, (float) $ordenesPrevCount),
        ];
    }

    /**
     * Genera la serie de barras diaria (rangos cortos) o mensual (rangos largos como año completo).
     *
     * @param  list<array{fecha: string, ingresos: float, cmv: float, gastos: float, sueldos: float, utilidad_neta: float}>  $tendenciaDiaria
     * @return array{
     *     granularidad: 'dia'|'mes',
     *     items: list<array{fecha: string, label: string, ingresos: float, utilidad_neta: float}>
     * }
     */
    protected function buildChartEvolution(
        int $tenantId,
        Carbon $startDateTime,
        Carbon $endDateTime,
        bool $conIva,
        array $tendenciaDiaria
    ): array {
        $daysDiff = $startDateTime->copy()->startOfDay()->diffInDays($endDateTime->copy()->startOfDay());

        if ($daysDiff <= 45 && ! empty($tendenciaDiaria)) {
            $items = array_map(static function (array $dia): array {
                $dt = Carbon::parse($dia['fecha']);

                return [
                    'fecha' => $dia['fecha'],
                    'label' => $dt->format('d/m'),
                    'ingresos' => round((float) $dia['ingresos'], 2),
                    'utilidad_neta' => round((float) $dia['utilidad_neta'], 2),
                ];
            }, $tendenciaDiaria);

            return [
                'granularidad' => 'dia',
                'items' => $items,
            ];
        }

        // Agrupar por mes para rangos largos (ej. Año Completo)
        $colIngresos = $conIva ? 'total_general' : 'total_neto_sin_iva';
        $ordenes = Orden::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('estado_operativo', EstadoOperativoOrden::Completada->value)
            ->whereBetween('fecha_emision', [$startDateTime, $endDateTime])
            ->get(['fecha_emision', $colIngresos.' as ing_val', 'costo_total_historico']);

        $gastos = GastoOperativo::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('estado', EstadoGastoOperativo::Registrado->value)
            ->whereBetween('fecha_gasto', [$startDateTime->toDateString(), $endDateTime->toDateString()])
            ->get(['fecha_gasto', ($conIva ? 'monto_total' : 'monto_neto_sin_iva').' as gasto_val']);

        $sueldos = LiquidacionSalario::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereBetween('fecha_pago', [$startDateTime->toDateString(), $endDateTime->toDateString()])
            ->get(['fecha_pago', 'monto']);

        $buckets = [];
        $cursor = $startDateTime->copy()->startOfMonth();
        $endMonth = $endDateTime->copy()->startOfMonth();

        while ($cursor->lte($endMonth)) {
            $key = $cursor->format('Y-m');
            $buckets[$key] = [
                'fecha' => $key,
                'label' => ucfirst($cursor->locale('es')->shortMonthName).' '.$cursor->format('y'),
                'ingresos' => 0.0,
                'cmv' => 0.0,
                'gastos' => 0.0,
                'sueldos' => 0.0,
            ];
            $cursor->addMonthNoOverflow();
        }

        foreach ($ordenes as $ord) {
            $key = Carbon::parse($ord->fecha_emision)->format('Y-m');
            if (isset($buckets[$key])) {
                $buckets[$key]['ingresos'] += (float) $ord->ing_val;
                $buckets[$key]['cmv'] += (float) $ord->costo_total_historico;
            }
        }

        foreach ($gastos as $g) {
            $key = Carbon::parse($g->fecha_gasto)->format('Y-m');
            if (isset($buckets[$key])) {
                $buckets[$key]['gastos'] += (float) $g->gasto_val;
            }
        }

        foreach ($sueldos as $s) {
            $key = Carbon::parse($s->fecha_pago)->format('Y-m');
            if (isset($buckets[$key])) {
                $buckets[$key]['sueldos'] += (float) $s->monto;
            }
        }

        $items = array_map(static function (array $b): array {
            $ing = round($b['ingresos'], 2);
            $util = round($b['ingresos'] - $b['cmv'] - $b['gastos'] - $b['sueldos'], 2);

            return [
                'fecha' => $b['fecha'],
                'label' => $b['label'],
                'ingresos' => $ing,
                'utilidad_neta' => $util,
            ];
        }, array_values($buckets));

        return [
            'granularidad' => 'mes',
            'items' => $items,
        ];
    }

    /**
     * Obtiene los KPIs ejecutivos del día con almacenamiento en caché flexible / Redis.
     *
     * @return array<string, mixed>
     */
    public function getDashboardKpis(int $tenantId, bool $forceFresh = false): array
    {
        $today = now()->toDateString();
        $cacheKey = "tenant:{$tenantId}:dashboard:kpis:{$today}";

        if ($forceFresh) {
            $this->invalidateDashboardCache($tenantId);
        }

        $computeClosure = function () use ($tenantId, $today): array {
            $startToday = now()->startOfDay();
            $endToday = now()->endOfDay();

            // Ventas de hoy (Órdenes completadas hoy)
            $ventasHoyData = Orden::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('estado_operativo', EstadoOperativoOrden::Completada->value)
                ->whereBetween('fecha_emision', [$startToday, $endToday])
                ->selectRaw('
                    COUNT(id) as cantidad,
                    COALESCE(SUM(total_general), 0) as total_monto,
                    COALESCE(SUM(costo_total_historico), 0) as total_costo
                ')
                ->first();

            $ventasHoyMonto = round((float) ($ventasHoyData->total_monto ?? 0), 2);
            $ventasHoyCantidad = (int) ($ventasHoyData->cantidad ?? 0);
            $cmvHoy = round((float) ($ventasHoyData->total_costo ?? 0), 2);
            $utilidadBrutaHoy = round($ventasHoyMonto - $cmvHoy, 2);

            // Cobros recaudados hoy en caja
            $cobrosHoyData = Cobro::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('estado', 'confirmado')
                ->whereBetween('fecha_cobro', [$startToday, $endToday])
                ->selectRaw('COUNT(id) as cantidad, COALESCE(SUM(monto_total_cobrado), 0) as total')
                ->first();

            $cobrosHoyMonto = round((float) ($cobrosHoyData->total ?? 0), 2);
            $cobrosHoyCantidad = (int) ($cobrosHoyData->cantidad ?? 0);

            // Vehículos actualmente en bahía / taller en proceso
            $vehiculosEnTaller = Orden::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('origen', OrigenOrden::Taller->value)
                ->where('estado_operativo', EstadoOperativoOrden::EnProceso->value)
                ->count();

            // Total adeudado en cuentas corrientes
            $cuentasPorCobrarTotal = round((float) Orden::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('estado_pago', ['pendiente', 'acumulado_cuenta', 'parcial'])
                ->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada->value)
                ->sum('saldo_pendiente'), 2);

            // Alertas de productos bajo stock
            $productosBajoStockCount = Producto::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('activo', true)
                ->whereColumn('stock_actual', '<=', 'stock_minimo')
                ->count();

            // Últimas órdenes registradas
            $ultimasOrdenes = Orden::withoutGlobalScopes()
                ->with(['cliente:id,nombre_razon_social', 'vehiculo:id,patente,modelo'])
                ->where('tenant_id', $tenantId)
                ->orderByDesc('id')
                ->limit(6)
                ->get()
                ->map(fn (Orden $o) => [
                    'id' => $o->id,
                    'numero_orden' => $o->numero_orden,
                    'cliente_nombre' => $o->cliente?->nombre_razon_social ?? 'Consumidor Final',
                    'vehiculo_info' => $o->vehiculo ? "{$o->vehiculo->patente} - {$o->vehiculo->modelo}" : null,
                    'origen' => $o->origen instanceof OrigenOrden ? $o->origen->value : (string) $o->origen,
                    'estado_operativo' => $o->estado_operativo instanceof EstadoOperativoOrden ? $o->estado_operativo->value : (string) $o->estado_operativo,
                    'estado_pago' => $o->estado_pago ? (is_object($o->estado_pago) ? $o->estado_pago->value : (string) $o->estado_pago) : 'pendiente',
                    'total_general' => (float) $o->total_general,
                    'fecha_emision' => $o->fecha_emision?->format('d/m/Y H:i'),
                ])->values()->all();

            // Top productos con stock crítico
            $alertasBajoStock = Producto::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('activo', true)
                ->whereColumn('stock_actual', '<=', 'stock_minimo')
                ->orderByRaw('(stock_actual - stock_minimo) ASC')
                ->limit(6)
                ->get(['id', 'nombre', 'medida_cubierta', 'stock_actual', 'stock_minimo'])
                ->map(fn (Producto $p) => [
                    'id' => $p->id,
                    'nombre' => $p->nombre,
                    'medida_cubierta' => $p->medida_cubierta,
                    'stock_actual' => (float) $p->stock_actual,
                    'stock_minimo' => (float) $p->stock_minimo,
                    'deficit' => (float) max(0, $p->stock_minimo - $p->stock_actual),
                ])->values()->all();

            // Ventas de los últimos 7 días (para gráfico interactivo)
            $ventasUltimos7Dias = [];
            for ($i = 6; $i >= 0; $i--) {
                $dateObj = now()->subDays($i);
                $dString = $dateObj->toDateString();

                $dayVentas = Orden::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('estado_operativo', EstadoOperativoOrden::Completada->value)
                    ->whereBetween('fecha_emision', [
                        $dateObj->copy()->startOfDay(),
                        $dateObj->copy()->endOfDay(),
                    ])
                    ->selectRaw('COUNT(id) as cantidad, COALESCE(SUM(total_general), 0) as total')
                    ->first();

                $ventasUltimos7Dias[] = [
                    'fecha' => $dString,
                    'dia_semana' => ucfirst($dateObj->locale('es')->shortDayName),
                    'total_monto' => round((float) ($dayVentas->total ?? 0), 2),
                    'cantidad_ordenes' => (int) ($dayVentas->cantidad ?? 0),
                ];
            }

            // Sesión de caja activa del tenant
            $sesionCajaActiva = SesionCaja::withoutGlobalScopes()
                ->with(['caja:id,nombre', 'cajero:id,name'])
                ->where('tenant_id', $tenantId)
                ->where('estado', 'abierta')
                ->latest('id')
                ->first();

            $cajaInfo = null;
            if ($sesionCajaActiva) {
                $cajaInfo = [
                    'id' => $sesionCajaActiva->id,
                    'caja_nombre' => $sesionCajaActiva->caja?->nombre ?? 'Caja Principal',
                    'cajero_nombre' => $sesionCajaActiva->cajero?->name ?? 'Cajero',
                    'fecha_apertura' => $sesionCajaActiva->fecha_apertura?->format('d/m/Y H:i'),
                    'monto_apertura_efectivo' => (float) $sesionCajaActiva->monto_apertura_efectivo,
                    'total_ingresos_efectivo' => (float) $sesionCajaActiva->total_ingresos_efectivo,
                    'saldo_esperado_efectivo' => (float) $sesionCajaActiva->saldo_esperado_efectivo,
                ];
            }

            return [
                'hoy' => $today,
                'ventas_hoy_monto' => $ventasHoyMonto,
                'ventas_hoy_cantidad' => $ventasHoyCantidad,
                'cmv_hoy' => $cmvHoy,
                'utilidad_bruta_hoy' => $utilidadBrutaHoy,
                'cobros_hoy_monto' => $cobrosHoyMonto,
                'cobros_hoy_cantidad' => $cobrosHoyCantidad,
                'vehiculos_en_taller' => $vehiculosEnTaller,
                'cuentas_por_cobrar_total' => $cuentasPorCobrarTotal,
                'productos_bajo_stock_count' => $productosBajoStockCount,
                'ultimas_ordenes' => $ultimasOrdenes,
                'alertas_bajo_stock' => $alertasBajoStock,
                'ventas_ultimos_7_dias' => $ventasUltimos7Dias,
                'sesion_caja_activa' => $cajaInfo,
                'cached_at' => now()->toIso8601String(),
            ];
        };

        if (Cache::supportsTags()) {
            return Cache::tags(["tenant:{$tenantId}:dashboard"])->remember(
                $cacheKey,
                300,
                $computeClosure
            );
        }

        return Cache::remember($cacheKey, 300, $computeClosure);
    }

    /**
     * Invalida la caché del dashboard del tenant tras confirmación transaccional.
     */
    public function invalidateDashboardCache(int $tenantId): void
    {
        $today = now()->toDateString();
        $cacheKey = "tenant:{$tenantId}:dashboard:kpis:{$today}";

        if (Cache::supportsTags()) {
            Cache::tags(["tenant:{$tenantId}:dashboard"])->flush();
        } else {
            Cache::forget($cacheKey);
        }
    }
}
