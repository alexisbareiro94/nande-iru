<?php

namespace App\Http\Controllers;

use App\Actions\Inventario\AdjustStockAction;
use App\Enums\TipoMovimientoStock;
use App\Http\Requests\Inventario\AdjustStockRequest;
use App\Models\MovimientoStock;
use App\Models\Producto;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KardexController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $productoId = $request->filled('producto_id') ? (int) $request->input('producto_id') : null;
        $tipo = $request->filled('tipo') ? $request->string('tipo')->toString() : null;
        $fechaDesde = $request->filled('fecha_desde') ? $request->string('fecha_desde')->toString() : null;
        $fechaHasta = $request->filled('fecha_hasta') ? $request->string('fecha_hasta')->toString() : null;

        $query = MovimientoStock::query()
            ->with(['producto', 'creator'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('motivo', 'ilike', "%{$search}%")
                        ->orWhereHas('producto', function ($pQuery) use ($search): void {
                            $pQuery->where('nombre', 'ilike', "%{$search}%")
                                ->orWhere('codigo_sku', 'ilike', "%{$search}%")
                                ->orWhere('medida_cubierta', 'ilike', "%{$search}%");
                        });
                });
            })
            ->when($productoId !== null, fn ($q) => $q->where('producto_id', $productoId))
            ->when($tipo !== null, fn ($q) => $q->where('tipo', $tipo))
            ->when($fechaDesde !== null, fn ($q) => $q->whereDate('created_at', '>=', $fechaDesde))
            ->when($fechaHasta !== null, fn ($q) => $q->whereDate('created_at', '<=', $fechaHasta))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $tipos = array_map(fn (TipoMovimientoStock $case): array => [
            'value' => $case->value,
            'label' => $case->label(),
            'es_entrada' => $case->esEntrada(),
        ], TipoMovimientoStock::cases());

        return Inertia::render('Inventario/Kardex/Index', [
            'movimientos' => $query->paginate(20)->withQueryString(),
            'productos' => Producto::orderBy('nombre')->get(['id', 'nombre', 'codigo_sku', 'stock_actual']),
            'tipos' => $tipos,
            'filters' => [
                'search' => $search,
                'producto_id' => $productoId,
                'tipo' => $tipo,
                'fecha_desde' => $fechaDesde,
                'fecha_hasta' => $fechaHasta,
            ],
        ]);
    }

    public function adjust(AdjustStockRequest $request, AdjustStockAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var int $tenantId */
        $tenantId = $user->tenant_id;

        /** @var array{
         *     producto_id: int,
         *     tipo: string,
         *     cantidad: float|int,
         *     motivo: string
         * } $validated */
        $validated = $request->validated();

        try {
            $action->execute($tenantId, (int) $user->id, $validated);

            return redirect()->back()->with('success', 'Ajuste de inventario aplicado y registrado en el kardex correctamente.');
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
