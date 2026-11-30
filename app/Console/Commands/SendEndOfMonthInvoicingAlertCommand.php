<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\EndOfMonthInvoicingReminderService;
use Illuminate\Console\Command;

class SendEndOfMonthInvoicingAlertCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'facturacion:alerta-cierre-mes
                            {--tenant= : ID de la empresa/taller a procesar}
                            {--force : Forzar el envío sin importar si hoy coincide con la fecha de fin de mes}
                            {--test-email= : Enviar a un correo electrónico de prueba específico}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Verifica órdenes acumuladas al final del mes y envía alertas por correo electrónico para su facturación';

    /**
     * Execute the console command.
     */
    public function handle(EndOfMonthInvoicingReminderService $reminderService): int
    {
        $tenantId = $this->option('tenant') ? (int) $this->option('tenant') : null;
        $force = (bool) $this->option('force');
        $testEmail = $this->option('test-email') ? (string) $this->option('test-email') : null;

        $tenantsQuery = Tenant::where('activo', true);
        if ($tenantId !== null) {
            $tenantsQuery->where('id', $tenantId);
        }

        $tenants = $tenantsQuery->get();

        if ($tenants->isEmpty()) {
            $this->warn('No se encontraron empresas activas para procesar.');

            return self::SUCCESS;
        }

        $this->info("Procesando {$tenants->count()} empresa(s) para alertas de fin de mes...");

        $totalEnviados = 0;

        foreach ($tenants as $tenant) {
            $this->line("Empresa: #{$tenant->id} - {$tenant->nombre_comercial}");

            $result = $reminderService->sendEndOfMonthEmail(
                tenant: $tenant,
                date: now(),
                force: $force,
                testEmail: $testEmail
            );

            if ($result['sent']) {
                $recipientsCount = count($result['recipients'] ?? []);
                $ordenesCount = $result['summary']['total_ordenes'] ?? 0;
                $monto = number_format((float) ($result['summary']['total_monto'] ?? 0), 0, ',', '.');

                $this->info("  ✓ Correo enviado con éxito a {$recipientsCount} destinatario(s). Órdenes pendientes: {$ordenesCount} (Gs. {$monto}).");
                $totalEnviados += $recipientsCount;
            } else {
                $reason = $result['reason'] ?? 'desconocida';
                $this->comment("  - Omitido: {$reason}");
            }
        }

        $this->info("Proceso completado. Total de correos despachados: {$totalEnviados}.");

        return self::SUCCESS;
    }
}
