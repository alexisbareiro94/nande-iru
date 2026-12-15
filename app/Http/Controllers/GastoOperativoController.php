<?php

namespace App\Http\Controllers;

use App\Actions\Gastos\CancelGastoOperativoAction;
use App\Actions\Gastos\RecordGastoOperativoAction;
use App\Enums\EstadoGastoOperativo;
use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Enums\TasaIva;
use App\Http\Requests\Gastos\StoreGastoOperativoRequest;
use App\Models\CategoriaGasto;
use App\Models\GastoOperativo;
use App\Models\Proveedor;
use App\Models\SesionCaja;
use App\Support\SearchNormalizer;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GastoOperativoController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $search = $request->string('search')->trim()->toString();
        $categoriaId = $request->filled('categoria_gasto_id') ? (int) $request->input('categoria_gasto_id') : null;
        $proveedorId = $request->filled('proveedor_id') ? (int) $request->input('proveedor_id') : null;
        $estado = $request->filled('estado') ? $request->string('estado')->toString() : null;
        $metodoPago = $request->filled('metodo_pago') ? $request->string('metodo_pago')->toString() : null;
        $fechaDesde = $request->filled('fecha_desde') ? $request->string('fecha_desde')->toString() : Carbon::now()->startOfMonth()->format('Y-m-d');
        $fechaHasta = $request->filled('fecha_hasta') ? $request->string('fecha_hasta')->toString() : Carbon::now()->endOfMonth()->format('Y-m-d');

        $query = GastoOperativo::query()
            ->where('tenant_id', $tenantId)
            ->with([
                'categoria:id,nombre,es_fijo',
                'proveedor:id,razon_social,ruc',
                'sesionCaja' => function ($q): void {
                    $q->select('id', 'caja_id', 'estado')->with('caja:id,nombre');
                },
                'creator:id,name',
            ])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    SearchNormalizer::whereLike($sub, ['descripcion', 'nro_comprobante'], $search);
                    $sub->orWhereHas('proveedor', function ($p) use ($search): void {
                        SearchNormalizer::whereLike($p, 'razon_social', $search);
                    });
                });
            })
            ->when($categoriaId !== null, fn ($q) => $q->where('categoria_gasto_id', $categoriaId))
            ->when($proveedorId !== null, fn ($q) => $q->where('proveedor_id', $proveedorId))
            ->when($estado !== null, fn ($q) => $q->where('estado', $estado))
            ->when($metodoPago !== null, fn ($q) => $q->where('metodo_pago', $metodoPago))
            ->when($fechaDesde !== '', fn ($q) => $q->whereDate('fecha_gasto', '>=', $fechaDesde))
            ->when($fechaHasta !== '', fn ($q) => $q->whereDate('fecha_gasto', '<=', $fechaHasta))
            ->orderByDesc('fecha_gasto')
            ->orderByDesc('id');

        // Sesión de caja activa del usuario o del tenant para pagos en efectivo
        $sesionActiva = SesionCaja::where('tenant_id', $tenantId)
            ->where('estado', EstadoSesionCaja::Abierta)
            ->where(function ($q) use ($user): void {
                $q->where('cajero_user_id', $user->id)
                    ->orWhereNotNull('id');
            })
            ->with(['caja:id,nombre', 'cajero:id,name'])
            ->first();

        // Categorías y Proveedores para selectores
        $categorias = CategoriaGasto::where('tenant_id', $tenantId)
            ->withCount('gastos')
            ->orderBy('nombre')
            ->get();

        $proveedores = Proveedor::where('tenant_id', $tenantId)
            ->orderBy('razon_social')
            ->get(['id', 'razon_social', 'ruc']);

        // KPIs calculados del periodo filtrado (solo gastos registrados/activos)
        $baseKpisQuery = GastoOperativo::query()
            ->where('tenant_id', $tenantId)
            ->where('estado', EstadoGastoOperativo::Registrado)
            ->when($fechaDesde !== '', fn ($q) => $q->whereDate('fecha_gasto', '>=', $fechaDesde))
            ->when($fechaHasta !== '', fn ($q) => $q->whereDate('fecha_gasto', '<=', $fechaHasta));

        $totalGastos = (float) (clone $baseKpisQuery)->sum('monto_total');
        $totalIvaCredito = (float) (clone $baseKpisQuery)->sum('monto_iva_credito');
        $totalNetoSinIva = (float) (clone $baseKpisQuery)->sum('monto_neto_sin_iva');
        $gastosCajaChica = (float) (clone $baseKpisQuery)->whereNotNull('sesion_caja_id')->sum('monto_total');

        $metodosList = array_map(fn (MetodoPago $m) => [
            'value' => $m->value,
            'label' => match ($m) {
                MetodoPago::Efectivo => 'Efectivo',
                MetodoPago::Transferencia => 'Transferencia Bancaria',
                MetodoPago::PosDebito => 'POS Débito',
                MetodoPago::PosCredito => 'POS Crédito',
                MetodoPago::Qr => 'Cobro / Pago QR',
                MetodoPago::Cheque => 'Cheque',
                MetodoPago::Mixto => 'Mixto',
            },
        ], MetodoPago::cases());

        $tasasList = array_map(fn (TasaIva $t) => [
            'value' => $t->value,
            'label' => $t->label(),
        ], TasaIva::cases());

        return Inertia::render('Gastos/Index', [
            'gastos' => $query->paginate(20)->withQueryString(),
            'categorias' => $categorias,
            'proveedores' => $proveedores,
            'sesion_activa' => $sesionActiva,
            'metodos_pago' => $metodosList,
            'tasas_iva' => $tasasList,
            'filters' => [
                'search' => $search,
                'categoria_gasto_id' => $categoriaId,
                'proveedor_id' => $proveedorId,
                'estado' => $estado,
                'metodo_pago' => $metodoPago,
                'fecha_desde' => $fechaDesde,
                'fecha_hasta' => $fechaHasta,
            ],
            'stats' => [
                'total_gastos' => $totalGastos,
                'total_iva_credito' => $totalIvaCredito,
                'total_neto_sin_iva' => $totalNetoSinIva,
                'gastos_caja_chica' => $gastosCajaChica,
            ],
        ]);
    }

    public function store(StoreGastoOperativoRequest $request, RecordGastoOperativoAction $action): RedirectResponse
    {
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     categoria_gasto_id: int,
         *     proveedor_id?: ?int,
         *     sesion_caja_id?: ?int,
         *     fecha_gasto: string,
         *     nro_comprobante?: ?string,
         *     descripcion: string,
         *     tasa_iva?: int|TasaIva,
         *     monto_total: float|int|string,
         *     metodo_pago: string|MetodoPago,
         *     pagar_con_caja_chica?: bool
         * } $validated */
        $validated = $request->validated();

        try {
            $action->execute($tenantId, $user->id, $validated);

            return redirect()->back()->with('success', 'Gasto operativo registrado exitosamente.');
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function anular(GastoOperativo $gasto, CancelGastoOperativoAction $action, Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        try {
            $action->execute($tenantId, $user->id, $gasto);

            return redirect()->back()->with('success', 'Gasto operativo anulado correctamente.');
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
