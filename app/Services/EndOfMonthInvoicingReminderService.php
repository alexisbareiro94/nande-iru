<?php

namespace App\Services;

use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\RolUsuario;
use App\Mail\AvisoFacturacionFinDeMesMail;
use App\Models\Orden;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class EndOfMonthInvoicingReminderService
{
    /**
     * Calcula la ventana de fin de mes y los umbrales para notificaciones y correos.
     *
     * @return array{
     *     current_date: string,
     *     end_of_month: string,
     *     days_in_month: int,
     *     notification_start_date: string,
     *     email_start_date: string,
     *     days_remaining: int,
     *     is_notification_window_active: bool,
     *     is_email_window_active: bool
     * }
     */
    public function getEndOfMonthWindow(
        ?CarbonInterface $date = null,
        int $daysBeforeNotification = 3,
        int $daysBeforeEmail = 1
    ): array {
        $now = $date !== null ? Carbon::parse($date) : Carbon::now();
        $endOfMonth = $now->copy()->endOfMonth()->startOfDay();
        $today = $now->copy()->startOfDay();

        $notificationStartDate = $endOfMonth->copy()->subDays($daysBeforeNotification)->startOfDay();
        $emailStartDate = $endOfMonth->copy()->subDays($daysBeforeEmail)->startOfDay();

        $daysRemaining = (int) $today->diffInDays($endOfMonth, false);

        return [
            'current_date' => $today->toDateString(),
            'end_of_month' => $endOfMonth->toDateString(),
            'days_in_month' => (int) $endOfMonth->day,
            'notification_start_date' => $notificationStartDate->toDateString(),
            'email_start_date' => $emailStartDate->toDateString(),
            'days_remaining' => max(0, $daysRemaining),
            'is_notification_window_active' => $today->gte($notificationStartDate) && $today->lte($endOfMonth),
            'is_email_window_active' => $today->gte($emailStartDate) && $today->lte($endOfMonth),
        ];
    }

    /**
     * Obtiene el resumen de órdenes acumuladas pendientes de facturar para un comercio (tenant).
     *
     * @return array{
     *     total_ordenes: int,
     *     total_monto: float,
     *     ordenes_acumuladas_cuenta: int,
     *     monto_acumulado_cuenta: float,
     *     clientes_afectados_count: int,
     *     top_clientes: list<array{
     *         cliente_id: int,
     *         nombre_razon_social: string,
     *         ruc_ci: string,
     *         ordenes_count: int,
     *         total_monto: float
     *     }>
     * }
     */
    public function getAccumulatedOrdersSummary(int $tenantId): array
    {
        $ordenesPendientes = Orden::where('tenant_id', $tenantId)
            ->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada)
            ->where('estado_facturacion', '!=', EstadoFacturacion::FacturadoTotal)
            ->select([
                'id',
                'tenant_id',
                'numero_orden',
                'cliente_id',
                'cliente_facturacion_id',
                'estado_pago',
                'estado_facturacion',
                'total_general',
                'saldo_pendiente',
                'fecha_emision',
            ])
            ->with([
                'cliente:id,nombre_razon_social,ruc_ci',
                'clienteFacturacion:id,nombre_razon_social,ruc_ci',
            ])
            ->get();

        $totalOrdenes = $ordenesPendientes->count();
        $totalMonto = (float) $ordenesPendientes->sum('total_general');

        $ordenesCuenta = $ordenesPendientes->where('estado_pago', EstadoPagoOrden::AcumuladoCuenta);
        $ordenesAcumuladasCuenta = $ordenesCuenta->count();
        $montoAcumuladoCuenta = (float) $ordenesCuenta->sum('total_general');

        // Agrupar por cliente de facturación efectivo (acumulado o titular de la orden)
        $clientesGrouped = $ordenesPendientes
            ->groupBy(fn (Orden $orden): int => (int) ($orden->cliente_facturacion_id ?? $orden->cliente_id))
            ->map(function ($orders, $clienteId) {
                $primerOrden = $orders->first();
                $primerCliente = $primerOrden?->clienteFacturacion ?? $primerOrden?->cliente;

                return [
                    'cliente_id' => (int) $clienteId,
                    'nombre_razon_social' => $primerCliente?->nombre_razon_social ?? 'Cliente sin nombre',
                    'ruc_ci' => $primerCliente?->ruc_ci ?? 'Sin RUC/CI',
                    'ordenes_count' => $orders->count(),
                    'total_monto' => (float) $orders->sum('total_general'),
                ];
            })
            ->sortByDesc('total_monto')
            ->values();

        return [
            'total_ordenes' => $totalOrdenes,
            'total_monto' => $totalMonto,
            'ordenes_acumuladas_cuenta' => $ordenesAcumuladasCuenta,
            'monto_acumulado_cuenta' => $montoAcumuladoCuenta,
            'clientes_afectados_count' => $clientesGrouped->count(),
            'top_clientes' => $clientesGrouped->take(10)->all(),
        ];
    }

    /**
     * Retorna la estructura de la notificación in-app para compartir vía Inertia.
     * Retorna null si no estamos dentro de la ventana de fin de mes o si no hay órdenes pendientes.
     *
     * @return array<string, mixed>|null
     */
    public function getInAppNotification(int $tenantId, ?CarbonInterface $date = null): ?array
    {
        $tenant = Tenant::find($tenantId);
        $config = $tenant?->configuracion ?? [];

        // Permite desactivar la alerta en la configuración del comercio si se desea
        $alertaActiva = $config['alerta_facturacion_fin_mes_activa'] ?? true;
        if (! $alertaActiva) {
            return null;
        }

        $daysBeforeNotification = (int) ($config['dias_antes_notificacion_facturacion'] ?? 3);
        $daysBeforeEmail = (int) ($config['dias_antes_email_facturacion'] ?? 1);

        $window = $this->getEndOfMonthWindow($date, $daysBeforeNotification, $daysBeforeEmail);

        if (! $window['is_notification_window_active']) {
            return null;
        }

        $cacheKey = "in_app_billing_alert_{$tenantId}_{$window['current_date']}";

        return Cache::remember($cacheKey, now()->addMinutes(5), function () use ($tenantId, $window): ?array {
            $summary = $this->getAccumulatedOrdersSummary($tenantId);

            if ($summary['total_ordenes'] === 0) {
                return null;
            }

            $diasRestantes = $window['days_remaining'];
            $diasTexto = match ($diasRestantes) {
                0 => 'hoy (último día del mes)',
                1 => '1 día (mañana)',
                default => "{$diasRestantes} días",
            };

            $fechaFinFormateada = Carbon::parse($window['end_of_month'])->format('d/m/Y');
            $montoFormateado = number_format($summary['total_monto'], 0, ',', '.');

            $mensaje = "El período fiscal de este mes cierra {$diasTexto} ({$fechaFinFormateada}). Se registran {$summary['total_ordenes']} órdenes acumuladas pendientes de facturación por un total de Gs. {$montoFormateado} distribuidas en {$summary['clientes_afectados_count']} cliente(s).";

            return [
                'activo' => true,
                'dias_restantes' => $diasRestantes,
                'dias_texto' => $diasTexto,
                'fecha_fin_mes' => $fechaFinFormateada,
                'ordenes_count' => $summary['total_ordenes'],
                'total_monto' => $summary['total_monto'],
                'clientes_count' => $summary['clientes_afectados_count'],
                'ordenes_cuenta_corriente' => $summary['ordenes_acumuladas_cuenta'],
                'monto_cuenta_corriente' => $summary['monto_acumulado_cuenta'],
                'titulo' => "Cierre de Mes: {$summary['total_ordenes']} órdenes acumuladas por facturar",
                'mensaje' => $mensaje,
                'top_clientes' => $summary['top_clientes'],
                'url' => route('facturas.index'),
            ];
        });
    }

    /**
     * Envía el correo electrónico de alerta de fin de mes a administradores y cajeros.
     *
     * @return array{
     *     sent: bool,
     *     reason?: string,
     *     recipients?: list<string>,
     *     summary?: array<string, mixed>,
     *     window?: array<string, mixed>
     * }
     */
    public function sendEndOfMonthEmail(
        Tenant $tenant,
        ?CarbonInterface $date = null,
        bool $force = false,
        ?string $testEmail = null
    ): array {
        $config = $tenant->configuracion ?? [];
        $alertaActiva = $config['alerta_facturacion_fin_mes_activa'] ?? true;

        if (! $alertaActiva && ! $force) {
            return [
                'sent' => false,
                'reason' => 'alerta_desactivada_en_configuracion',
            ];
        }

        $daysBeforeNotification = (int) ($config['dias_antes_notificacion_facturacion'] ?? 3);
        $daysBeforeEmail = (int) ($config['dias_antes_email_facturacion'] ?? 1);

        $window = $this->getEndOfMonthWindow($date, $daysBeforeNotification, $daysBeforeEmail);

        if (! $window['is_email_window_active'] && ! $force) {
            return [
                'sent' => false,
                'reason' => 'fuera_de_ventana_de_email',
                'window' => $window,
            ];
        }

        $summary = $this->getAccumulatedOrdersSummary($tenant->id);

        if ($summary['total_ordenes'] === 0 && ! $force) {
            return [
                'sent' => false,
                'reason' => 'sin_ordenes_pendientes',
                'summary' => $summary,
            ];
        }

        // Obtener destinatarios
        $recipients = [];
        if (! empty($testEmail)) {
            $recipients[] = strtolower(trim($testEmail));
        } else {
            // Usuarios con rol de administración y caja
            $userEmails = User::where('tenant_id', $tenant->id)
                ->where('activo', true)
                ->whereIn('rol', [RolUsuario::Admin, RolUsuario::Cajero])
                ->pluck('email')
                ->filter()
                ->map(fn ($e) => strtolower(trim((string) $e)))
                ->all();

            $recipients = array_merge($recipients, $userEmails);

            // Correo general de la empresa si está configurado
            if (! empty($config['correo_empresa'])) {
                $recipients[] = strtolower(trim((string) $config['correo_empresa']));
            }

            // Correo específico de notificaciones de facturación si existe
            if (! empty($config['correo_notificacion_facturacion'])) {
                $recipients[] = strtolower(trim((string) $config['correo_notificacion_facturacion']));
            }
        }

        $recipients = array_values(array_unique(array_filter($recipients, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false)));

        if (empty($recipients)) {
            return [
                'sent' => false,
                'reason' => 'sin_destinatarios_validos',
                'summary' => $summary,
            ];
        }

        foreach ($recipients as $recipient) {
            try {
                Mail::to($recipient)->send(new AvisoFacturacionFinDeMesMail(
                    tenant: $tenant,
                    window: $window,
                    summary: $summary
                ));
            } catch (\Throwable $e) {
                Log::error("Error enviando email de fin de mes a {$recipient}: {$e->getMessage()}", [
                    'tenant_id' => $tenant->id,
                    'exception' => $e,
                ]);
            }
        }

        // Registrar en cache que el correo fue enviado hoy para evitar envíos duplicados en ejecuciones repetidas
        $cacheSentKey = "fin_mes_facturacion_email_sent_{$tenant->id}_{$window['current_date']}";
        Cache::put($cacheSentKey, [
            'sent_at' => now()->toIso8601String(),
            'recipients' => $recipients,
            'total_ordenes' => $summary['total_ordenes'],
        ], now()->addDays(2));

        return [
            'sent' => true,
            'recipients' => $recipients,
            'summary' => $summary,
            'window' => $window,
        ];
    }

    /**
     * Limpia la cache de la alerta in-app para un comercio (por ejemplo al consolidar una factura).
     */
    public function clearCache(int $tenantId): void
    {
        $today = Carbon::now()->toDateString();
        Cache::forget("in_app_billing_alert_{$tenantId}_{$today}");
    }
}
