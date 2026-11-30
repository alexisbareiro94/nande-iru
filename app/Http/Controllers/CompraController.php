<?php

namespace App\Http\Controllers;

use App\Actions\Inventario\CancelStockPurchaseAction;
use App\Actions\Inventario\RecordStockPurchaseAction;
use App\Http\Requests\Inventario\CancelCompraRequest;
use App\Http\Requests\Inventario\StoreCompraRequest;
use App\Models\Compra;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CompraController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $proveedorId = $request->filled('proveedor_id') ? (int) $request->input('proveedor_id') : null;
        $estado = $request->filled('estado') ? $request->string('estado')->toString() : null;
        $fechaDesde = $request->filled('fecha_desde') ? $request->string('fecha_desde')->toString() : null;
        $fechaHasta = $request->filled('fecha_hasta') ? $request->string('fecha_hasta')->toString() : null;

        $query = Compra::query()
            ->with(['proveedor', 'creator', 'anulador'])
            ->withCount('items')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('nro_factura_compra', 'ilike', "%{$search}%")
                        ->orWhereHas('proveedor', function ($pQuery) use ($search): void {
                            $pQuery->where('razon_social', 'ilike', "%{$search}%")
                                ->orWhere('ruc', 'ilike', "%{$search}%");
                        });
                });
            })
            ->when($proveedorId !== null, fn ($q) => $q->where('proveedor_id', $proveedorId))
            ->when($estado !== null, fn ($q) => $q->where('estado', $estado))
            ->when($fechaDesde !== null, fn ($q) => $q->whereDate('fecha_compra', '>=', $fechaDesde))
            ->when($fechaHasta !== null, fn ($q) => $q->whereDate('fecha_compra', '<=', $fechaHasta))
            ->orderByDesc('fecha_compra')
            ->orderByDesc('id');

        return Inertia::render('Inventario/Compras/Index', [
            'compras' => $query->paginate(15)->withQueryString(),
            'proveedores' => Proveedor::orderBy('razon_social')->get(['id', 'razon_social']),
            'filters' => [
                'search' => $search,
                'proveedor_id' => $proveedorId,
                'estado' => $estado,
                'fecha_desde' => $fechaDesde,
                'fecha_hasta' => $fechaHasta,
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Inventario/Compras/Create', [
            'proveedores' => Proveedor::orderBy('razon_social')->get(['id', 'razon_social', 'ruc']),
            'productos' => Producto::where('activo', true)
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'codigo_sku', 'medida_cubierta', 'costo_unitario_actual', 'stock_actual']),
        ]);
    }

    public function store(StoreCompraRequest $request, RecordStockPurchaseAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var int $tenantId */
        $tenantId = $user->tenant_id;

        /** @var array{
         *     proveedor_id: int<0, max>,
         *     nro_factura_compra: string,
         *     fecha_compra: string,
         *     condicion_compra?: string,
         *     items: list<array{
         *         producto_id: int<0, max>,
         *         cantidad: float|int,
         *         costo_unitario_compra: float|int,
         *         tasa_iva?: int
         *     }>
         * } $validated */
        $validated = $request->validated();

        try {
            $compra = $action->execute($tenantId, (int) $user->id, $validated);

            return redirect()->route('compras.show', $compra)
                ->with('success', "Compra con Factura {$compra->nro_factura_compra} registrada exitosamente y stock actualizado.");
        } catch (DomainException $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    public function show(Compra $compra): Response
    {
        $this->authorizeTenant($compra);

        $compra->load(['proveedor', 'creator', 'anulador', 'items.producto']);

        return Inertia::render('Inventario/Compras/Show', [
            'compra' => $compra,
        ]);
    }

    public function cancel(CancelCompraRequest $request, Compra $compra, CancelStockPurchaseAction $action): RedirectResponse
    {
        $this->authorizeTenant($compra);

        /** @var User $user */
        $user = $request->user();
        /** @var int $tenantId */
        $tenantId = $user->tenant_id;

        try {
            $motivo = $request->validated('motivo');
            $action->execute($tenantId, (int) $user->id, $compra, $motivo);

            return redirect()->route('compras.show', $compra)
                ->with('success', "Factura de compra {$compra->nro_factura_compra} anulada exitosamente y stock revertido en el Kardex.");
        } catch (DomainException $e) {
            return redirect()->back()
                ->with('error', $e->getMessage());
        }
    }

    protected function authorizeTenant(Compra $compra): void
    {
        /** @var User|null $user */
        $user = request()->user();
        if ($user === null || (int) $compra->tenant_id !== (int) $user->tenant_id) {
            abort(403, 'No tiene permisos para acceder a esta factura de compra.');
        }
    }
}
