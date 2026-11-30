<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppIcon from '../components/ui/AppIcon.vue';
import AppLayout from '../layouts/AppLayout.vue';

const page = usePage();
const alertaFinDeMes = computed(() => page.props.alertaFinDeMes as any);


interface OrdenReciente {
    id: number;
    numero_orden: string;
    cliente_nombre: string;
    vehiculo_info: string | null;
    origen: string;
    estado_operativo: string;
    estado_pago: string;
    total_general: number;
    fecha_emision: string;
}

interface AlertaBajoStock {
    id: number;
    nombre: string;
    medida_cubierta: string | null;
    stock_actual: number;
    stock_minimo: number;
    deficit: number;
}

interface DiaVenta {
    fecha: string;
    dia_semana: string;
    total_monto: number;
    cantidad_ordenes: number;
}

interface SesionCajaActiva {
    id: number;
    caja_nombre: string;
    cajero_nombre: string;
    fecha_apertura: string;
    monto_apertura_efectivo: number;
    total_ingresos_efectivo: number;
    saldo_esperado_efectivo: number;
}

const props = defineProps<{
    kpis: {
        hoy: string;
        ventas_hoy_monto: number;
        ventas_hoy_cantidad: number;
        cmv_hoy: number;
        utilidad_bruta_hoy: number;
        cobros_hoy_monto: number;
        cobros_hoy_cantidad: number;
        vehiculos_en_taller: number;
        cuentas_por_cobrar_total: number;
        productos_bajo_stock_count: number;
        ultimas_ordenes: OrdenReciente[];
        alertas_bajo_stock: AlertaBajoStock[];
        ventas_ultimos_7_dias: DiaVenta[];
        sesion_caja_activa: SesionCajaActiva | null;
        cached_at: string;
    };
    stats: {
        categorias: number;
        marcas: number;
        proveedores: number;
        productos: number;
        bajo_stock: number;
        servicios: number;
        compras: number;
    };
}>();

const formatMoney = (val: number): string => {
    return 'Gs. ' + new Intl.NumberFormat('es-PY').format(Math.round(val || 0));
};

const maxVentaSemana = computed(() => {
    const montos = props.kpis.ventas_ultimos_7_dias.map(d => d.total_monto);
    return Math.max(...montos, 1);
});

const totalSemana = computed(() => {
    return props.kpis.ventas_ultimos_7_dias.reduce((acc, d) => acc + d.total_monto, 0);
});

const refreshing = computed(() => false);

const refreshCache = () => {
    router.post('/dashboard/refresh-cache', {}, {
        preserveScroll: true,
    });
};

const estadoPagoColor = (estado: string) => {
    switch (estado) {
        case 'pagado':
            return 'bg-emerald-100 text-emerald-800 border-emerald-200';
        case 'acumulado_cuenta':
            return 'bg-amber-100 text-amber-800 border-amber-200';
        case 'parcial':
            return 'bg-blue-100 text-blue-800 border-blue-200';
        default:
            return 'bg-neutral-100 text-neutral-800 border-neutral-200';
    }
};

const estadoPagoLabel = (estado: string) => {
    switch (estado) {
        case 'pagado':
            return 'Pagado';
        case 'acumulado_cuenta':
            return 'Acumulado Cta.';
        case 'parcial':
            return 'Pago Parcial';
        default:
            return 'Pendiente';
    }
};
</script>

<template>
    <AppLayout title="Dashboard">
        <div class="space-y-8">
            <!-- Header Ejecutivo -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 md:p-8 flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center rounded-lg bg-[#221BE7]/10 px-2.5 py-1 text-xs font-semibold text-[#221BE7]">
                            Panel Ejecutivo en Tiempo Real
                        </span>
                        <span class="text-xs text-[#757575]">
                            Fecha: {{ kpis.hoy }}
                        </span>
                    </div>
                    <h2 class="text-2xl font-bold text-[#1A1A1A] mt-2 tracking-tight">
                        Dashboard Operativo y Financiero
                    </h2>
                    <p class="text-sm text-[#757575] mt-1 max-w-2xl">
                        Métricas de pista en taller, cobros diarios en caja, alertas de reposición de cubiertas y utilidad neta real.
                    </p>
                </div>
                <div class="flex items-center gap-3 w-full md:w-auto">
                    <button
                        type="button"
                        @click="refreshCache"
                        class="flex-1 md:flex-initial inline-flex items-center justify-center gap-2 rounded-xl border border-[#E5E5E5] bg-white px-4 py-2.5 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                        title="Recalcular métricas y vaciar caché de Redis"
                    >
                        <AppIcon name="refresh-cw" class-name="h-4 w-4 text-[#757575]" />
                        <span>Actualizar KPIs</span>
                    </button>
                    <Link
                        href="/reportes"
                        class="flex-1 md:flex-initial inline-flex items-center justify-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-semibold text-white hover:bg-[#1b15ba] transition-colors"
                    >
                        <AppIcon name="bar-chart" class-name="h-4 w-4" />
                        <span>Ver Reportes de Utilidad</span>
                    </Link>
                </div>
            </div>

            <!-- Alerta Prioritaria: Fin de Mes y Órdenes Pendientes de Facturación -->
            <div
                v-if="alertaFinDeMes?.activo"
                class="rounded-2xl border-2 border-amber-300 bg-gradient-to-r from-amber-50 to-orange-50 p-5 shadow-xs"
            >
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div class="flex items-start gap-3.5">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-500 text-white font-extrabold text-base shadow-xs">
                            !
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <h3 class="text-sm font-bold text-amber-950">
                                    Aviso de Cierre de Mes ({{ alertaFinDeMes.fecha_fin_mes }}) &bull; Quedan {{ alertaFinDeMes.dias_texto }}
                                </h3>
                                <span class="rounded-full bg-amber-200 px-2 py-0.5 text-[10px] font-bold text-amber-900">
                                    Acción Requerida
                                </span>
                            </div>
                            <p class="text-xs text-amber-900 mt-1 max-w-2xl leading-relaxed">
                                {{ alertaFinDeMes.mensaje }}
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2.5 shrink-0 ml-auto md:ml-0">
                        <Link
                            href="/facturas"
                            class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-bold text-white shadow-xs hover:bg-[#1a14b8] transition"
                        >
                            <span>Ir a Facturar Órdenes</span>
                            <AppIcon name="chevron-right" class-name="h-4 w-4" />
                        </Link>
                    </div>
                </div>
            </div>

            <!-- KPIs Principales del Día (Cuadrícula 4 tarjetas) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">

                <!-- 1. Ventas de Hoy -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                Ventas Hoy
                            </span>
                            <div class="h-10 w-10 rounded-xl bg-[#ecebfe] text-[#221BE7] flex items-center justify-center">
                                <AppIcon name="dollar-sign" class-name="h-5 w-5" />
                            </div>
                        </div>
                        <p class="text-2xl lg:text-3xl font-extrabold text-[#1A1A1A]">
                            {{ formatMoney(kpis.ventas_hoy_monto) }}
                        </p>
                        <p class="text-xs text-[#757575] mt-1.5 flex items-center gap-1.5">
                            <span class="font-semibold text-[#1A1A1A]">{{ kpis.ventas_hoy_cantidad }}</span> órdenes completadas
                        </p>
                    </div>
                    <div class="pt-6 border-t border-[#E5E5E5]/60 mt-4 flex items-center justify-between text-xs">
                        <span class="text-[#757575]">Cobrado hoy:</span>
                        <span class="font-bold text-emerald-600">{{ formatMoney(kpis.cobros_hoy_monto) }}</span>
                    </div>
                </div>

                <!-- 2. Vehículos en Taller -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                Vehículos en Pista
                            </span>
                            <div class="h-10 w-10 rounded-xl bg-[#ecebfe] text-[#221BE7] flex items-center justify-center">
                                <AppIcon name="wrench" class-name="h-5 w-5" />
                            </div>
                        </div>
                        <p class="text-2xl lg:text-3xl font-extrabold text-[#1A1A1A]">
                            {{ kpis.vehiculos_en_taller }}
                        </p>
                        <p class="text-xs text-[#757575] mt-1.5">
                            Trabajos en proceso en alineadora / bahía
                        </p>
                    </div>
                    <div class="pt-6 border-t border-[#E5E5E5]/60 mt-4">
                        <Link
                            href="/taller"
                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#221BE7] hover:underline"
                        >
                            <span>Ir al Taller</span>
                            <AppIcon name="chevron-right" class-name="h-4 w-4" />
                        </Link>
                    </div>
                </div>

                <!-- 3. Cuentas Corrientes Pendientes -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                Cuentas por Cobrar
                            </span>
                            <div class="h-10 w-10 rounded-xl bg-[#ecebfe] text-[#221BE7] flex items-center justify-center">
                                <AppIcon name="credit-card" class-name="h-5 w-5" />
                            </div>
                        </div>
                        <p class="text-2xl lg:text-3xl font-extrabold text-[#1A1A1A]">
                            {{ formatMoney(kpis.cuentas_por_cobrar_total) }}
                        </p>
                        <p class="text-xs text-[#757575] mt-1.5">
                            Consumos acumulados pendientes de cobro
                        </p>
                    </div>
                    <div class="pt-6 border-t border-[#E5E5E5]/60 mt-4">
                        <Link
                            href="/cuentas-corrientes"
                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#221BE7] hover:underline"
                        >
                            <span>Ver Saldos de Clientes</span>
                            <AppIcon name="chevron-right" class-name="h-4 w-4" />
                        </Link>
                    </div>
                </div>

                <!-- 4. Alertas de Bajo Stock -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                Alertas Bajo Stock
                            </span>
                            <div
                                class="h-10 w-10 rounded-xl flex items-center justify-center"
                                :class="kpis.productos_bajo_stock_count > 0 ? 'bg-red-100 text-red-600' : 'bg-[#ecebfe] text-[#221BE7]'"
                            >
                                <AppIcon name="alert-triangle" class-name="h-5 w-5" />
                            </div>
                        </div>
                        <p
                            class="text-2xl lg:text-3xl font-extrabold"
                            :class="kpis.productos_bajo_stock_count > 0 ? 'text-red-600' : 'text-[#1A1A1A]'"
                        >
                            {{ kpis.productos_bajo_stock_count }}
                        </p>
                        <p class="text-xs text-[#757575] mt-1.5">
                            Cubiertas y artículos en o bajo umbral mínimo
                        </p>
                    </div>
                    <div class="pt-6 border-t border-[#E5E5E5]/60 mt-4">
                        <Link
                            href="/productos?bajo_stock=true"
                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#221BE7] hover:underline"
                        >
                            <span>Gestionar Reorden</span>
                            <AppIcon name="chevron-right" class-name="h-4 w-4" />
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Gráfico de Ventas Semanal & Estado de Caja -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Gráfico de Barras / Evolución 7 Días -->
                <div class="lg:col-span-2 rounded-2xl border border-[#E5E5E5] bg-white p-6">
                    <div class="flex items-center justify-between mb-6">
                        <div>
                            <h3 class="text-base font-bold text-[#1A1A1A]">
                                Evolución de Ventas — Últimos 7 Días
                            </h3>
                            <p class="text-xs text-[#757575] mt-0.5">
                                Total acumulado en la semana: <strong class="text-[#1A1A1A]">{{ formatMoney(totalSemana) }}</strong>
                            </p>
                        </div>
                        <Link
                            href="/reportes?tab=utilidad"
                            class="text-xs font-semibold text-[#221BE7] hover:underline"
                        >
                            Detalle Mensual →
                        </Link>
                    </div>

                    <!-- Visualización de Barras SVG Flat -->
                    <div class="pt-4 pb-2">
                        <div class="grid grid-cols-7 gap-2 md:gap-4 items-end h-44 border-b border-[#E5E5E5] pb-2">
                            <div
                                v-for="dia in kpis.ventas_ultimos_7_dias"
                                :key="dia.fecha"
                                class="flex flex-col items-center gap-2 h-full justify-end group"
                            >
                                <div class="text-[11px] font-semibold text-[#757575] opacity-0 group-hover:opacity-100 transition-opacity">
                                    {{ formatMoney(dia.total_monto) }}
                                </div>
                                <div
                                    class="w-full max-w-[40px] rounded-t-lg bg-[#221BE7] transition-all duration-300 hover:bg-[#1b15ba]"
                                    :style="{
                                        height: `${Math.max(6, Math.round((dia.total_monto / maxVentaSemana) * 120))}px`
                                    }"
                                />
                                <div class="text-center">
                                    <p class="text-xs font-semibold text-[#1A1A1A]">{{ dia.dia_semana }}</p>
                                    <p class="text-[10px] text-[#757575]">{{ dia.cantidad_ordenes }} op.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tarjeta de Estado de Caja Diaria -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-base font-bold text-[#1A1A1A]">
                                Sesión de Caja Activa
                            </h3>
                            <div class="h-8 w-8 rounded-lg bg-[#ecebfe] text-[#221BE7] flex items-center justify-center">
                                <AppIcon name="wallet" class-name="h-4 w-4" />
                            </div>
                        </div>

                        <div v-if="kpis.sesion_caja_activa" class="space-y-3">
                            <div class="rounded-xl bg-[#F5F5F5] border border-[#E5E5E5] p-3 text-xs space-y-1.5">
                                <div class="flex justify-between">
                                    <span class="text-[#757575]">Punto de Cobro:</span>
                                    <span class="font-bold text-[#1A1A1A]">{{ kpis.sesion_caja_activa.caja_nombre }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-[#757575]">Cajero:</span>
                                    <span class="font-medium text-[#1A1A1A]">{{ kpis.sesion_caja_activa.cajero_nombre }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-[#757575]">Apertura:</span>
                                    <span class="text-[#1A1A1A]">{{ kpis.sesion_caja_activa.fecha_apertura }}</span>
                                </div>
                            </div>

                            <div class="space-y-2 pt-2 text-xs">
                                <div class="flex justify-between items-center">
                                    <span class="text-[#757575]">Fondo Inicial:</span>
                                    <span class="font-semibold text-[#1A1A1A]">{{ formatMoney(kpis.sesion_caja_activa.monto_apertura_efectivo) }}</span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-[#757575]">Ingresos Efectivo:</span>
                                    <span class="font-semibold text-emerald-600">{{ formatMoney(kpis.sesion_caja_activa.total_ingresos_efectivo) }}</span>
                                </div>
                                <div class="flex justify-between items-center pt-2 border-t border-[#E5E5E5]">
                                    <span class="font-bold text-[#1A1A1A]">Saldo Esperado:</span>
                                    <span class="font-extrabold text-base text-[#221BE7]">{{ formatMoney(kpis.sesion_caja_activa.saldo_esperado_efectivo) }}</span>
                                </div>
                            </div>
                        </div>

                        <div v-else class="rounded-xl border border-dashed border-[#B1B1B1] p-6 text-center text-xs text-[#757575]">
                            <p class="font-medium text-[#1A1A1A]">No hay caja abierta en este momento</p>
                            <p class="mt-1">Inicie una sesión para operar cobros y movimientos en efectivo.</p>
                        </div>
                    </div>

                    <div class="pt-6 border-t border-[#E5E5E5]/60 mt-4">
                        <Link
                            href="/caja"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#F5F5F5] hover:bg-[#E5E5E5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] transition-colors"
                        >
                            <span>Ir al Módulo de Caja</span>
                            <AppIcon name="chevron-right" class-name="h-4 w-4" />
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Sección de 2 Columnas: Últimas Órdenes y Stock Crítico -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Bandeja de Últimas Órdenes -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h3 class="text-base font-bold text-[#1A1A1A]">
                                Últimas Órdenes Registradas
                            </h3>
                            <p class="text-xs text-[#757575]">Taller, mostrador y servicios rápidos</p>
                        </div>
                        <Link
                            href="/taller"
                            class="text-xs font-semibold text-[#221BE7] hover:underline"
                        >
                            Ver Todas →
                        </Link>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead>
                                <tr class="border-b border-[#E5E5E5] text-[#757575] uppercase tracking-wider text-[11px]">
                                    <th class="py-2.5 font-semibold">Nº Orden</th>
                                    <th class="py-2.5 font-semibold">Cliente</th>
                                    <th class="py-2.5 font-semibold">Total</th>
                                    <th class="py-2.5 font-semibold">Pago</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="orden in kpis.ultimas_ordenes"
                                    :key="orden.id"
                                    class="hover:bg-[#F5F5F5] transition-colors"
                                >
                                    <td class="py-2.5 font-bold text-[#1A1A1A]">
                                        <Link :href="`/taller/${orden.id}`" class="hover:text-[#221BE7]">
                                            {{ orden.numero_orden }}
                                        </Link>
                                    </td>
                                    <td class="py-2.5 text-[#1A1A1A]">
                                        <p class="font-medium truncate max-w-[140px]">{{ orden.cliente_nombre }}</p>
                                        <p v-if="orden.vehiculo_info" class="text-[10px] text-[#757575]">{{ orden.vehiculo_info }}</p>
                                    </td>
                                    <td class="py-2.5 font-semibold text-[#1A1A1A]">
                                        {{ formatMoney(orden.total_general) }}
                                    </td>
                                    <td class="py-2.5">
                                        <span
                                            class="inline-flex items-center rounded-lg px-2 py-0.5 text-[10px] font-semibold border"
                                            :class="estadoPagoColor(orden.estado_pago)"
                                        >
                                            {{ estadoPagoLabel(orden.estado_pago) }}
                                        </span>
                                    </td>
                                </tr>
                                <tr v-if="kpis.ultimas_ordenes.length === 0">
                                    <td colspan="4" class="py-6 text-center text-xs text-[#757575]">
                                        No hay órdenes registradas recientemente.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Lista de Stock Crítico / Reorden -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h3 class="text-base font-bold text-[#1A1A1A]">
                                Artículos en Umbral de Reorden
                            </h3>
                            <p class="text-xs text-[#757575]">Cubiertas y productos con stock &le; mínimo</p>
                        </div>
                        <Link
                            href="/productos?bajo_stock=true"
                            class="text-xs font-semibold text-[#221BE7] hover:underline"
                        >
                            Ver Todo →
                        </Link>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead>
                                <tr class="border-b border-[#E5E5E5] text-[#757575] uppercase tracking-wider text-[11px]">
                                    <th class="py-2.5 font-semibold">Producto / Cubierta</th>
                                    <th class="py-2.5 font-semibold">Medida</th>
                                    <th class="py-2.5 font-semibold text-center">Actual</th>
                                    <th class="py-2.5 font-semibold text-center">Mínimo</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="prod in kpis.alertas_bajo_stock"
                                    :key="prod.id"
                                    class="hover:bg-[#F5F5F5] transition-colors"
                                >
                                    <td class="py-2.5 font-medium text-[#1A1A1A] truncate max-w-[150px]">
                                        {{ prod.nombre }}
                                    </td>
                                    <td class="py-2.5 text-[#757575]">
                                        {{ prod.medida_cubierta || '—' }}
                                    </td>
                                    <td class="py-2.5 text-center font-bold text-red-600">
                                        {{ prod.stock_actual }}
                                    </td>
                                    <td class="py-2.5 text-center text-[#757575]">
                                        {{ prod.stock_minimo }}
                                    </td>
                                </tr>
                                <tr v-if="kpis.alertas_bajo_stock.length === 0">
                                    <td colspan="4" class="py-6 text-center text-xs text-emerald-600 font-medium">
                                        ✓ Todos los productos se encuentran sobre el stock mínimo.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="pt-4 border-t border-[#E5E5E5]/60 mt-4 flex items-center justify-between text-xs">
                        <span class="text-[#757575]">¿Necesita reabastecer?</span>
                        <Link
                            href="/compras/create"
                            class="font-semibold text-[#221BE7] hover:underline inline-flex items-center gap-1"
                        >
                            <span>Registrar Factura de Compra</span>
                            <AppIcon name="chevron-right" class-name="h-3.5 w-3.5" />
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Accesos Directos a Catálogos Secundarios -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
                <Link
                    href="/productos"
                    class="rounded-xl border border-[#E5E5E5] bg-white p-4 text-center hover:bg-[#F5F5F5] transition-colors"
                >
                    <p class="text-xs font-semibold text-[#757575]">Productos</p>
                    <p class="text-lg font-bold text-[#1A1A1A] mt-1">{{ stats.productos }}</p>
                </Link>
                <Link
                    href="/servicios"
                    class="rounded-xl border border-[#E5E5E5] bg-white p-4 text-center hover:bg-[#F5F5F5] transition-colors"
                >
                    <p class="text-xs font-semibold text-[#757575]">Servicios</p>
                    <p class="text-lg font-bold text-[#1A1A1A] mt-1">{{ stats.servicios }}</p>
                </Link>
                <Link
                    href="/clientes"
                    class="rounded-xl border border-[#E5E5E5] bg-white p-4 text-center hover:bg-[#F5F5F5] transition-colors"
                >
                    <p class="text-xs font-semibold text-[#757575]">Clientes</p>
                    <p class="text-lg font-bold text-[#1A1A1A] mt-1">Cartera</p>
                </Link>
                <Link
                    href="/vehiculos"
                    class="rounded-xl border border-[#E5E5E5] bg-white p-4 text-center hover:bg-[#F5F5F5] transition-colors"
                >
                    <p class="text-xs font-semibold text-[#757575]">Vehículos</p>
                    <p class="text-lg font-bold text-[#1A1A1A] mt-1">Flota</p>
                </Link>
                <Link
                    href="/compras"
                    class="rounded-xl border border-[#E5E5E5] bg-white p-4 text-center hover:bg-[#F5F5F5] transition-colors"
                >
                    <p class="text-xs font-semibold text-[#757575]">Compras</p>
                    <p class="text-lg font-bold text-[#1A1A1A] mt-1">{{ stats.compras }}</p>
                </Link>
                <Link
                    href="/kardex"
                    class="rounded-xl border border-[#E5E5E5] bg-white p-4 text-center hover:bg-[#F5F5F5] transition-colors"
                >
                    <p class="text-xs font-semibold text-[#757575]">Kardex</p>
                    <p class="text-lg font-bold text-[#1A1A1A] mt-1">Auditoría</p>
                </Link>
            </div>
        </div>
    </AppLayout>
</template>
