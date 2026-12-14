<?php

namespace App\Http\Controllers;

use App\Enums\EstadoGastoOperativo;
use App\Enums\EstadoOperativoOrden;
use App\Http\Requests\Reportes\ReporteFilterRequest;
use App\Models\Compra;
use App\Models\GastoOperativo;
use App\Models\Orden;
use App\Services\IvaCalculatorService;
use App\Services\ProfitReportService;
use Carbon\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteController extends Controller
{
    public function __construct(
        protected ProfitReportService $profitReportService,
        protected IvaCalculatorService $ivaCalculatorService
    ) {}

    /**
     * Vista general del centro de reportes ejecutivos: Utilidad Real, Métricas de Taller y Balance de IVA.
     */
    public function index(ReporteFilterRequest $request, ?string $tab = null): Response
    {
        $tenantId = (int) $request->user()->tenant_id;
        $filters = $request->validated();

        $activeTab = $tab ?? $request->query('tab') ?? $filters['tab'] ?? 'utilidad';
        $filters['tab'] = $activeTab;

        $vistaDefault = $tab !== null ? 'completa' : 'resumida';
        $vista = (string) ($filters['vista'] ?? $request->query('vista') ?? $vistaDefault);
        if (! in_array($vista, ['resumida', 'completa'], true)) {
            $vista = $vistaDefault;
        }

        $reporteUtilidad = $this->profitReportService->generateProfitReport($tenantId, $filters);
        $metricasTaller = $this->profitReportService->getWorkshopAnalytics($tenantId, $filters);
        $resumenEjecutivo = $this->profitReportService->getExecutiveSummary(
            $tenantId,
            $filters,
            $reporteUtilidad,
            $metricasTaller
        );

        return Inertia::render('Reportes/Index', [
            'reporte' => $reporteUtilidad,
            'taller' => $metricasTaller,
            'resumenEjecutivo' => $resumenEjecutivo,
            'activeTab' => $activeTab,
            'vista' => $vista,
            'filtros' => [
                'fecha_desde' => $reporteUtilidad['filtros']['fecha_desde'],
                'fecha_hasta' => $reporteUtilidad['filtros']['fecha_hasta'],
                'con_iva' => (bool) $reporteUtilidad['filtros']['con_iva'],
                'tab' => $activeTab,
                'vista' => $vista,
            ],
        ]);
    }

    /**
     * Pestaña específica de Utilidad Real (P&L con/sin IVA).
     */
    public function utilidad(ReporteFilterRequest $request): Response
    {
        return $this->index($request, 'utilidad');
    }

    /**
     * Pestaña específica de Estadísticas de Taller (Ranking de servicios y cubiertas).
     */
    public function taller(ReporteFilterRequest $request): Response
    {
        return $this->index($request, 'taller');
    }

    /**
     * Pestaña específica de Balance Fiscal de IVA (Débito vs Crédito).
     */
    public function iva(ReporteFilterRequest $request): Response
    {
        return $this->index($request, 'iva');
    }

    /**
     * Exportación de ventas a archivo CSV / Excel con codificación UTF-8 BOM.
     */
    public function exportVentas(ReporteFilterRequest $request): StreamedResponse
    {
        $tenantId = (int) $request->user()->tenant_id;
        $filters = $request->validated();

        $fechaDesde = ! empty($filters['fecha_desde'])
            ? (string) $filters['fecha_desde']
            : now()->startOfMonth()->toDateString();

        $fechaHasta = ! empty($filters['fecha_hasta'])
            ? (string) $filters['fecha_hasta']
            : now()->toDateString();

        $filename = "reporte_ventas_{$fechaDesde}_{$fechaHasta}.csv";

        return response()->streamDownload(function () use ($tenantId, $fechaDesde, $fechaHasta): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }

            // UTF-8 BOM para apertura nativa en Microsoft Excel sin problemas de tildes
            fwrite($output, "\xEF\xBB\xBF");

            fputcsv($output, [
                'Fecha',
                'N° Orden',
                'Tipo Origen',
                'Cliente',
                'RUC / CI',
                'Vehículo',
                'Condición',
                'Estado Pago',
                'Gravado 10% (Gs.)',
                'IVA 10% (Gs.)',
                'Gravado 5% (Gs.)',
                'IVA 5% (Gs.)',
                'Exentas (Gs.)',
                'Total General (Gs.)',
                'Costo Mercadería CMV (Gs.)',
                'Margen Bruto (Gs.)',
            ], ';');

            $startDateTime = Carbon::parse($fechaDesde)->startOfDay();
            $endDateTime = Carbon::parse($fechaHasta)->endOfDay();

            Orden::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('estado_operativo', EstadoOperativoOrden::Completada->value)
                ->whereBetween('fecha_emision', [$startDateTime, $endDateTime])
                ->with(['cliente:id,nombre_razon_social,ruc_ci', 'vehiculo:id,patente,modelo'])
                ->orderBy('fecha_emision')
                ->chunk(100, function ($ordenes) use ($output): void {
                    foreach ($ordenes as $orden) {
                        $totalGeneral = (float) $orden->total_general;
                        $costo = (float) $orden->costo_total_historico;
                        $margen = round($totalGeneral - $costo, 2);

                        fputcsv($output, [
                            $orden->fecha_emision ? Carbon::parse($orden->fecha_emision)->format('d/m/Y H:i') : '',
                            $orden->numero_orden,
                            ucfirst(str_replace('_', ' ', $orden->origen?->value ?? (string) $orden->origen)),
                            $orden->cliente?->nombre_razon_social ?? 'Mostrador / Sin cliente',
                            $orden->cliente?->ruc_ci ?? 'S/D',
                            $orden->vehiculo ? "{$orden->vehiculo->patente} - {$orden->vehiculo->modelo}" : 'Mostrador',
                            ucfirst($orden->condicion_venta?->value ?? (string) $orden->condicion_venta),
                            ucfirst(str_replace('_', ' ', $orden->estado_pago?->value ?? (string) $orden->estado_pago)),
                            number_format((float) $orden->total_gravado_10, 0, ',', '.'),
                            number_format((float) $orden->total_iva_10, 0, ',', '.'),
                            number_format((float) $orden->total_gravado_5, 0, ',', '.'),
                            number_format((float) $orden->total_iva_5, 0, ',', '.'),
                            number_format((float) $orden->total_exento, 0, ',', '.'),
                            number_format($totalGeneral, 0, ',', '.'),
                            number_format($costo, 0, ',', '.'),
                            number_format($margen, 0, ',', '.'),
                        ], ';');
                    }
                });

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Exportación de Libro IVA (Ventas, Compras y Balance Fiscal) a archivo CSV / Excel.
     */
    public function exportIva(ReporteFilterRequest $request): StreamedResponse
    {
        $tenantId = (int) $request->user()->tenant_id;
        $filters = $request->validated();

        $fechaDesde = ! empty($filters['fecha_desde'])
            ? (string) $filters['fecha_desde']
            : now()->startOfMonth()->toDateString();

        $fechaHasta = ! empty($filters['fecha_hasta'])
            ? (string) $filters['fecha_hasta']
            : now()->toDateString();

        $fiscal = $this->ivaCalculatorService->calculateFiscalSummary($tenantId, $fechaDesde, $fechaHasta);
        $filename = "libro_iva_{$fechaDesde}_{$fechaHasta}.csv";

        return response()->streamDownload(function () use ($tenantId, $fechaDesde, $fechaHasta, $fiscal): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }

            fwrite($output, "\xEF\xBB\xBF");

            // SECCIÓN 1: LIBRO VENTAS (DÉBITO FISCAL)
            fputcsv($output, ['--- LIBRO VENTAS (DÉBITO FISCAL) ---'], ';');
            fputcsv($output, [
                'Fecha',
                'N° Comprobante',
                'Razón Social / Cliente',
                'RUC / CI',
                'Gravadas 10% (Gs.)',
                'Débito 10% (Gs.)',
                'Gravadas 5% (Gs.)',
                'Débito 5% (Gs.)',
                'Exentas (Gs.)',
                'Total Venta (Gs.)',
            ], ';');

            $startDateTime = Carbon::parse($fechaDesde)->startOfDay();
            $endDateTime = Carbon::parse($fechaHasta)->endOfDay();

            Orden::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('estado_operativo', EstadoOperativoOrden::Completada->value)
                ->whereBetween('fecha_emision', [$startDateTime, $endDateTime])
                ->with(['cliente:id,nombre_razon_social,ruc_ci'])
                ->orderBy('fecha_emision')
                ->chunk(100, function ($ordenes) use ($output): void {
                    foreach ($ordenes as $orden) {
                        fputcsv($output, [
                            $orden->fecha_emision ? Carbon::parse($orden->fecha_emision)->format('d/m/Y') : '',
                            $orden->numero_orden,
                            $orden->cliente?->nombre_razon_social ?? 'Mostrador',
                            $orden->cliente?->ruc_ci ?? 'S/D',
                            number_format((float) $orden->total_gravado_10, 0, ',', '.'),
                            number_format((float) $orden->total_iva_10, 0, ',', '.'),
                            number_format((float) $orden->total_gravado_5, 0, ',', '.'),
                            number_format((float) $orden->total_iva_5, 0, ',', '.'),
                            number_format((float) $orden->total_exento, 0, ',', '.'),
                            number_format((float) $orden->total_general, 0, ',', '.'),
                        ], ';');
                    }
                });

            fputcsv($output, [], ';');

            // SECCIÓN 2: LIBRO COMPRAS Y GASTOS (CRÉDITO FISCAL)
            fputcsv($output, ['--- LIBRO COMPRAS Y GASTOS (CRÉDITO FISCAL) ---'], ';');
            fputcsv($output, [
                'Fecha',
                'Tipo Registro',
                'N° Factura / Comprobante',
                'Proveedor / Beneficiario',
                'RUC',
                'Neto Sin IVA (Gs.)',
                'Crédito Fiscal IVA (Gs.)',
                'Total Egreso (Gs.)',
            ], ';');

            // 2.A: Compras de Mercaderías
            Compra::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('estado', ['registrada', 'recibido'])
                ->whereBetween('fecha_compra', [$startDateTime->toDateString(), $endDateTime->toDateString()])
                ->with(['proveedor:id,razon_social,ruc'])
                ->orderBy('fecha_compra')
                ->chunk(100, function ($compras) use ($output): void {
                    foreach ($compras as $compra) {
                        fputcsv($output, [
                            $compra->fecha_compra ? Carbon::parse($compra->fecha_compra)->format('d/m/Y') : '',
                            'Compra de Mercadería',
                            $compra->nro_factura_compra,
                            $compra->proveedor?->razon_social ?? 'Proveedor General',
                            $compra->proveedor?->ruc ?? 'S/D',
                            number_format((float) $compra->subtotal_neto, 0, ',', '.'),
                            number_format((float) $compra->monto_iva, 0, ',', '.'),
                            number_format((float) $compra->total, 0, ',', '.'),
                        ], ';');
                    }
                });

            // 2.B: Gastos Operativos
            GastoOperativo::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('estado', EstadoGastoOperativo::Registrado->value)
                ->whereBetween('fecha_gasto', [$startDateTime->toDateString(), $endDateTime->toDateString()])
                ->with(['proveedor:id,razon_social,ruc'])
                ->orderBy('fecha_gasto')
                ->chunk(100, function ($gastos) use ($output): void {
                    foreach ($gastos as $gasto) {
                        fputcsv($output, [
                            $gasto->fecha_gasto ? Carbon::parse($gasto->fecha_gasto)->format('d/m/Y') : '',
                            'Gasto Operativo: '.$gasto->descripcion,
                            $gasto->nro_comprobante ?? 'Sin Nro',
                            $gasto->proveedor?->razon_social ?? 'Proveedor Local',
                            $gasto->proveedor?->ruc ?? 'S/D',
                            number_format((float) $gasto->monto_neto_sin_iva, 0, ',', '.'),
                            number_format((float) $gasto->monto_iva_credito, 0, ',', '.'),
                            number_format((float) $gasto->monto_total, 0, ',', '.'),
                        ], ';');
                    }
                });

            fputcsv($output, [], ';');

            // SECCIÓN 3: LIQUIDACIÓN FISCAL DETERMINADA
            fputcsv($output, ['--- LIQUIDACIÓN Y DETERMINACIÓN FISCAL DEL PERÍODO ---'], ';');
            fputcsv($output, ['Concepto', 'Monto (Gs.)'], ';');
            fputcsv($output, ['Débito Fiscal IVA 10% (Ventas)', number_format($fiscal['debito_fiscal']['iva_10'], 0, ',', '.')], ';');
            fputcsv($output, ['Débito Fiscal IVA 5% (Ventas)', number_format($fiscal['debito_fiscal']['iva_5'], 0, ',', '.')], ';');
            fputcsv($output, ['Total Débito Fiscal Generado', number_format($fiscal['debito_fiscal']['total_debito'], 0, ',', '.')], ';');
            fputcsv($output, ['Crédito Fiscal IVA (Compras de Stock)', number_format($fiscal['credito_fiscal']['compras_iva'], 0, ',', '.')], ';');
            fputcsv($output, ['Crédito Fiscal IVA (Gastos Operativos)', number_format($fiscal['credito_fiscal']['gastos_iva'], 0, ',', '.')], ';');
            fputcsv($output, ['Total Crédito Fiscal Deducible', number_format($fiscal['credito_fiscal']['total_credito'], 0, ',', '.')], ';');
            fputcsv($output, ['Saldo Técnico Resultante', number_format($fiscal['saldo_tecnico'], 0, ',', '.')], ';');
            fputcsv($output, ['Posición Fiscal', strtoupper(str_replace('_', ' ', $fiscal['estado_saldo']))], ';');

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
