<?php

namespace App\Mail;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AvisoFacturacionFinDeMesMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array{
     *     current_date: string,
     *     end_of_month: string,
     *     days_in_month: int,
     *     notification_start_date: string,
     *     email_start_date: string,
     *     days_remaining: int,
     *     is_notification_window_active: bool,
     *     is_email_window_active: bool
     * } $window
     * @param array{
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
     * } $summary
     */
    public function __construct(
        public Tenant $tenant,
        public array $window,
        public array $summary
    ) {}

    public function envelope(): Envelope
    {
        $diasRestantes = $this->window['days_remaining'];
        $diasTexto = match ($diasRestantes) {
            0 => '¡Hoy es el último día!',
            1 => '¡Mañana finaliza el mes!',
            default => "Quedan {$diasRestantes} días",
        };

        $nombreEmpresa = $this->tenant->nombre_comercial ?: 'Ñande Irũ';

        return new Envelope(
            subject: "[{$nombreEmpresa}] Aviso de Cierre de Mes: {$this->summary['total_ordenes']} órdenes acumuladas por facturar ({$diasTexto})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.aviso-facturacion-fin-de-mes',
            with: [
                'tenant' => $this->tenant,
                'window' => $this->window,
                'summary' => $this->summary,
                'urlFacturas' => url('/facturas'),
            ],
        );
    }
}
