<?php

namespace App\Http\Controllers;

use App\Actions\Liquidaciones\CalculateEmployeeCommissionAction;
use App\Actions\Liquidaciones\RecordLiquidacionSalarioAction;
use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Enums\TipoLiquidacionSalario;
use App\Http\Requests\Liquidaciones\StoreLiquidacionSalarioRequest;
use App\Models\Empleado;
use App\Models\LiquidacionSalario;
use App\Models\SesionCaja;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LiquidacionSalarioController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $search = $request->string('search')->trim()->toString();
        $empleadoId = $request->filled('empleado_id') ? (int) $request->input('empleado_id') : null;
        $tipo = $request->filled('tipo') ? $request->string('tipo')->toString() : null;
        $metodoPago = $request->filled('metodo_pago') ? $request->string('metodo_pago')->toString() : null;
        $periodoAnio = $request->filled('periodo_anio') ? (int) $request->input('periodo_anio') : (int) Carbon::now()->year;
        $periodoMes = $request->filled('periodo_mes') ? (int) $request->input('periodo_mes') : (int) Carbon::now()->month;

        $query = LiquidacionSalario::query()
            ->where('tenant_id', $tenantId)
            ->with([
                'empleado:id,nombre_completo,documento_ci,cargo,modalidad_pago,salario_base,porcentaje_comision',
                'sesionCaja' => function ($q): void {
                    $q->select('id', 'caja_id', 'estado')->with('caja:id,nombre');
                },
                'creator:id,name',
            ])
            ->when($search !== '', function ($q) use ($search): void {
                $q->whereHas('empleado', function ($emp) use ($search): void {
                    $emp->where('nombre_completo', 'ilike', "%{$search}%")
                        ->orWhere('documento_ci', 'ilike', "%{$search}%");
                });
            })
            ->when($empleadoId !== null, fn ($q) => $q->where('empleado_id', $empleadoId))
            ->when($tipo !== null, fn ($q) => $q->where('tipo', $tipo))
            ->when($metodoPago !== null, fn ($q) => $q->where('metodo_pago', $metodoPago))
            ->when($periodoAnio > 0, fn ($q) => $q->where('periodo_anio', $periodoAnio))
            ->when($periodoMes > 0, fn ($q) => $q->where('periodo_mes', $periodoMes))
            ->orderByDesc('fecha_pago')
            ->orderByDesc('id');

        // Sesión de caja activa
        $sesionActiva = SesionCaja::where('tenant_id', $tenantId)
            ->where('estado', EstadoSesionCaja::Abierta)
            ->where(function ($q) use ($user): void {
                $q->where('cajero_user_id', $user->id)
                    ->orWhereNotNull('id');
            })
            ->with(['caja:id,nombre', 'cajero:id,name'])
            ->first();

        // Empleados disponibles para liquidación
        $empleados = Empleado::where('tenant_id', $tenantId)
            ->where('activo', true)
            ->orderBy('nombre_completo')
            ->get([
                'id',
                'nombre_completo',
                'documento_ci',
                'cargo',
                'modalidad_pago',
                'salario_base',
                'porcentaje_comision',
            ]);

        // KPIs calculados del periodo
        $baseKpisQuery = LiquidacionSalario::query()
            ->where('tenant_id', $tenantId)
            ->when($periodoAnio > 0, fn ($q) => $q->where('periodo_anio', $periodoAnio))
            ->when($periodoMes > 0, fn ($q) => $q->where('periodo_mes', $periodoMes));

        $totalLiquidado = (float) (clone $baseKpisQuery)->sum('monto');
        $totalSueldos = (float) (clone $baseKpisQuery)->where('tipo', TipoLiquidacionSalario::SueldoMensual)->sum('monto');
        $totalAdelantos = (float) (clone $baseKpisQuery)->where('tipo', TipoLiquidacionSalario::Adelanto)->sum('monto');
        $totalComisiones = (float) (clone $baseKpisQuery)->where('tipo', TipoLiquidacionSalario::Comision)->sum('monto');

        $tiposList = array_map(fn (TipoLiquidacionSalario $t) => [
            'value' => $t->value,
            'label' => $t->label(),
        ], TipoLiquidacionSalario::cases());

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

        return Inertia::render('Liquidaciones/Index', [
            'liquidaciones' => $query->paginate(20)->withQueryString(),
            'empleados' => $empleados,
            'sesion_activa' => $sesionActiva,
            'tipos' => $tiposList,
            'metodos_pago' => $metodosList,
            'filters' => [
                'search' => $search,
                'empleado_id' => $empleadoId,
                'tipo' => $tipo,
                'metodo_pago' => $metodoPago,
                'periodo_anio' => $periodoAnio,
                'periodo_mes' => $periodoMes,
            ],
            'stats' => [
                'total_liquidado' => $totalLiquidado,
                'total_sueldos' => $totalSueldos,
                'total_adelantos' => $totalAdelantos,
                'total_comisiones' => $totalComisiones,
            ],
        ]);
    }

    public function store(StoreLiquidacionSalarioRequest $request, RecordLiquidacionSalarioAction $action): RedirectResponse
    {
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     empleado_id: int,
         *     periodo_anio: int,
         *     periodo_mes: int,
         *     tipo: string|TipoLiquidacionSalario,
         *     fecha_pago: string,
         *     monto: float|int|string,
         *     metodo_pago: string|MetodoPago,
         *     sesion_caja_id?: ?int,
         *     pagar_con_caja_chica?: bool,
         *     observaciones?: ?string
         * } $validated */
        $validated = $request->validated();

        try {
            $action->execute($tenantId, $user->id, $validated);

            return redirect()->back()->with('success', 'Pago de liquidación registrado correctamente.');
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function calculateCommissions(Request $request, CalculateEmployeeCommissionAction $action): JsonResponse
    {
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $request->validate([
            'empleado_id' => ['required', 'integer'],
            'periodo_anio' => ['required', 'integer', 'min:2020', 'max:2050'],
            'periodo_mes' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $empleadoId = (int) $request->input('empleado_id');
        $periodoAnio = (int) $request->input('periodo_anio');
        $periodoMes = (int) $request->input('periodo_mes');

        try {
            $result = $action->execute($tenantId, $empleadoId, $periodoAnio, $periodoMes);

            return response()->json($result);
        } catch (DomainException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }
}
