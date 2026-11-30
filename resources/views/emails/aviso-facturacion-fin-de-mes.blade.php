<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aviso de Cierre de Mes - Facturación Pendiente</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            background-color: #F5F5F5;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            color: #1A1A1A;
            line-height: 1.5;
        }
        .container {
            max-width: 620px;
            margin: 24px auto;
            background-color: #FFFFFF;
            border-radius: 16px;
            overflow: hidden;
            border: 1px solid #E5E5E5;
        }
        .header {
            background-color: #221BE7;
            padding: 28px 32px;
            text-align: center;
            color: #FFFFFF;
        }
        .header h1 {
            margin: 0 0 6px 0;
            font-size: 22px;
            font-weight: 800;
            letter-spacing: -0.5px;
        }
        .header p {
            margin: 0;
            font-size: 13px;
            opacity: 0.9;
        }
        .badge {
            display: inline-block;
            background-color: rgba(255, 255, 255, 0.2);
            padding: 4px 12px;
            border-radius: 9999px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 12px;
        }
        .content {
            padding: 32px;
        }
        .alert-box {
            background-color: #FFFBEB;
            border: 1px solid #FCD34D;
            border-left: 4px solid #F59E0B;
            padding: 16px;
            border-radius: 10px;
            margin-bottom: 24px;
        }
        .alert-title {
            color: #92400E;
            font-size: 14px;
            font-weight: 700;
            margin: 0 0 4px 0;
        }
        .alert-desc {
            color: #78350F;
            font-size: 13px;
            margin: 0;
        }
        .metrics-grid {
            width: 100%;
            margin-bottom: 24px;
            border-collapse: separate;
            border-spacing: 8px;
        }
        .metric-card {
            background-color: #F8F9FA;
            border: 1px solid #E5E5E5;
            border-radius: 12px;
            padding: 14px;
            text-align: center;
        }
        .metric-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            color: #757575;
            margin-bottom: 4px;
        }
        .metric-value {
            font-size: 18px;
            font-weight: 800;
            color: #221BE7;
        }
        .metric-sub {
            font-size: 10px;
            color: #757575;
            margin-top: 2px;
        }
        .section-title {
            font-size: 14px;
            font-weight: 700;
            color: #1A1A1A;
            margin: 20px 0 10px 0;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .clients-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
            margin-bottom: 24px;
        }
        .clients-table th {
            background-color: #F5F5F5;
            color: #757575;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 10px;
            padding: 10px 12px;
            text-align: left;
            border-bottom: 1px solid #E5E5E5;
        }
        .clients-table td {
            padding: 10px 12px;
            border-bottom: 1px solid #E5E5E5;
        }
        .btn-wrapper {
            text-align: center;
            margin: 28px 0 12px 0;
        }
        .btn-primary {
            display: inline-block;
            background-color: #221BE7;
            color: #FFFFFF !important;
            text-decoration: none;
            padding: 14px 28px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 700;
            letter-spacing: -0.2px;
            box-shadow: 0 2px 4px rgba(34, 27, 231, 0.2);
        }
        .footer {
            background-color: #F5F5F5;
            padding: 20px 32px;
            text-align: center;
            font-size: 11px;
            color: #757575;
            border-top: 1px solid #E5E5E5;
        }
        .footer p {
            margin: 4px 0;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <span class="badge">Aviso de Fin de Mes</span>
            <h1>{{ $tenant->nombre_comercial ?: 'Ñande Irũ Centro Automotriz' }}</h1>
            <p>RUC: {{ $tenant->ruc ?: 'Sin RUC' }} &bull; Período Fiscal en Cierre</p>
        </div>

        <!-- Body -->
        <div class="content">
            <!-- Alert Callout -->
            <div class="alert-box">
                <div class="alert-title">
                    @if($window['days_remaining'] === 0)
                        ¡Hoy es el último día del mes ({{ \Carbon\Carbon::parse($window['end_of_month'])->format('d/m/Y') }})!
                    @elseif($window['days_remaining'] === 1)
                        ¡Mañana cierra el período mensual ({{ \Carbon\Carbon::parse($window['end_of_month'])->format('d/m/Y') }})!
                    @else
                        Cierre de mes en {{ $window['days_remaining'] }} días ({{ \Carbon\Carbon::parse($window['end_of_month'])->format('d/m/Y') }})
                    @endif
                </div>
                <div class="alert-desc">
                    Se detectaron <strong>{{ $summary['total_ordenes'] }} órdenes de trabajo acumuladas</strong> pendientes de emisión de factura legal. Se recomienda consolidar y facturar estos comprobantes antes del cierre del mes.
                </div>
            </div>

            <!-- Metrics Summary Grid -->
            <table class="metrics-grid">
                <tr>
                    <td class="metric-card" style="width: 50%;">
                        <div class="metric-label">Órdenes a Facturar</div>
                        <div class="metric-value">{{ $summary['total_ordenes'] }}</div>
                        <div class="metric-sub">{{ $summary['ordenes_acumuladas_cuenta'] }} en cuenta corriente</div>
                    </td>
                    <td class="metric-card" style="width: 50%;">
                        <div class="metric-label">Monto Total Acumulado</div>
                        <div class="metric-value" style="color: #10B981;">Gs. {{ number_format($summary['total_monto'], 0, ',', '.') }}</div>
                        <div class="metric-sub">{{ $summary['clientes_afectados_count'] }} cliente(s) registrados</div>
                    </td>
                </tr>
            </table>

            <!-- Clients Breakdown -->
            @if(!empty($summary['top_clientes']))
                <div class="section-title">Clientes con Órdenes Acumuladas</div>
                <table class="clients-table">
                    <thead>
                        <tr>
                            <th>Cliente / Razón Social</th>
                            <th>RUC / CI</th>
                            <th style="text-align: center;">Órdenes</th>
                            <th style="text-align: right;">Total Acumulado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($summary['top_clientes'] as $cli)
                            <tr>
                                <td><strong>{{ $cli['nombre_razon_social'] }}</strong></td>
                                <td>{{ $cli['ruc_ci'] }}</td>
                                <td style="text-align: center;">{{ $cli['ordenes_count'] }}</td>
                                <td style="text-align: right; font-weight: 700; color: #1A1A1A;">
                                    Gs. {{ number_format($cli['total_monto'], 0, ',', '.') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <!-- Call to Action -->
            <div class="btn-wrapper">
                <a href="{{ $urlFacturas }}" class="btn-primary" target="_blank">
                    Ingresar a Facturar Órdenes Acumuladas &rarr;
                </a>
            </div>
            <p style="text-align: center; font-size: 11px; color: #757575; margin-top: 8px;">
                Podrá seleccionar cada cliente y generar la factura legal consolidada en pocos clics.
            </p>
        </div>

        <!-- Footer -->
        <div class="footer">
            <p><strong>{{ $tenant->razon_social ?: $tenant->nombre_comercial }}</strong></p>
            @if(!empty($tenant->direccion))
                <p>{{ $tenant->direccion }}</p>
            @endif
            @if(!empty($tenant->telefono))
                <p>Tel: {{ $tenant->telefono }}</p>
            @endif
            <p style="margin-top: 10px; color: #A3A3A3; font-size: 10px;">
                Este correo fue generado automáticamente por el sistema Ñande Irũ para control de facturación y tributación.
            </p>
        </div>
    </div>
</body>
</html>
