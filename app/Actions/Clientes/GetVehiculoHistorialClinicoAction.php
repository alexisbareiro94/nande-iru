<?php

namespace App\Actions\Clientes;

use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\TipoItem;
use App\Models\ArchivoAdjunto;
use App\Models\Orden;
use App\Models\Vehiculo;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

class GetVehiculoHistorialClinicoAction
{
    /**
     * Obtiene y procesa la ficha clínica integral del vehículo, incluyendo métricas,
     * línea de tiempo de servicios, mecánicos asignados, repuestos/cubiertas instaladas,
     * galería de fotos históricas y estimación de mantenimiento preventivo proyectado.
     *
     * @return array{
     *     vehiculo: Vehiculo,
     *     metricas: array{
     *         total_visitas: int,
     *         total_ordenes_activas: int,
     *         inversion_total: float,
     *         total_cubiertas_instaladas: float,
     *         total_servicios_ejecutados: float,
     *         primera_visita: ?string,
     *         ultima_visita: ?string,
     *         ultimo_kilometraje: ?int,
     *         kilometraje_actual_estimado: int,
     *         promedio_km_mensual: int,
     *         total_fotos: int
     *     },
     *     mantenimiento_preventivo: array{
     *         estado: string,
     *         color: string,
     *         titulo: string,
     *         mensaje: string,
     *         proximo_km: ?int,
     *         proxima_fecha: ?string,
     *         km_restantes: ?int,
     *         dias_restantes: ?int,
     *         es_calculado_automatico: bool,
     *         km_mensual_estimado: int,
     *         km_diario_estimado: float,
     *         servicios_sugeridos: list<string>,
     *         whatsapp_mensaje: string,
     *         whatsapp_url: ?string
     *     },
     *     timeline: list<array<string, mixed>>,
     *     repuestos_cubiertas: list<array<string, mixed>>,
     *     servicios_resumen: list<array<string, mixed>>,
     *     galeria_fotos: list<array<string, mixed>>,
     *     tecnicos: list<array<string, mixed>>
     * }
     */
    public function execute(Vehiculo $vehiculo): array
    {
        $vehiculo->loadMissing(['cliente', 'mecanico', 'marca']);

        /** @var Collection<int, Orden> $ordenes */
        $ordenes = Orden::query()
            ->where('vehiculo_id', $vehiculo->id)
            ->with([
                'ordenTrabajo.tecnicoPrincipal',
                'ordenTrabajo.archivos.creator',
                'archivos.creator',
                'items.producto.marca',
                'items.servicio',
                'items.tecnicoEjecutor',
                'vendedor',
                'creator',
            ])
            ->orderByDesc('fecha_emision')
            ->orderByDesc('id')
            ->get();

        $ordenesActivas = $ordenes->filter(fn (Orden $o) => $o->estado_operativo !== EstadoOperativoOrden::Anulada);

        // 1. Procesar Timeline de Servicios
        $timeline = [];
        $galeriaFotos = [];
        $repuestosMap = [];
        $serviciosMap = [];
        $tecnicosMap = [];
        $totalCubiertasInstaladas = 0.0;
        $totalServiciosEjecutados = 0.0;

        foreach ($ordenes as $orden) {
            $ot = $orden->ordenTrabajo;
            $itemsData = [];

            foreach ($orden->items as $item) {
                $esProducto = $item->tipo_item === TipoItem::Producto;
                $producto = $item->producto;
                $servicio = $item->servicio;
                $tecnicoEjecutor = $item->tecnicoEjecutor;

                $nombreItem = $item->descripcion_historica;
                if (empty($nombreItem)) {
                    $nombreItem = $esProducto ? ($producto?->nombre ?? 'Producto') : ($servicio?->nombre ?? 'Servicio');
                }

                $itemsData[] = [
                    'id' => $item->id,
                    'tipo_item' => $item->tipo_item instanceof TipoItem ? $item->tipo_item->value : (string) $item->tipo_item,
                    'nombre' => $nombreItem,
                    'sku' => $producto?->codigo_sku,
                    'medida_cubierta' => $producto?->medida_cubierta,
                    'marca' => $producto?->marca?->nombre,
                    'cantidad' => (float) $item->cantidad,
                    'precio_unitario' => (float) $item->precio_final_unitario,
                    'subtotal' => (float) $item->subtotal_bruto,
                    'tecnico' => $tecnicoEjecutor ? [
                        'id' => $tecnicoEjecutor->id,
                        'nombre' => $tecnicoEjecutor->nombre_completo,
                        'cargo' => $tecnicoEjecutor->cargo,
                    ] : null,
                ];

                // Acumuladores de repuestos/cubiertas y servicios (solo órdenes no anuladas)
                if ($orden->estado_operativo !== EstadoOperativoOrden::Anulada) {
                    if ($esProducto && $producto !== null) {
                        $pId = $producto->id;
                        $esCubierta = ! empty($producto->medida_cubierta)
                            || str_contains(mb_strtolower($producto->nombre), 'cubierta')
                            || str_contains(mb_strtolower($producto->nombre), 'neumatico')
                            || str_contains(mb_strtolower($producto->nombre), 'neumático');

                        if ($esCubierta) {
                            $totalCubiertasInstaladas += (float) $item->cantidad;
                        }

                        if (! isset($repuestosMap[$pId])) {
                            $repuestosMap[$pId] = [
                                'producto_id' => $pId,
                                'nombre' => $producto->nombre,
                                'codigo_sku' => $producto->codigo_sku,
                                'marca' => $producto->marca?->nombre,
                                'medida_cubierta' => $producto->medida_cubierta,
                                'es_cubierta' => $esCubierta,
                                'cantidad_total' => 0.0,
                                'total_invertido' => 0.0,
                                'veces_instalado' => 0,
                                'ultima_fecha' => $orden->fecha_emision?->format('d/m/Y') ?? $orden->created_at?->format('d/m/Y'),
                                'ultima_orden' => $orden->numero_orden,
                                'ultima_orden_id' => $orden->id,
                            ];
                        }

                        $repuestosMap[$pId]['cantidad_total'] += (float) $item->cantidad;
                        $repuestosMap[$pId]['total_invertido'] += (float) $item->subtotal_bruto;
                        $repuestosMap[$pId]['veces_instalado']++;
                    } elseif (! $esProducto && $servicio !== null) {
                        $sId = $servicio->id;
                        $totalServiciosEjecutados += (float) $item->cantidad;

                        if (! isset($serviciosMap[$sId])) {
                            $serviciosMap[$sId] = [
                                'servicio_id' => $sId,
                                'nombre' => $servicio->nombre,
                                'codigo' => $servicio->codigo,
                                'veces_realizado' => 0.0,
                                'total_invertido' => 0.0,
                                'ultima_fecha' => $orden->fecha_emision?->format('d/m/Y') ?? $orden->created_at?->format('d/m/Y'),
                                'ultima_orden' => $orden->numero_orden,
                                'ultima_orden_id' => $orden->id,
                                'ultimo_tecnico' => $tecnicoEjecutor?->nombre_completo,
                            ];
                        }

                        $serviciosMap[$sId]['veces_realizado'] += (float) $item->cantidad;
                        $serviciosMap[$sId]['total_invertido'] += (float) $item->subtotal_bruto;
                    }

                    // Registrar técnicos ejecutores
                    if ($tecnicoEjecutor !== null) {
                        $tId = $tecnicoEjecutor->id;
                        if (! isset($tecnicosMap[$tId])) {
                            $tecnicosMap[$tId] = [
                                'id' => $tId,
                                'nombre' => $tecnicoEjecutor->nombre_completo,
                                'cargo' => $tecnicoEjecutor->cargo,
                                'veces_intervino' => 0,
                                'ultimo_servicio' => $orden->fecha_emision?->format('d/m/Y') ?? $orden->created_at?->format('d/m/Y'),
                            ];
                        }
                        $tecnicosMap[$tId]['veces_intervino']++;
                    }
                }
            }

            // Registrar técnico principal de la orden de trabajo
            if ($ot?->tecnicoPrincipal !== null && $orden->estado_operativo !== EstadoOperativoOrden::Anulada) {
                $tp = $ot->tecnicoPrincipal;
                $tId = $tp->id;
                if (! isset($tecnicosMap[$tId])) {
                    $tecnicosMap[$tId] = [
                        'id' => $tId,
                        'nombre' => $tp->nombre_completo,
                        'cargo' => $tp->cargo,
                        'veces_intervino' => 0,
                        'ultimo_servicio' => $orden->fecha_emision?->format('d/m/Y') ?? $orden->created_at?->format('d/m/Y'),
                    ];
                }
                $tecnicosMap[$tId]['veces_intervino']++;
            }

            // Recolectar fotos de la orden de trabajo
            $fotosOrden = [];
            $archivosOT = $ot ? $ot->archivos : collect();
            $archivosGenerales = $orden->archivos ?? collect();
            $todosArchivos = $archivosOT->concat($archivosGenerales)->unique('id');

            /** @var ArchivoAdjunto $archivo */
            foreach ($todosArchivos as $archivo) {
                $fotoItem = [
                    'id' => $archivo->id,
                    'url' => $archivo->url,
                    'nombre' => $archivo->nombre_original,
                    'categoria' => $archivo->categoria_archivo,
                    'fecha' => $archivo->created_at?->format('d/m/Y H:i'),
                    'fecha_raw' => $archivo->created_at?->toIso8601String(),
                    'creado_por' => $archivo->creator?->name ?? 'Usuario del Sistema',
                    'orden_id' => $orden->id,
                    'numero_orden' => $orden->numero_orden,
                ];
                $fotosOrden[] = $fotoItem;
                $galeriaFotos[] = $fotoItem;
            }

            $timeline[] = [
                'id' => $orden->id,
                'numero_orden' => $orden->numero_orden,
                'fecha_emision' => $orden->fecha_emision?->format('d/m/Y H:i') ?? $orden->created_at?->format('d/m/Y H:i'),
                'fecha_emision_raw' => $orden->fecha_emision?->toIso8601String() ?? $orden->created_at?->toIso8601String(),
                'estado_operativo' => $orden->estado_operativo instanceof EstadoOperativoOrden ? $orden->estado_operativo->value : (string) $orden->estado_operativo,
                'estado_pago' => $orden->estado_pago instanceof EstadoPagoOrden ? $orden->estado_pago->value : (string) $orden->estado_pago,
                'total_general' => (float) $orden->total_general,
                'observaciones' => $orden->observaciones,
                'diagnostico_ingreso' => $ot?->diagnostico_ingreso,
                'trabajo_realizado' => $ot?->trabajo_realizado,
                'kilometraje_ingreso' => $ot?->kilometraje_ingreso,
                'proximo_servicio_km' => $ot?->proximo_servicio_km,
                'proximo_servicio_fecha' => $ot?->proximo_servicio_fecha?->format('Y-m-d'),
                'valores_alineacion' => $ot?->valores_alineacion,
                'tecnico_principal' => $ot?->tecnicoPrincipal ? [
                    'id' => $ot->tecnicoPrincipal->id,
                    'nombre' => $ot->tecnicoPrincipal->nombre_completo,
                    'cargo' => $ot->tecnicoPrincipal->cargo,
                ] : null,
                'items' => $itemsData,
                'fotos' => $fotosOrden,
                'total_items' => count($itemsData),
            ];
        }

        // Ordenar repuestos priorizando cubiertas y mayor cantidad instalada
        usort($repuestosMap, function (array $a, array $b): int {
            if ($a['es_cubierta'] !== $b['es_cubierta']) {
                return $a['es_cubierta'] ? -1 : 1;
            }

            return $b['cantidad_total'] <=> $a['cantidad_total'];
        });

        // Ordenar servicios por frecuencia
        usort($serviciosMap, fn (array $a, array $b) => $b['veces_realizado'] <=> $a['veces_realizado']);

        // Ordenar técnicos por intervenciones
        usort($tecnicosMap, fn (array $a, array $b) => $b['veces_intervino'] <=> $a['veces_intervino']);

        // 2. Cálculo de Odometría, Tasa de Uso y Mantenimiento Preventivo
        $ordenesConKm = $ordenesActivas->filter(fn (Orden $o) => ! empty($o->ordenTrabajo?->kilometraje_ingreso))
            ->sortBy(fn (Orden $o) => $o->fecha_emision ?? $o->created_at);

        $ultimoKmRegistrado = $ordenesConKm->last()?->ordenTrabajo?->kilometraje_ingreso;
        $kmActual = max((int) ($vehiculo->kilometraje_actual ?? 0), (int) ($ultimoKmRegistrado ?? 0));

        $kmDiarioEstimado = 40.0;
        $kmMensualEstimado = 1200;
        $kmEstimadoHoy = $kmActual;

        if ($ordenesConKm->count() >= 2) {
            /** @var Orden $primera */
            $primera = $ordenesConKm->first();
            /** @var Orden $ultima */
            $ultima = $ordenesConKm->last();

            $kmInicial = (int) $primera->ordenTrabajo?->kilometraje_ingreso;
            $kmFinal = (int) $ultima->ordenTrabajo?->kilometraje_ingreso;

            $fechaInicial = Carbon::parse($primera->fecha_emision ?? $primera->created_at);
            $fechaFinal = Carbon::parse($ultima->fecha_emision ?? $ultima->created_at);

            $dias = $fechaInicial->diffInDays($fechaFinal);

            if ($dias > 0 && $kmFinal > $kmInicial) {
                $kmDiario = ($kmFinal - $kmInicial) / $dias;
                if ($kmDiario > 0.5) {
                    $kmDiarioEstimado = round($kmDiario, 1);
                    $kmMensualEstimado = (int) round($kmDiario * 30);

                    $diasDesdeUltimaVisita = $fechaFinal->diffInDays(now());
                    $kmEstimadoHoy = (int) round($kmFinal + ($kmDiario * $diasDesdeUltimaVisita));
                }
            }
        }

        // Determinar próximo mantenimiento preventivo (rotación de cubiertas + alineación + balanceo)
        /** @var Orden|null $ultimaOrden */
        $ultimaOrden = $ordenesActivas->first();
        $ultimaOT = $ultimaOrden?->ordenTrabajo;

        $proximoKm = $ultimaOT?->proximo_servicio_km;
        $proximaFecha = $ultimaOT?->proximo_servicio_fecha ? Carbon::parse($ultimaOT->proximo_servicio_fecha) : null;
        $esCalculadoAutomatico = false;

        // Si no se definió en pista, aplicar regla automotriz de fabricante (+10.000 km o 6 meses desde el último servicio)
        if ($proximoKm === null) {
            $esCalculadoAutomatico = true;
            $baseKm = $ultimoKmRegistrado ?? $kmActual;
            $proximoKm = $baseKm > 0 ? $baseKm + 10000 : 10000;
        }

        if ($proximaFecha === null) {
            $baseFecha = $ultimaOrden ? Carbon::parse($ultimaOrden->fecha_emision ?? $ultimaOrden->created_at) : now();
            $proximaFecha = $baseFecha->copy()->addMonths(6);
        }

        $kmRestantes = $proximoKm !== null ? ($proximoKm - $kmEstimadoHoy) : null;
        $diasRestantes = $proximaFecha !== null ? (int) round(now()->diffInDays($proximaFecha, false)) : null;

        if ($ordenesActivas->isEmpty()) {
            $estado = 'sin_historial';
            $color = 'gray';
            $titulo = 'Sin visitas de taller registradas';
            $mensaje = 'Este vehículo fue dado de alta pero aún no cuenta con servicios realizados en pista.';
        } elseif (($kmRestantes !== null && $kmRestantes <= 0) || ($diasRestantes !== null && $diasRestantes <= 0)) {
            $estado = 'vencido';
            $color = 'red';
            $titulo = 'Mantenimiento Preventivo Vencido';
            $excesoKm = abs((int) $kmRestantes);
            $mensaje = "El vehículo superó el kilometraje o fecha límite de inspección por {$excesoKm} km. Se recomienda rotación urgente de neumáticos y control de alineación 3D.";
        } elseif (($kmRestantes !== null && $kmRestantes <= 1000) || ($diasRestantes !== null && $diasRestantes <= 20)) {
            $estado = 'proximo';
            $color = 'amber';
            $titulo = 'Mantenimiento Próximo a Vencer';
            $kmRestantesFmt = number_format(max(0, (int) $kmRestantes), 0, ',', '.');
            $mensaje = "Restan aproximadamente {$kmRestantesFmt} km o ".max(0, (int) $diasRestantes).' días para la rotación y alineación recomendada.';
        } else {
            $estado = 'al_dia';
            $color = 'emerald';
            $titulo = 'Mantenimiento Preventivo al Día';
            $kmRestantesFmt = number_format((int) $kmRestantes, 0, ',', '.');
            $mensaje = 'El rodado se encuentra al día. Próximo control estimado a los '.number_format($proximoKm, 0, ',', '.')." km (restan {$kmRestantesFmt} km).";
        }

        $serviciosSugeridos = [
            'Rotación cruzada de neumáticos y balanceo computarizado de 4 ruedas.',
            'Alineación 3D del eje delantero y verificación de convergencia/camber.',
            'Inspección del tren delantero: bujes de parrilla, rótulas, extremos y fuelles.',
            'Calibración y comprobación de presión en frío (incluyendo auxilio).',
        ];

        // 3. Generación de Mensaje para WhatsApp
        $nombreCliente = $vehiculo->cliente?->nombre_razon_social ?: 'Estimado/a cliente';
        $marcaNombre = $vehiculo->marca?->nombre ?? '';
        $datosRodado = trim("{$marcaNombre} {$vehiculo->modelo} [{$vehiculo->patente}]");
        $proximoKmFmt = number_format($proximoKm, 0, ',', '.');
        $fechaFmt = $proximaFecha?->format('d/m/Y');

        $whatsappMensaje = "Hola {$nombreCliente}, le saludamos de *Ñande Irũ Centro Automotriz y Taller* 🚗💨.\n\n"
            ."Le recordamos que su vehículo *{$datosRodado}* tiene programado su próximo *mantenimiento preventivo* (rotación de neumáticos, alineación 3D y balanceo) al alcanzar los *{$proximoKmFmt} km* (o antes del {$fechaFmt}).\n\n"
            .'La rotación periódica previene el desgaste irregular de la cubierta y asegura mayor adherencia en pista. ¿Desea que le agendemos un turno de atención?';

        $telefonoCliente = preg_replace('/[^0-9]/', '', (string) ($vehiculo->cliente?->telefono ?? ''));
        if (! empty($telefonoCliente) && ! str_starts_with($telefonoCliente, '595')) {
            if (str_starts_with($telefonoCliente, '0')) {
                $telefonoCliente = '595'.substr($telefonoCliente, 1);
            }
        }

        $whatsappUrl = ! empty($telefonoCliente)
            ? 'https://wa.me/'.$telefonoCliente.'?text='.rawurlencode($whatsappMensaje)
            : null;

        // 4. Métricas Resumen
        $primeraVisita = $ordenesActivas->last();
        $ultimaVisita = $ordenesActivas->first();

        $metricas = [
            'total_visitas' => $ordenes->count(),
            'total_ordenes_activas' => $ordenesActivas->count(),
            'inversion_total' => (float) $ordenesActivas->sum('total_general'),
            'total_cubiertas_instaladas' => $totalCubiertasInstaladas,
            'total_servicios_ejecutados' => $totalServiciosEjecutados,
            'primera_visita' => $primeraVisita ? ($primeraVisita->fecha_emision?->format('d/m/Y') ?? $primeraVisita->created_at?->format('d/m/Y')) : null,
            'ultima_visita' => $ultimaVisita ? ($ultimaVisita->fecha_emision?->format('d/m/Y') ?? $ultimaVisita->created_at?->format('d/m/Y')) : null,
            'ultimo_kilometraje' => $ultimoKmRegistrado,
            'kilometraje_actual_estimado' => $kmEstimadoHoy,
            'promedio_km_mensual' => $kmMensualEstimado,
            'total_fotos' => count($galeriaFotos),
        ];

        return [
            'vehiculo' => $vehiculo,
            'metricas' => $metricas,
            'mantenimiento_preventivo' => [
                'estado' => $estado,
                'color' => $color,
                'titulo' => $titulo,
                'mensaje' => $mensaje,
                'proximo_km' => $proximoKm,
                'proxima_fecha' => $proximaFecha?->format('Y-m-d'),
                'km_restantes' => $kmRestantes,
                'dias_restantes' => $diasRestantes,
                'es_calculado_automatico' => $esCalculadoAutomatico,
                'km_mensual_estimado' => $kmMensualEstimado,
                'km_diario_estimado' => $kmDiarioEstimado,
                'servicios_sugeridos' => $serviciosSugeridos,
                'whatsapp_mensaje' => $whatsappMensaje,
                'whatsapp_url' => $whatsappUrl,
            ],
            'timeline' => $timeline,
            'repuestos_cubiertas' => array_values($repuestosMap),
            'servicios_resumen' => array_values($serviciosMap),
            'galeria_fotos' => $galeriaFotos,
            'tecnicos' => array_values($tecnicosMap),
        ];
    }
}
