<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditoriaController extends Controller
{
    /**
     * Display a listing of the audit log entries for the tenant.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $evento = $request->string('evento')->trim()->toString();
        $auditableType = $request->string('auditable_type')->trim()->toString();
        $userId = $request->filled('user_id') ? (int) $request->input('user_id') : null;
        $fechaDesde = $request->string('fecha_desde')->trim()->toString();
        $fechaHasta = $request->string('fecha_hasta')->trim()->toString();
        $search = $request->string('search')->trim()->toString();

        $query = Auditoria::query()
            ->where('tenant_id', $tenantId)
            ->with(['user:id,name,email,rol']);

        if ($evento !== '') {
            $query->where('evento', $evento);
        }

        if ($auditableType !== '') {
            // Permitir búsqueda por nombre corto (ej. "Orden") o FQCN (ej. "App\Models\Orden")
            if (! str_contains($auditableType, '\\')) {
                $query->where('auditable_type', 'like', "%{$auditableType}");
            } else {
                $query->where('auditable_type', $auditableType);
            }
        }

        if ($userId !== null && $userId > 0) {
            $query->where('user_id', $userId);
        }

        if ($fechaDesde !== '') {
            $query->whereDate('created_at', '>=', Carbon::parse($fechaDesde)->toDateString());
        }

        if ($fechaHasta !== '') {
            $query->whereDate('created_at', '<=', Carbon::parse($fechaHasta)->toDateString());
        }

        if ($search !== '') {
            $query->where(function ($sub) use ($search): void {
                $sub->where('ip_address', 'ilike', "%{$search}%")
                    ->orWhere('auditable_id', 'like', "%{$search}%")
                    ->orWhere('user_agent', 'ilike', "%{$search}%")
                    ->orWhereHas('user', function ($u) use ($search): void {
                        $u->where('name', 'ilike', "%{$search}%")
                            ->orWhere('email', 'ilike', "%{$search}%");
                    });
            });
        }

        $auditorias = $query->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $usuarios = User::where('tenant_id', $tenantId)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $eventos = ['creacion', 'actualizacion', 'anulacion', 'eliminacion'];

        $modelos = [
            ['label' => 'Órdenes de Trabajo', 'value' => 'Orden'],
            ['label' => 'Facturas', 'value' => 'Factura'],
            ['label' => 'Cobros de Caja', 'value' => 'Cobro'],
            ['label' => 'Sesiones de Caja', 'value' => 'SesionCaja'],
            ['label' => 'Productos', 'value' => 'Producto'],
            ['label' => 'Compras', 'value' => 'Compra'],
            ['label' => 'Gastos Operativos', 'value' => 'GastoOperativo'],
            ['label' => 'Liquidaciones de Sueldo', 'value' => 'LiquidacionSalario'],
            ['label' => 'Clientes', 'value' => 'Cliente'],
            ['label' => 'Vehículos', 'value' => 'Vehiculo'],
            ['label' => 'Servicios de Catálogo', 'value' => 'CatalogoServicio'],
            ['label' => 'Empleados', 'value' => 'Empleado'],
        ];

        return Inertia::render('Auditoria/Index', [
            'auditorias' => $auditorias,
            'usuarios' => $usuarios,
            'eventos' => $eventos,
            'modelos' => $modelos,
            'filtros' => [
                'evento' => $evento,
                'auditable_type' => $auditableType,
                'user_id' => $userId,
                'fecha_desde' => $fechaDesde,
                'fecha_hasta' => $fechaHasta,
                'search' => $search,
            ],
        ]);
    }
}
