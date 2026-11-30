<?php

namespace App\Http\Controllers;

use App\Actions\Configuracion\SaveCajaAction;
use App\Actions\Configuracion\SaveTimbradoAction;
use App\Actions\Configuracion\UpdateEmpresaAction;
use App\Enums\EstadoSesionCaja;
use App\Http\Requests\Configuracion\StoreCajaRequest;
use App\Http\Requests\Configuracion\StoreTimbradoRequest;
use App\Http\Requests\Configuracion\UpdateCajaRequest;
use App\Http\Requests\Configuracion\UpdateEmpresaRequest;
use App\Http\Requests\Configuracion\UpdateTimbradoRequest;
use App\Models\Caja;
use App\Models\Tenant;
use App\Models\Timbrado;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConfiguracionController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        /** @var Tenant $tenant */
        $tenant = Tenant::findOrFail($tenantId);

        $timbrados = Timbrado::where('tenant_id', $tenantId)
            ->orderByDesc('activo')
            ->orderByDesc('es_predeterminado')
            ->orderByDesc('vigencia_hasta')
            ->get()
            ->map(fn (Timbrado $t) => [
                'id' => $t->id,
                'numero_timbrado' => $t->numero_timbrado,
                'establecimiento' => $t->establecimiento,
                'punto_expedicion' => $t->punto_expedicion,
                'tipo_documento' => $t->tipo_documento,
                'vigencia_desde' => $t->vigencia_desde->toDateString(),
                'vigencia_hasta' => $t->vigencia_hasta->toDateString(),
                'rango_inicial' => $t->rango_inicial,
                'rango_final' => $t->rango_final,
                'numero_actual' => $t->numero_actual,
                'activo' => $t->activo,
                'es_predeterminado' => $t->es_predeterminado,
                'observaciones' => $t->observaciones,
                'is_vigente' => $t->isVigente(),
                'is_vencido' => $t->isVencido(),
                'is_agotado' => $t->isAgotado(),
                'alerta_vencimiento' => $t->isProximoAVencer(),
                'alerta_agotamiento' => $t->isProximoAgotarse(),
                'dias_para_vencer' => $t->diasParaVencer(),
                'porcentaje_utilizado' => $t->porcentajeUtilizado(),
                'numeros_restantes' => $t->numerosRestantes(),
                'rango_formateado' => $t->rango_formateado,
            ]);

        $cajas = Caja::where('tenant_id', $tenantId)
            ->withCount('sesiones')
            ->with(['sesiones' => function ($q): void {
                $q->where('estado', EstadoSesionCaja::Abierta)
                    ->with('cajero:id,name');
            }])
            ->orderBy('nombre')
            ->get()
            ->map(function (Caja $c) {
                $sesionActiva = $c->sesiones->first();

                return [
                    'id' => $c->id,
                    'nombre' => $c->nombre,
                    'codigo' => $c->codigo,
                    'punto_expedicion_defecto' => $c->punto_expedicion_defecto ?? '001',
                    'descripcion' => $c->descripcion,
                    'activa' => $c->activa,
                    'sesiones_count' => $c->sesiones_count,
                    'sesion_abierta' => $sesionActiva !== null,
                    'cajero_actual' => $sesionActiva?->cajero?->name,
                ];
            });

        $alertas = [];
        foreach ($timbrados as $t) {
            if ($t['activo'] && $t['alerta_vencimiento']) {
                $alertas[] = [
                    'tipo' => 'vencimiento',
                    'mensaje' => "El timbrado N° {$t['numero_timbrado']} ({$t['establecimiento']}-{$t['punto_expedicion']}) vence en {$t['dias_para_vencer']} días ({$t['vigencia_hasta']}). Gestione un nuevo timbrado en la DNIT.",
                ];
            }
            if ($t['activo'] && $t['alerta_agotamiento']) {
                $alertas[] = [
                    'tipo' => 'agotamiento',
                    'mensaje' => "El talonario N° {$t['numero_timbrado']} ha consumido el {$t['porcentaje_utilizado']}% de su numeración (quedan {$t['numeros_restantes']} comprobantes autorizados).",
                ];
            }
        }

        return Inertia::render('Configuracion/Index', [
            'empresa' => [
                'id' => $tenant->id,
                'nombre_comercial' => $tenant->nombre_comercial,
                'razon_social' => $tenant->razon_social,
                'ruc' => $tenant->ruc,
                'telefono' => $tenant->telefono,
                'direccion' => $tenant->direccion,
                'correo_empresa' => $tenant->configuracion['correo_empresa'] ?? '',
                'sitio_web' => $tenant->configuracion['sitio_web'] ?? '',
                'ciudad' => $tenant->configuracion['ciudad'] ?? 'Asunción',
                'departamento' => $tenant->configuracion['departamento'] ?? 'Central',
                'leyenda_legal_factura' => $tenant->configuracion['leyenda_legal_factura'] ?? 'Original: Cliente / Duplicado: Archivo Tributario',
                'dias_alerta_vencimiento_timbrado' => $tenant->configuracion['dias_alerta_vencimiento_timbrado'] ?? 30,
                'porcentaje_alerta_agotamiento_timbrado' => $tenant->configuracion['porcentaje_alerta_agotamiento_timbrado'] ?? 90,
            ],
            'timbrados' => $timbrados,
            'cajas' => $cajas,
            'alertas' => $alertas,
            'stats' => [
                'total_timbrados' => $timbrados->count(),
                'timbrados_activos' => $timbrados->where('activo', true)->count(),
                'timbrados_alerta' => count($alertas),
                'total_cajas' => $cajas->count(),
                'cajas_activas' => $cajas->where('activa', true)->count(),
                'cajas_con_sesion' => $cajas->where('sesion_abierta', true)->count(),
            ],
        ]);
    }

    public function updateEmpresa(UpdateEmpresaRequest $request, UpdateEmpresaAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Tenant $tenant */
        $tenant = Tenant::findOrFail((int) $user->tenant_id);

        $action->execute($tenant, $request->validated());

        return redirect()->back()->with('success', 'Datos del taller y configuración de facturación actualizados exitosamente.');
    }

    public function storeTimbrado(StoreTimbradoRequest $request, SaveTimbradoAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $action->execute($tenantId, $request->validated());

        return redirect()->back()->with('success', 'Talonario de timbrado registrado exitosamente.');
    }

    public function updateTimbrado(UpdateTimbradoRequest $request, Timbrado $timbrado, SaveTimbradoAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $action->execute($tenantId, $request->validated(), $timbrado);

        return redirect()->back()->with('success', 'Talonario de timbrado actualizado exitosamente.');
    }

    public function toggleTimbradoActivo(Request $request, Timbrado $timbrado): RedirectResponse
    {
        $timbrado->update([
            'activo' => ! $timbrado->activo,
        ]);

        $estado = $timbrado->activo ? 'activado' : 'desactivado';

        return redirect()->back()->with('success', "El timbrado N° {$timbrado->numero_timbrado} ha sido {$estado}.");
    }

    public function setTimbradoPredeterminado(Request $request, Timbrado $timbrado): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        Timbrado::where('tenant_id', $tenantId)
            ->where('establecimiento', $timbrado->establecimiento)
            ->where('punto_expedicion', $timbrado->punto_expedicion)
            ->where('tipo_documento', $timbrado->tipo_documento)
            ->update(['es_predeterminado' => false]);

        $timbrado->update([
            'es_predeterminado' => true,
            'activo' => true,
        ]);

        return redirect()->back()->with('success', "El timbrado N° {$timbrado->numero_timbrado} fue establecido como predeterminado para {$timbrado->establecimiento}-{$timbrado->punto_expedicion}.");
    }

    public function storeCaja(StoreCajaRequest $request, SaveCajaAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $action->execute($tenantId, $request->validated());

        return redirect()->back()->with('success', 'Caja física de cobro registrada exitosamente.');
    }

    public function updateCaja(UpdateCajaRequest $request, Caja $caja, SaveCajaAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenantId = (int) $user->tenant_id;

        $action->execute($tenantId, $request->validated(), $caja);

        return redirect()->back()->with('success', 'Caja de cobro actualizada exitosamente.');
    }

    public function toggleCajaActiva(Request $request, Caja $caja): RedirectResponse
    {
        $caja->update([
            'activa' => ! $caja->activa,
        ]);

        $estado = $caja->activa ? 'habilitada' : 'inhabilitada';

        return redirect()->back()->with('success', "La caja '{$caja->nombre}' ha sido {$estado}.");
    }

    public function destroyCaja(Request $request, Caja $caja): RedirectResponse
    {
        try {
            if ($caja->sesiones()->exists()) {
                throw new DomainException("No es posible eliminar la caja '{$caja->nombre}' porque registra sesiones históricas de cobro. Desactívela en su lugar.");
            }

            $caja->delete();

            return redirect()->back()->with('success', "La caja '{$caja->nombre}' ha sido eliminada.");
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
