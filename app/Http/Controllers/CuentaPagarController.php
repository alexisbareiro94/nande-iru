<?php

namespace App\Http\Controllers;

use App\Actions\Inventario\RecordPagoProveedorAction;
use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Http\Requests\Proveedores\StorePagoProveedorRequest;
use App\Models\Compra;
use App\Models\PagoProveedor;
use App\Models\Proveedor;
use App\Models\SesionCaja;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CuentaPagarController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $search = $request->string('search')->trim()->toString();
        $soloConSaldo = $request->boolean('con_saldo');
        $soloVencidas = $request->boolean('con_vencidas');

        $today = Carbon::today();

        $query = Proveedor::where('tenant_id', $tenantId)
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('razon_social', 'ilike', "%{$search}%")
                        ->orWhere('ruc', 'ilike', "%{$search}%")
                        ->orWhere('telefono', 'ilike', "%{$search}%");
                });
            })
            ->when($soloConSaldo, fn ($q) => $q->where('saldo_pendiente_cache', '>', 0))
            ->when($soloVencidas, function ($q) use ($today): void {
                $q->whereHas('compras', function ($c) use ($today): void {
                    $c->where('condicion_compra', 'credito')
                        ->where('estado', '!=', 'anulada')
                        ->where('saldo_pendiente', '>', 0)
                        ->whereDate('fecha_vencimiento', '<', $today);
                });
            })
            ->withCount([
                'compras as compras_pendientes_count' => function ($c): void {
                    $c->where('condicion_compra', 'credito')
                        ->where('estado', '!=', 'anulada')
                        ->where('saldo_pendiente', '>', 0);
                },
                'compras as compras_vencidas_count' => function ($c) use ($today): void {
                    $c->where('condicion_compra', 'credito')
                        ->where('estado', '!=', 'anulada')
                        ->where('saldo_pendiente', '>', 0)
                        ->whereDate('fecha_vencimiento', '<', $today);
                },
            ])
            ->orderByDesc('saldo_pendiente_cache')
            ->orderBy('razon_social');

        $proveedores = $query->paginate(15)->withQueryString();

        // Estadísticas agregadas de Cuentas por Pagar
        $baseCreditQuery = Compra::where('tenant_id', $tenantId)
            ->where('condicion_compra', 'credito')
            ->where('estado', '!=', 'anulada')
            ->where('saldo_pendiente', '>', 0);

        $totalDeuda = (float) Proveedor::where('tenant_id', $tenantId)->sum('saldo_pendiente_cache');

        $facturasVencidas = (clone $baseCreditQuery)
            ->whereDate('fecha_vencimiento', '<', $today);

        $facturasVencidasMonto = (float) (clone $facturasVencidas)->sum('saldo_pendiente');
        $facturasVencidasCount = (int) (clone $facturasVencidas)->count();

        $facturasPorVencerMonto = (float) (clone $baseCreditQuery)
            ->whereDate('fecha_vencimiento', '>=', $today)
            ->whereDate('fecha_vencimiento', '<=', $today->copy()->addDays(15))
            ->sum('saldo_pendiente');

        $proveedoresConDeuda = (int) Proveedor::where('tenant_id', $tenantId)
            ->where('saldo_pendiente_cache', '>', 0)
            ->count();

        $inicioMes = Carbon::now()->startOfMonth();
        $totalPagosMes = (float) PagoProveedor::where('tenant_id', $tenantId)
            ->where('estado', 'confirmado')
            ->whereDate('fecha_pago', '>=', $inicioMes)
            ->sum('monto');

        $stats = [
            'total_deuda_acumulada' => $totalDeuda,
            'facturas_vencidas_monto' => $facturasVencidasMonto,
            'facturas_vencidas_count' => $facturasVencidasCount,
            'facturas_por_vencer_monto' => $facturasPorVencerMonto,
            'proveedores_con_deuda' => $proveedoresConDeuda,
            'total_pagos_mes' => $totalPagosMes,
        ];

        return Inertia::render('Proveedores/CuentasPagarIndex', [
            'proveedores' => $proveedores,
            'filters' => [
                'search' => $search,
                'con_saldo' => $soloConSaldo,
                'con_vencidas' => $soloVencidas,
            ],
            'stats' => $stats,
        ]);
    }

    public function show(Proveedor $proveedor, Request $request): Response
    {
        $this->authorizeTenant($proveedor);

        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;
        $today = Carbon::today();

        $proveedor->load('contactos');

        // Facturas a crédito pendientes o parciales
        $comprasPendientesRaw = Compra::where('tenant_id', $tenantId)
            ->where('proveedor_id', $proveedor->id)
            ->where('condicion_compra', 'credito')
            ->where('estado', '!=', 'anulada')
            ->where('saldo_pendiente', '>', 0)
            ->withCount('items')
            ->orderBy('fecha_vencimiento')
            ->orderBy('id')
            ->get();

        $comprasPendientes = $comprasPendientesRaw->map(function (Compra $c) use ($today): array {
            $vencimiento = $c->fecha_vencimiento ? Carbon::parse($c->fecha_vencimiento)->startOfDay() : null;
            $diasDiferencia = $vencimiento ? $today->diffInDays($vencimiento, false) : 0;

            $semaforo = match (true) {
                $vencimiento === null => 'al_dia',
                $diasDiferencia < 0 => 'vencida',
                $diasDiferencia <= 7 => 'por_vencer',
                default => 'al_dia',
            };

            return array_merge($c->toArray(), [
                'dias_diferencia' => $diasDiferencia,
                'semaforo' => $semaforo,
            ]);
        });

        // Historial de pagos emitidos
        $pagos = PagoProveedor::where('tenant_id', $tenantId)
            ->where('proveedor_id', $proveedor->id)
            ->with(['compra:id,nro_factura_compra', 'creator:id,name', 'sesionCaja:id'])
            ->orderByDesc('fecha_pago')
            ->orderByDesc('id')
            ->get();

        // Todas las compras históricas (últimas 50)
        $todasLasCompras = Compra::where('tenant_id', $tenantId)
            ->where('proveedor_id', $proveedor->id)
            ->withCount('items')
            ->orderByDesc('fecha_compra')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        // Sesión activa de caja chica para pagos en efectivo
        $sesionActiva = SesionCaja::where('tenant_id', $tenantId)
            ->where('estado', EstadoSesionCaja::Abierta)
            ->where(function ($q) use ($user): void {
                $q->where('cajero_user_id', $user->id)
                    ->orWhereNotNull('id');
            })
            ->with(['caja:id,nombre', 'cajero:id,name'])
            ->first();

        $saldo = (float) $proveedor->saldo_pendiente_cache;
        $limite = (float) $proveedor->limite_credito;
        $creditoDisponible = $limite > 0 ? max(0.0, $limite - $saldo) : 0.0;
        $porcentajeUso = $limite > 0 ? min(100.0, round(($saldo / $limite) * 100, 1)) : 0.0;

        $facturasVencidasCount = $comprasPendientes->where('semaforo', 'vencida')->count();

        $totalPagadoHistorico = (float) PagoProveedor::where('tenant_id', $tenantId)
            ->where('proveedor_id', $proveedor->id)
            ->where('estado', 'confirmado')
            ->sum('monto');

        return Inertia::render('Proveedores/CuentaPagarShow', [
            'proveedor' => $proveedor,
            'comprasPendientes' => $comprasPendientes,
            'pagos' => $pagos,
            'todasLasCompras' => $todasLasCompras,
            'sesionActiva' => $sesionActiva,
            'metodosPago' => array_map(fn (MetodoPago $m): array => [
                'value' => $m->value,
                'label' => $m->label(),
            ], MetodoPago::cases()),
            'metrics' => [
                'saldo_pendiente' => $saldo,
                'limite_credito' => $limite,
                'credito_disponible' => $creditoDisponible,
                'porcentaje_uso' => $porcentajeUso,
                'facturas_pendientes_count' => $comprasPendientes->count(),
                'facturas_vencidas_count' => $facturasVencidasCount,
                'total_pagado_historico' => $totalPagadoHistorico,
            ],
        ]);
    }

    public function storePago(StorePagoProveedorRequest $request, Proveedor $proveedor, RecordPagoProveedorAction $action): RedirectResponse
    {
        $this->authorizeTenant($proveedor);

        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var array{
         *     compra_id?: ?int,
         *     monto: float|int,
         *     fecha_pago: string,
         *     metodo_pago: string,
         *     numero_recibo?: ?string,
         *     referencia?: ?string,
         *     banco_origen?: ?string,
         *     cuenta_origen?: ?string,
         *     observaciones?: ?string,
         *     pagar_con_caja?: bool,
         *     sesion_caja_id?: ?int
         * } $validated */
        $validated = $request->validated();
        $validated['proveedor_id'] = $proveedor->id;

        try {
            $pago = $action->execute($tenantId, (int) $user->id, $validated);

            return redirect()->back()->with(
                'success',
                'Pago de Gs. '.number_format((float) $pago->monto, 0, ',', '.')." a {$proveedor->razon_social} registrado exitosamente (Comprobante {$pago->numero_recibo})."
            );
        } catch (DomainException $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    protected function authorizeTenant(Proveedor $proveedor): void
    {
        /** @var User|null $user */
        $user = request()->user();
        if ($user === null || (int) $proveedor->tenant_id !== (int) $user->tenant_id) {
            abort(403, 'No tiene permisos para acceder a este proveedor.');
        }
    }
}
