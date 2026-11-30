<?php

namespace App\Http\Controllers;

use App\Models\CatalogoServicio;
use App\Models\Categoria;
use App\Models\Compra;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Services\ProfitReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, ProfitReportService $profitReportService): Response
    {
        $tenantId = (int) $request->user()->tenant_id;
        $forceFresh = $request->boolean('fresh');

        $kpis = $profitReportService->getDashboardKpis($tenantId, $forceFresh);

        return Inertia::render('Dashboard', [
            'kpis' => $kpis,
            'stats' => [
                'categorias' => Categoria::where('tenant_id', $tenantId)->count(),
                'marcas' => Marca::where('tenant_id', $tenantId)->count(),
                'proveedores' => Proveedor::where('tenant_id', $tenantId)->count(),
                'productos' => Producto::where('tenant_id', $tenantId)->count(),
                'bajo_stock' => $kpis['productos_bajo_stock_count'],
                'servicios' => CatalogoServicio::where('tenant_id', $tenantId)->count(),
                'compras' => Compra::where('tenant_id', $tenantId)->count(),
            ],
        ]);
    }

    /**
     * Invalida la caché del dashboard y redirecciona para refrescar los datos.
     */
    public function refreshCache(Request $request, ProfitReportService $profitReportService): RedirectResponse
    {
        $tenantId = (int) $request->user()->tenant_id;
        $profitReportService->invalidateDashboardCache($tenantId);

        return back()->with('success', 'Métricas del Dashboard actualizadas correctamente.');
    }
}
