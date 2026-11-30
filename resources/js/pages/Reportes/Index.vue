<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import AppLayout from '../../layouts/AppLayout.vue';

interface ResumenFinanciero {
    ingresos_totales: number;
    cmv_total: number;
    utilidad_bruta: number;
    margen_bruto_porcentaje: number;
    gastos_operativos_totales: number;
    sueldos_totales: number;
    utilidad_neta: number;
    margen_neto_porcentaje: number;
}

interface IngresoPorOrigen {
    origen: string;
    cantidad: number;
    total_con_iva: number;
    total_sin_iva: number;
    costo_historico: number;
    utilidad_sin_iva: number;
}

interface PorTipoItemInfo {
    unidades: number;
    total_con_iva: number;
    total_sin_iva: number;
    costo_historico: number;
    utilidad_con_iva: number;
    utilidad_sin_iva: number;
}

interface GastoPorCategoria {
    categoria_id: number;
    nombre: string;
    es_fijo: boolean;
    cantidad: number;
    total_con_iva: number;
    total_sin_iva: number;
}

interface SueldoPorTipo {
    tipo: string;
    cantidad: number;
    total: number;
}

interface SueldoPorEmpleado {
    empleado_id: number;
    nombre_completo: string;
    cargo: string;
    cantidad: number;
    total: number;
}

interface IvaResumen {
    periodo: { desde: string; hasta: string };
    debito_fiscal: {
        gravado_10: number;
        iva_10: number;
        gravado_5: number;
        iva_5: number;
        exento: number;
        total_debito: number;
    };
    credito_fiscal: {
        gastos_neto: number;
        gastos_iva: number;
        compras_neto: number;
        compras_iva: number;
        total_credito: number;
    };
    saldo_tecnico: number;
    estado_saldo: 'a_pagar' | 'a_favor' | 'equilibrado';
}

interface DiaTimeline {
    fecha: string;
    ingresos: number;
    cmv: number;
    gastos: number;
    sueldos: number;
    utilidad_neta: number;
}

interface ClienteFrecuente {
    cliente_id: number;
    nombre_razon_social: string;
    ruc_ci: string;
    telefono: string;
    total_visitas: number;
    total_consumido: number;
    ultima_visita: string | null;
}

interface RankingServicio {
    servicio_id: number;
    nombre: string;
    codigo: string;
    total_cantidad: number;
    total_ingresos_con_iva: number;
    total_ingresos_sin_iva: number;
    total_costo_historico: number;
    total_utilidad_sin_iva: number;
}

interface RotacionCubierta {
    medida_cubierta: string;
    total_cubiertas_vendidas: number;
    total_ingresos_con_iva: number;
    total_ingresos_sin_iva: number;
    total_costo_historico: number;
    total_utilidad_sin_iva: number;
}

const props = defineProps<{
    reporte: {
        filtros: {
            fecha_desde: string;
            fecha_hasta: string;
            con_iva: boolean;
        };
        resumen: ResumenFinanciero;
        ingresos_desglose: {
            cantidad_ordenes: number;
            por_origen: IngresoPorOrigen[];
            por_tipo_item: {
                productos: PorTipoItemInfo;
                servicios: PorTipoItemInfo;
            };
            fiscal: {
                total_gravado_10: number;
                total_iva_10: number;
                total_gravado_5: number;
                total_iva_5: number;
                total_exento: number;
                total_debito_fiscal: number;
            };
        };
        gastos_desglose: {
            total_con_iva: number;
            total_sin_iva: number;
            total_iva_credito: number;
            cantidad: number;
            fijos_con_iva: number;
            fijos_sin_iva: number;
            variables_con_iva: number;
            variables_sin_iva: number;
            por_categoria: GastoPorCategoria[];
        };
        sueldos_desglose: {
            total_pagado: number;
            cantidad: number;
            por_tipo: SueldoPorTipo[];
            por_empleado: SueldoPorEmpleado[];
        };
        iva_resumen: IvaResumen;
        tendencia_diaria: DiaTimeline[];
    };
    taller: {
        periodo: { desde: string; hasta: string };
        clientes_frecuentes: ClienteFrecuente[];
        ranking_servicios: RankingServicio[];
        rotacion_cubiertas: RotacionCubierta[];
    };
    activeTab: string;
    filtros: {
        fecha_desde: string;
        fecha_hasta: string;
        con_iva: boolean;
        tab: string;
    };
}>();

const currentTab = ref(props.activeTab || 'utilidad');
const filterFechaDesde = ref(props.filtros.fecha_desde);
const filterFechaHasta = ref(props.filtros.fecha_hasta);
const filterConIva = ref(props.filtros.con_iva);

const formatMoney = (val: number): string => {
    return 'Gs. ' + new Intl.NumberFormat('es-PY').format(Math.round(val || 0));
};

const formatPct = (val: number): string => {
    return (val || 0).toFixed(1) + '%';
};

const applyFilters = () => {
    router.get('/reportes', {
        fecha_desde: filterFechaDesde.value,
        fecha_hasta: filterFechaHasta.value,
        con_iva: filterConIva.value ? '1' : '0',
        tab: currentTab.value,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
};

const setPreset = (preset: 'hoy' | 'mes_actual' | 'mes_anterior' | 'anio_actual') => {
    const now = new Date();
    const y = now.getFullYear();
    const m = now.getMonth();

    if (preset === 'hoy') {
        const dStr = now.toISOString().split('T')[0];
        filterFechaDesde.value = dStr;
        filterFechaHasta.value = dStr;
    } else if (preset === 'mes_actual') {
        const firstDay = new Date(y, m, 1).toISOString().split('T')[0];
        const lastDay = now.toISOString().split('T')[0];
        filterFechaDesde.value = firstDay;
        filterFechaHasta.value = lastDay;
    } else if (preset === 'mes_anterior') {
        const firstDay = new Date(y, m - 1, 1).toISOString().split('T')[0];
        const lastDay = new Date(y, m, 0).toISOString().split('T')[0];
        filterFechaDesde.value = firstDay;
        filterFechaHasta.value = lastDay;
    } else if (preset === 'anio_actual') {
        const firstDay = new Date(y, 0, 1).toISOString().split('T')[0];
        const lastDay = now.toISOString().split('T')[0];
        filterFechaDesde.value = firstDay;
        filterFechaHasta.value = lastDay;
    }

    applyFilters();
};

const toggleConIva = (val: boolean) => {
    filterConIva.value = val;
    applyFilters();
};

const changeTab = (tab: string) => {
    currentTab.value = tab;
    applyFilters();
};

const origenLabel = (origen: string): string => {
    switch (origen) {
        case 'taller':
            return 'Taller / Pista';
        case 'mostrador':
            return 'Venta Mostrador';
        case 'caja_rapida':
            return 'Servicio Rápido en Caja';
        default:
            return origen;
    }
};

const sueldoTipoLabel = (tipo: string): string => {
    switch (tipo) {
        case 'sueldo_mensual':
            return 'Salario Mensual Fijo';
        case 'comision':
            return 'Comisiones por Servicios';
        case 'adelanto':
            return 'Adelanto Quincenal';
        case 'aguinaldo':
            return 'Aguinaldo';
        case 'bono':
            return 'Bono Extraordinario';
        default:
            return tipo;
    }
};
</script>

<template>
    <AppLayout title="Reportes y Utilidad Real">
        <div class="space-y-8">
            <!-- Header y Filtros Ejecutivos -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 md:p-8 space-y-6">
                <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="inline-flex items-center rounded-lg bg-[#221BE7]/10 px-2.5 py-1 text-xs font-semibold text-[#221BE7]">
                                Inteligencia de Negocios
                            </span>
                            <span class="text-xs text-[#757575]">
                                Cierre Financiero e Impositivo
                            </span>
                        </div>
                        <h2 class="text-2xl font-bold text-[#1A1A1A] mt-2 tracking-tight">
                            Reportes de Utilidad Real & Métricas de Taller
                        </h2>
                        <p class="text-sm text-[#757575] mt-1 max-w-2xl">
                            Cálculo de utilidad neta descontando CMV con costo histórico congelado, sueldos y egresos operativos, con discriminación de IVA (10%, 5% y Exenta).
                        </p>
                    </div>

                    <!-- Conmutador Con IVA / Sin IVA -->
                    <div class="flex flex-col items-start md:items-end gap-1.5 w-full md:w-auto">
                        <span class="text-xs font-semibold text-[#757575] uppercase tracking-wider">
                            Régimen Impositivo
                        </span>
                        <div class="inline-flex rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-1">
                            <button
                                type="button"
                                @click="toggleConIva(true)"
                                class="rounded-lg px-3.5 py-1.5 text-xs font-semibold transition-colors"
                                :class="filterConIva ? 'bg-[#221BE7] text-white shadow-xs' : 'text-[#757575] hover:text-[#1A1A1A]'"
                            >
                                Con IVA (Público)
                            </button>
                            <button
                                type="button"
                                @click="toggleConIva(false)"
                                class="rounded-lg px-3.5 py-1.5 text-xs font-semibold transition-colors"
                                :class="!filterConIva ? 'bg-[#221BE7] text-white shadow-xs' : 'text-[#757575] hover:text-[#1A1A1A]'"
                            >
                                Sin IVA (Base Neta)
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Barra de Filtros por Fechas & Presets -->
                <div class="pt-6 border-t border-[#E5E5E5] flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-4">
                    <!-- Presets Rápidos -->
                    <div class="flex items-center gap-2 overflow-x-auto pb-2 lg:pb-0">
                        <span class="text-xs font-medium text-[#757575] shrink-0">Período:</span>
                        <button
                            type="button"
                            @click="setPreset('hoy')"
                            class="rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs font-medium text-[#1A1A1A] hover:bg-[#F5F5F5]"
                        >
                            Hoy
                        </button>
                        <button
                            type="button"
                            @click="setPreset('mes_actual')"
                            class="rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs font-medium text-[#1A1A1A] hover:bg-[#F5F5F5]"
                        >
                            Este Mes
                        </button>
                        <button
                            type="button"
                            @click="setPreset('mes_anterior')"
                            class="rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs font-medium text-[#1A1A1A] hover:bg-[#F5F5F5]"
                        >
                            Mes Anterior
                        </button>
                        <button
                            type="button"
                            @click="setPreset('anio_actual')"
                            class="rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs font-medium text-[#1A1A1A] hover:bg-[#F5F5F5]"
                        >
                            Año Completo
                        </button>
                    </div>

                    <!-- Selectores de Fecha Manual -->
                    <form @submit.prevent="applyFilters" class="flex flex-wrap items-center gap-3">
                        <div class="flex items-center gap-2">
                            <label class="text-xs text-[#757575]">Desde:</label>
                            <input
                                v-model="filterFechaDesde"
                                type="date"
                                class="rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs font-medium text-[#1A1A1A] focus:border-[#221BE7] focus:outline-hidden"
                            />
                        </div>
                        <div class="flex items-center gap-2">
                            <label class="text-xs text-[#757575]">Hasta:</label>
                            <input
                                v-model="filterFechaHasta"
                                type="date"
                                class="rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs font-medium text-[#1A1A1A] focus:border-[#221BE7] focus:outline-hidden"
                            />
                        </div>
                        <button
                            type="submit"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[#221BE7] px-4 py-1.5 text-xs font-semibold text-white hover:bg-[#1b15ba] transition-colors"
                        >
                            <AppIcon name="filter" class-name="h-3.5 w-3.5" />
                            <span>Aplicar Rango</span>
                        </button>

                        <div class="h-4 w-px bg-[#E5E5E5] hidden sm:block"></div>

                        <a
                            :href="`/reportes/export/ventas?fecha_desde=${filterFechaDesde}&fecha_hasta=${filterFechaHasta}`"
                            target="_blank"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-1.5 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                            title="Descargar reporte detallado de ventas en formato Excel / CSV con UTF-8 BOM"
                        >
                            <AppIcon name="download" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                            <span>Exportar Ventas</span>
                        </a>

                        <a
                            :href="`/reportes/export/iva?fecha_desde=${filterFechaDesde}&fecha_hasta=${filterFechaHasta}`"
                            target="_blank"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-1.5 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                            title="Descargar Libro IVA (Débito y Crédito Fiscal) en formato Excel / CSV"
                        >
                            <AppIcon name="download" class-name="h-3.5 w-3.5 text-emerald-600" />
                            <span>Exportar Libro IVA</span>
                        </a>
                    </form>
                </div>
            </div>

            <!-- Resumen de 6 Tarjetas Financieras (P&L Ejecutivo) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4">
                <!-- 1. Ingresos Totales -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                                1. Ingresos
                            </span>
                            <div class="h-7 w-7 rounded-lg bg-[#ecebfe] text-[#221BE7] flex items-center justify-center">
                                <AppIcon name="dollar-sign" class-name="h-4 w-4" />
                            </div>
                        </div>
                        <p class="text-xl font-extrabold text-[#1A1A1A]">
                            {{ formatMoney(reporte.resumen.ingresos_totales) }}
                        </p>
                        <p class="text-[11px] text-[#757575] mt-1">
                            {{ reporte.ingresos_desglose.cantidad_ordenes }} operaciones
                        </p>
                    </div>
                    <div class="pt-3 border-t border-[#E5E5E5]/60 text-[10px] text-[#757575]">
                        {{ filterConIva ? 'Total con IVA incluido' : 'Bases imponibles netas' }}
                    </div>
                </div>

                <!-- 2. CMV (Costo Histórico Congelado) -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                                2. CMV (Costo)
                            </span>
                            <div class="h-7 w-7 rounded-lg bg-[#F5F5F5] text-[#757575] flex items-center justify-center">
                                <AppIcon name="package" class-name="h-4 w-4" />
                            </div>
                        </div>
                        <p class="text-xl font-extrabold text-[#1A1A1A]">
                            {{ formatMoney(reporte.resumen.cmv_total) }}
                        </p>
                        <p class="text-[11px] text-[#757575] mt-1">
                            Costo histórico congelado
                        </p>
                    </div>
                    <div class="pt-3 border-t border-[#E5E5E5]/60 text-[10px] text-emerald-600 font-medium">
                        ✓ Inmutable por venta
                    </div>
                </div>

                <!-- 3. Utilidad Bruta -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                                3. Utilidad Bruta
                            </span>
                            <div class="h-7 w-7 rounded-lg bg-[#ecebfe] text-[#221BE7] flex items-center justify-center">
                                <AppIcon name="trending-up" class-name="h-4 w-4" />
                            </div>
                        </div>
                        <p class="text-xl font-extrabold text-[#221BE7]">
                            {{ formatMoney(reporte.resumen.utilidad_bruta) }}
                        </p>
                        <p class="text-[11px] text-[#757575] mt-1">
                            Margen: <strong class="text-[#1A1A1A]">{{ formatPct(reporte.resumen.margen_bruto_porcentaje) }}</strong>
                        </p>
                    </div>
                    <div class="pt-3 border-t border-[#E5E5E5]/60 text-[10px] text-[#757575]">
                        Ingresos &minus; CMV
                    </div>
                </div>

                <!-- 4. Gastos Operativos -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                                4. Gastos Opex
                            </span>
                            <div class="h-7 w-7 rounded-lg bg-[#F5F5F5] text-[#757575] flex items-center justify-center">
                                <AppIcon name="wallet" class-name="h-4 w-4" />
                            </div>
                        </div>
                        <p class="text-xl font-extrabold text-[#1A1A1A]">
                            {{ formatMoney(reporte.resumen.gastos_operativos_totales) }}
                        </p>
                        <p class="text-[11px] text-[#757575] mt-1">
                            {{ reporte.gastos_desglose.cantidad }} comprobantes
                        </p>
                    </div>
                    <div class="pt-3 border-t border-[#E5E5E5]/60 text-[10px] text-[#757575]">
                        Alquiler, energía, insumos
                    </div>
                </div>

                <!-- 5. Liquidación de Sueldos -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                                5. Sueldos
                            </span>
                            <div class="h-7 w-7 rounded-lg bg-[#F5F5F5] text-[#757575] flex items-center justify-center">
                                <AppIcon name="users" class-name="h-4 w-4" />
                            </div>
                        </div>
                        <p class="text-xl font-extrabold text-[#1A1A1A]">
                            {{ formatMoney(reporte.resumen.sueldos_totales) }}
                        </p>
                        <p class="text-[11px] text-[#757575] mt-1">
                            {{ reporte.sueldos_desglose.cantidad }} pagos emitidos
                        </p>
                    </div>
                    <div class="pt-3 border-t border-[#E5E5E5]/60 text-[10px] text-[#757575]">
                        Fijos + comisiones taller
                    </div>
                </div>

                <!-- 6. Utilidad Neta Real (Hero) -->
                <div
                    class="rounded-2xl border p-5 flex flex-col justify-between"
                    :class="reporte.resumen.utilidad_neta >= 0
                        ? 'border-emerald-200 bg-emerald-50/50'
                        : 'border-red-200 bg-red-50/50'"
                >
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span
                                class="text-[11px] font-bold uppercase tracking-wider"
                                :class="reporte.resumen.utilidad_neta >= 0 ? 'text-emerald-800' : 'text-red-800'"
                            >
                                6. Utilidad Neta
                            </span>
                            <div
                                class="h-7 w-7 rounded-lg flex items-center justify-center font-bold text-xs"
                                :class="reporte.resumen.utilidad_neta >= 0 ? 'bg-emerald-200 text-emerald-800' : 'bg-red-200 text-red-800'"
                            >
                                ✓
                            </div>
                        </div>
                        <p
                            class="text-xl font-extrabold tracking-tight"
                            :class="reporte.resumen.utilidad_neta >= 0 ? 'text-emerald-700' : 'text-red-700'"
                        >
                            {{ formatMoney(reporte.resumen.utilidad_neta) }}
                        </p>
                        <p class="text-[11px] text-[#757575] mt-1">
                            Margen Neto: <strong :class="reporte.resumen.utilidad_neta >= 0 ? 'text-emerald-800' : 'text-red-800'">{{ formatPct(reporte.resumen.margen_neto_porcentaje) }}</strong>
                        </p>
                    </div>
                    <div class="pt-3 border-t border-[#E5E5E5]/60 text-[10px] font-semibold text-[#1A1A1A]">
                        Ganancia Limpia de Bolsillo
                    </div>
                </div>
            </div>

            <!-- Navegación por Pestañas -->
            <div class="border-b border-[#E5E5E5] flex gap-2">
                <button
                    type="button"
                    @click="changeTab('utilidad')"
                    class="flex items-center gap-2 border-b-2 px-5 py-3 text-sm font-semibold transition-colors"
                    :class="currentTab === 'utilidad'
                        ? 'border-[#221BE7] text-[#221BE7]'
                        : 'border-transparent text-[#757575] hover:text-[#1A1A1A]'"
                >
                    <AppIcon name="bar-chart" class-name="h-4 w-4" />
                    <span>Estado de Resultados (P&L)</span>
                </button>
                <button
                    type="button"
                    @click="changeTab('taller')"
                    class="flex items-center gap-2 border-b-2 px-5 py-3 text-sm font-semibold transition-colors"
                    :class="currentTab === 'taller'
                        ? 'border-[#221BE7] text-[#221BE7]'
                        : 'border-transparent text-[#757575] hover:text-[#1A1A1A]'"
                >
                    <AppIcon name="wrench" class-name="h-4 w-4" />
                    <span>Estadísticas de Taller & Rotación</span>
                </button>
                <button
                    type="button"
                    @click="changeTab('iva')"
                    class="flex items-center gap-2 border-b-2 px-5 py-3 text-sm font-semibold transition-colors"
                    :class="currentTab === 'iva'
                        ? 'border-[#221BE7] text-[#221BE7]'
                        : 'border-transparent text-[#757575] hover:text-[#1A1A1A]'"
                >
                    <AppIcon name="calculator" class-name="h-4 w-4" />
                    <span>Balance Fiscal de IVA</span>
                </button>
            </div>

            <!-- TAB 1: Estado de Resultados (P&L Completo) -->
            <div v-if="currentTab === 'utilidad'" class="space-y-6">
                <!-- Desglose de Ingresos y Gastos en 2 Columnas -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Ingresos por Origen y Categoría de Ítem -->
                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-6">
                        <div>
                            <h3 class="text-base font-bold text-[#1A1A1A]">
                                Ingresos por Canal de Operación
                            </h3>
                            <p class="text-xs text-[#757575]">Taller mecánico, venta de mostrador y servicios rápidos</p>
                        </div>

                        <div class="space-y-3">
                            <div
                                v-for="orig in reporte.ingresos_desglose.por_origen"
                                :key="orig.origen"
                                class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-xs flex items-center justify-between"
                            >
                                <div>
                                    <p class="font-bold text-[#1A1A1A]">{{ origenLabel(orig.origen) }}</p>
                                    <p class="text-[11px] text-[#757575]">{{ orig.cantidad }} órdenes</p>
                                </div>
                                <div class="text-right">
                                    <p class="font-extrabold text-[#1A1A1A]">
                                        {{ formatMoney(filterConIva ? orig.total_con_iva : orig.total_sin_iva) }}
                                    </p>
                                    <p class="text-[11px] text-[#757575]">
                                        Costo: {{ formatMoney(orig.costo_historico) }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Separación Productos vs Servicios -->
                        <div class="pt-4 border-t border-[#E5E5E5]">
                            <h4 class="text-xs font-bold uppercase tracking-wider text-[#757575] mb-3">
                                Composición del Consumo
                            </h4>
                            <div class="grid grid-cols-2 gap-4">
                                <div class="rounded-xl border border-[#E5E5E5] p-3 text-xs">
                                    <p class="text-[#757575]">Mercaderías (Cubiertas):</p>
                                    <p class="text-base font-bold text-[#1A1A1A] mt-1">
                                        {{ formatMoney(filterConIva ? reporte.ingresos_desglose.por_tipo_item.productos.total_con_iva : reporte.ingresos_desglose.por_tipo_item.productos.total_sin_iva) }}
                                    </p>
                                    <p class="text-[10px] text-[#757575] mt-0.5">
                                        {{ reporte.ingresos_desglose.por_tipo_item.productos.unidades }} unidades
                                    </p>
                                </div>
                                <div class="rounded-xl border border-[#E5E5E5] p-3 text-xs">
                                    <p class="text-[#757575]">Mano de Obra (Servicios):</p>
                                    <p class="text-base font-bold text-[#1A1A1A] mt-1">
                                        {{ formatMoney(filterConIva ? reporte.ingresos_desglose.por_tipo_item.servicios.total_con_iva : reporte.ingresos_desglose.por_tipo_item.servicios.total_sin_iva) }}
                                    </p>
                                    <p class="text-[10px] text-[#757575] mt-0.5">
                                        {{ reporte.ingresos_desglose.por_tipo_item.servicios.unidades }} servicios
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Gastos Operativos por Categoría -->
                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-base font-bold text-[#1A1A1A]">
                                    Gastos Operativos por Categoría
                                </h3>
                                <p class="text-xs text-[#757575]">Egresos fijos y variables del período</p>
                            </div>
                            <div class="text-right text-xs">
                                <span class="text-[#757575]">Total OPEX:</span>
                                <strong class="ml-1 text-[#1A1A1A]">{{ formatMoney(reporte.resumen.gastos_operativos_totales) }}</strong>
                            </div>
                        </div>

                        <div class="space-y-2.5 max-h-[300px] overflow-y-auto pr-1">
                            <div
                                v-for="cat in reporte.gastos_desglose.por_categoria"
                                :key="cat.categoria_id"
                                class="rounded-xl border border-[#E5E5E5] p-3 text-xs flex items-center justify-between"
                            >
                                <div class="flex items-center gap-2">
                                    <span
                                        class="h-2 w-2 rounded-full"
                                        :class="cat.es_fijo ? 'bg-[#221BE7]' : 'bg-amber-500'"
                                    />
                                    <div>
                                        <p class="font-bold text-[#1A1A1A]">{{ cat.nombre }}</p>
                                        <p class="text-[10px] text-[#757575]">
                                            {{ cat.es_fijo ? 'Gasto Fijo' : 'Gasto Variable' }} &bull; {{ cat.cantidad }} facturas
                                        </p>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <p class="font-bold text-[#1A1A1A]">
                                        {{ formatMoney(filterConIva ? cat.total_con_iva : cat.total_sin_iva) }}
                                    </p>
                                </div>
                            </div>
                            <div v-if="reporte.gastos_desglose.por_categoria.length === 0" class="py-6 text-center text-xs text-[#757575]">
                                No se registraron gastos operativos en este rango.
                            </div>
                        </div>

                        <!-- Resumen Fijo vs Variable -->
                        <div class="pt-4 border-t border-[#E5E5E5] grid grid-cols-2 gap-4 text-xs">
                            <div class="rounded-xl bg-[#F5F5F5] p-2.5">
                                <span class="text-[#757575]">Gastos Fijos:</span>
                                <p class="font-bold text-[#1A1A1A] mt-0.5">
                                    {{ formatMoney(filterConIva ? reporte.gastos_desglose.fijos_con_iva : reporte.gastos_desglose.fijos_sin_iva) }}
                                </p>
                            </div>
                            <div class="rounded-xl bg-[#F5F5F5] p-2.5">
                                <span class="text-[#757575]">Gastos Variables:</span>
                                <p class="font-bold text-[#1A1A1A] mt-0.5">
                                    {{ formatMoney(filterConIva ? reporte.gastos_desglose.variables_con_iva : reporte.gastos_desglose.variables_sin_iva) }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sueldos y Liquidaciones -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-bold text-[#1A1A1A]">
                                Liquidación de Salarios y Comisiones del Personal
                            </h3>
                            <p class="text-xs text-[#757575]">Honorarios, salarios fijos, adelantos y comisiones de gomeros/alineadores</p>
                        </div>
                        <span class="text-sm font-bold text-[#1A1A1A]">
                            Total: {{ formatMoney(reporte.sueldos_desglose.total_pagado) }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-2">
                        <!-- Por Tipo de Pago -->
                        <div>
                            <h4 class="text-xs font-bold uppercase tracking-wider text-[#757575] mb-2">Por Concepto</h4>
                            <div class="space-y-2">
                                <div
                                    v-for="sTipo in reporte.sueldos_desglose.por_tipo"
                                    :key="sTipo.tipo"
                                    class="rounded-xl border border-[#E5E5E5] p-2.5 text-xs flex justify-between"
                                >
                                    <span class="font-medium text-[#1A1A1A]">{{ sueldoTipoLabel(sTipo.tipo) }} ({{ sTipo.cantidad }})</span>
                                    <span class="font-bold text-[#1A1A1A]">{{ formatMoney(sTipo.total) }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Por Empleado -->
                        <div>
                            <h4 class="text-xs font-bold uppercase tracking-wider text-[#757575] mb-2">Por Colaborador</h4>
                            <div class="space-y-2">
                                <div
                                    v-for="emp in reporte.sueldos_desglose.por_empleado"
                                    :key="emp.empleado_id"
                                    class="rounded-xl border border-[#E5E5E5] p-2.5 text-xs flex justify-between"
                                >
                                    <div>
                                        <p class="font-medium text-[#1A1A1A]">{{ emp.nombre_completo }}</p>
                                        <p class="text-[10px] text-[#757575] capitalize">{{ emp.cargo }}</p>
                                    </div>
                                    <span class="font-bold text-[#1A1A1A]">{{ formatMoney(emp.total) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tabla de Evolución Cronológica Diaria -->
                <div v-if="reporte.tendencia_diaria.length > 0" class="rounded-2xl border border-[#E5E5E5] bg-white p-6">
                    <h3 class="text-base font-bold text-[#1A1A1A] mb-1">
                        Evolución Financiera Diaria en el Rango
                    </h3>
                    <p class="text-xs text-[#757575] mb-4">Ingresos, costos de reposición, gastos, salarios y utilidad neta resultante por día</p>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead>
                                <tr class="border-b border-[#E5E5E5] text-[#757575] uppercase tracking-wider text-[11px]">
                                    <th class="py-2.5 font-semibold">Fecha</th>
                                    <th class="py-2.5 font-semibold text-right">Ingresos</th>
                                    <th class="py-2.5 font-semibold text-right">CMV</th>
                                    <th class="py-2.5 font-semibold text-right">Gastos OPEX</th>
                                    <th class="py-2.5 font-semibold text-right">Sueldos</th>
                                    <th class="py-2.5 font-semibold text-right">Utilidad Neta</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="dia in reporte.tendencia_diaria"
                                    :key="dia.fecha"
                                    class="hover:bg-[#F5F5F5] transition-colors"
                                >
                                    <td class="py-2 font-medium text-[#1A1A1A]">{{ dia.fecha }}</td>
                                    <td class="py-2 text-right font-medium text-[#1A1A1A]">{{ formatMoney(dia.ingresos) }}</td>
                                    <td class="py-2 text-right text-[#757575]">{{ formatMoney(dia.cmv) }}</td>
                                    <td class="py-2 text-right text-[#757575]">{{ formatMoney(dia.gastos) }}</td>
                                    <td class="py-2 text-right text-[#757575]">{{ formatMoney(dia.sueldos) }}</td>
                                    <td
                                        class="py-2 text-right font-bold"
                                        :class="dia.utilidad_neta >= 0 ? 'text-emerald-600' : 'text-red-600'"
                                    >
                                        {{ formatMoney(dia.utilidad_neta) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 2: Estadísticas de Taller & Rotación -->
            <div v-else-if="currentTab === 'taller'" class="space-y-6">
                <!-- 1. Ranking de Servicios y Medidas de Cubiertas -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Servicios Más Solicitados -->
                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-4">
                        <div>
                            <h3 class="text-base font-bold text-[#1A1A1A]">
                                Ranking de Servicios de Mano de Obra
                            </h3>
                            <p class="text-xs text-[#757575]">Alineaciones, balanceos, parches y rotaciones más ejecutados</p>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead>
                                    <tr class="border-b border-[#E5E5E5] text-[#757575] uppercase tracking-wider text-[11px]">
                                        <th class="py-2.5 font-semibold">Servicio</th>
                                        <th class="py-2.5 font-semibold text-center">Cant.</th>
                                        <th class="py-2.5 font-semibold text-right">Ingresos</th>
                                        <th class="py-2.5 font-semibold text-right">Margen Neto</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#E5E5E5]">
                                    <tr
                                        v-for="(serv, idx) in taller.ranking_servicios"
                                        :key="serv.servicio_id"
                                        class="hover:bg-[#F5F5F5] transition-colors"
                                    >
                                        <td class="py-2.5 font-bold text-[#1A1A1A]">
                                            <span class="inline-block w-4 text-[#757575] font-semibold text-[10px]">{{ idx + 1 }}.</span>
                                            {{ serv.nombre }}
                                        </td>
                                        <td class="py-2.5 text-center font-bold text-[#221BE7]">
                                            {{ serv.total_cantidad }}
                                        </td>
                                        <td class="py-2.5 text-right font-semibold text-[#1A1A1A]">
                                            {{ formatMoney(serv.total_ingresos_con_iva) }}
                                        </td>
                                        <td class="py-2.5 text-right font-medium text-emerald-600">
                                            {{ formatMoney(serv.total_utilidad_sin_iva) }}
                                        </td>
                                    </tr>
                                    <tr v-if="taller.ranking_servicios.length === 0">
                                        <td colspan="4" class="py-6 text-center text-xs text-[#757575]">
                                            No se registraron servicios en este período.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Medidas de Cubiertas con Mayor Rotación -->
                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-4">
                        <div>
                            <h3 class="text-base font-bold text-[#1A1A1A]">
                                Rotación de Cubiertas por Medida
                            </h3>
                            <p class="text-xs text-[#757575]">Medidas indexadas más vendidas (unidades y recaudación)</p>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead>
                                    <tr class="border-b border-[#E5E5E5] text-[#757575] uppercase tracking-wider text-[11px]">
                                        <th class="py-2.5 font-semibold">Medida de Cubierta</th>
                                        <th class="py-2.5 font-semibold text-center">Unidades</th>
                                        <th class="py-2.5 font-semibold text-right">Facturación</th>
                                        <th class="py-2.5 font-semibold text-right">Utilidad Bruta</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#E5E5E5]">
                                    <tr
                                        v-for="(cub, idx) in taller.rotacion_cubiertas"
                                        :key="cub.medida_cubierta"
                                        class="hover:bg-[#F5F5F5] transition-colors"
                                    >
                                        <td class="py-2.5 font-bold text-[#1A1A1A]">
                                            <span class="inline-block w-4 text-[#757575] font-semibold text-[10px]">{{ idx + 1 }}.</span>
                                            {{ cub.medida_cubierta }}
                                        </td>
                                        <td class="py-2.5 text-center font-bold text-[#221BE7]">
                                            {{ cub.total_cubiertas_vendidas }}
                                        </td>
                                        <td class="py-2.5 text-right font-semibold text-[#1A1A1A]">
                                            {{ formatMoney(cub.total_ingresos_con_iva) }}
                                        </td>
                                        <td class="py-2.5 text-right font-medium text-emerald-600">
                                            {{ formatMoney(cub.total_utilidad_sin_iva) }}
                                        </td>
                                    </tr>
                                    <tr v-if="taller.rotacion_cubiertas.length === 0">
                                        <td colspan="4" class="py-6 text-center text-xs text-[#757575]">
                                            No se registraron ventas de cubiertas en este período.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Clientes Más Frecuentes / Flotas -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-4">
                    <div>
                        <h3 class="text-base font-bold text-[#1A1A1A]">
                            Clientes Más Frecuentes & Flotas Corporativas
                        </h3>
                        <p class="text-xs text-[#757575]">Padrón de clientes con mayor número de visitas y volumen de facturación</p>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead>
                                <tr class="border-b border-[#E5E5E5] text-[#757575] uppercase tracking-wider text-[11px]">
                                    <th class="py-2.5 font-semibold">Cliente / Razón Social</th>
                                    <th class="py-2.5 font-semibold">RUC / CI</th>
                                    <th class="py-2.5 font-semibold">Teléfono</th>
                                    <th class="py-2.5 font-semibold text-center">Visitas</th>
                                    <th class="py-2.5 font-semibold text-right">Total Facturado</th>
                                    <th class="py-2.5 font-semibold text-right">Última Visita</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="(cli, idx) in taller.clientes_frecuentes"
                                    :key="cli.cliente_id"
                                    class="hover:bg-[#F5F5F5] transition-colors"
                                >
                                    <td class="py-2.5 font-bold text-[#1A1A1A]">
                                        <span class="inline-block w-4 text-[#757575] font-semibold text-[10px]">{{ idx + 1 }}.</span>
                                        <a :href="`/clientes/${cli.cliente_id}`" class="hover:text-[#221BE7]">
                                            {{ cli.nombre_razon_social }}
                                        </a>
                                    </td>
                                    <td class="py-2.5 text-[#757575]">{{ cli.ruc_ci }}</td>
                                    <td class="py-2.5 text-[#757575]">{{ cli.telefono || '—' }}</td>
                                    <td class="py-2.5 text-center font-bold text-[#221BE7]">
                                        {{ cli.total_visitas }}
                                    </td>
                                    <td class="py-2.5 text-right font-semibold text-[#1A1A1A]">
                                        {{ formatMoney(cli.total_consumido) }}
                                    </td>
                                    <td class="py-2.5 text-right text-[#757575]">{{ cli.ultima_visita || '—' }}</td>
                                </tr>
                                <tr v-if="taller.clientes_frecuentes.length === 0">
                                    <td colspan="6" class="py-6 text-center text-xs text-[#757575]">
                                        No se registraron atenciones a clientes en este rango.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 3: Balance Fiscal de IVA -->
            <div v-else-if="currentTab === 'iva'" class="space-y-6">
                <!-- Resumen Débito vs Crédito Fiscal -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <!-- Débito Fiscal -->
                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 flex flex-col justify-between">
                        <div>
                            <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                Débito Fiscal (Ventas)
                            </span>
                            <p class="text-2xl font-extrabold text-[#1A1A1A] mt-2">
                                {{ formatMoney(reporte.iva_resumen.debito_fiscal.total_debito) }}
                            </p>
                            <p class="text-xs text-[#757575] mt-1">IVA generado por ventas y servicios</p>
                        </div>
                        <div class="space-y-1.5 pt-4 border-t border-[#E5E5E5] mt-4 text-xs">
                            <div class="flex justify-between">
                                <span class="text-[#757575]">IVA 10%:</span>
                                <span class="font-semibold text-[#1A1A1A]">{{ formatMoney(reporte.iva_resumen.debito_fiscal.iva_10) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-[#757575]">IVA 5%:</span>
                                <span class="font-semibold text-[#1A1A1A]">{{ formatMoney(reporte.iva_resumen.debito_fiscal.iva_5) }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Crédito Fiscal -->
                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 flex flex-col justify-between">
                        <div>
                            <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                Crédito Fiscal (Compras y Gastos)
                            </span>
                            <p class="text-2xl font-extrabold text-[#1A1A1A] mt-2">
                                {{ formatMoney(reporte.iva_resumen.credito_fiscal.total_credito) }}
                            </p>
                            <p class="text-xs text-[#757575] mt-1">IVA deducible de facturas de egreso</p>
                        </div>
                        <div class="space-y-1.5 pt-4 border-t border-[#E5E5E5] mt-4 text-xs">
                            <div class="flex justify-between">
                                <span class="text-[#757575]">IVA Compras Mercadería:</span>
                                <span class="font-semibold text-[#1A1A1A]">{{ formatMoney(reporte.iva_resumen.credito_fiscal.compras_iva) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-[#757575]">IVA Gastos Operativos:</span>
                                <span class="font-semibold text-[#1A1A1A]">{{ formatMoney(reporte.iva_resumen.credito_fiscal.gastos_iva) }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Saldo Técnico Resultante -->
                    <div
                        class="rounded-2xl border p-6 flex flex-col justify-between"
                        :class="reporte.iva_resumen.saldo_tecnico > 0
                            ? 'border-amber-200 bg-amber-50/50'
                            : 'border-emerald-200 bg-emerald-50/50'"
                    >
                        <div>
                            <span
                                class="text-xs font-bold uppercase tracking-wider"
                                :class="reporte.iva_resumen.saldo_tecnico > 0 ? 'text-amber-800' : 'text-emerald-800'"
                            >
                                Saldo Técnico de IVA
                            </span>
                            <p
                                class="text-2xl font-extrabold mt-2 tracking-tight"
                                :class="reporte.iva_resumen.saldo_tecnico > 0 ? 'text-amber-700' : 'text-emerald-700'"
                            >
                                {{ formatMoney(Math.abs(reporte.iva_resumen.saldo_tecnico)) }}
                            </p>
                            <p class="text-xs text-[#757575] mt-1">
                                {{ reporte.iva_resumen.saldo_tecnico > 0 ? 'Monto a pagar al fisco (DNIT)' : 'Crédito fiscal a favor para el próximo mes' }}
                            </p>
                        </div>
                        <div class="pt-4 border-t border-[#E5E5E5] mt-4 text-xs font-semibold">
                            <span
                                class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs"
                                :class="reporte.iva_resumen.saldo_tecnico > 0 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'"
                            >
                                {{ reporte.iva_resumen.saldo_tecnico > 0 ? '⚠ Saldo a Pagar' : '✓ Saldo a Favor' }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Detalle de Bases Imponibles Tributarias -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-4">
                    <h3 class="text-base font-bold text-[#1A1A1A]">
                        Discriminación de Bases Imponibles en Ventas
                    </h3>
                    <p class="text-xs text-[#757575]">Desglose de montos gravados para la confección del formulario 120 (IVA General)</p>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-2">
                        <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4 text-xs">
                            <span class="text-[#757575]">Operaciones Gravadas al 10%:</span>
                            <p class="text-lg font-bold text-[#1A1A1A] mt-1">
                                {{ formatMoney(reporte.iva_resumen.debito_fiscal.gravado_10) }}
                            </p>
                            <p class="text-[11px] text-[#221BE7] font-semibold mt-1">
                                IVA Liquidado: {{ formatMoney(reporte.iva_resumen.debito_fiscal.iva_10) }}
                            </p>
                        </div>
                        <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4 text-xs">
                            <span class="text-[#757575]">Operaciones Gravadas al 5%:</span>
                            <p class="text-lg font-bold text-[#1A1A1A] mt-1">
                                {{ formatMoney(reporte.iva_resumen.debito_fiscal.gravado_5) }}
                            </p>
                            <p class="text-[11px] text-[#221BE7] font-semibold mt-1">
                                IVA Liquidado: {{ formatMoney(reporte.iva_resumen.debito_fiscal.iva_5) }}
                            </p>
                        </div>
                        <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4 text-xs">
                            <span class="text-[#757575]">Operaciones Exentas:</span>
                            <p class="text-lg font-bold text-[#1A1A1A] mt-1">
                                {{ formatMoney(reporte.iva_resumen.debito_fiscal.exento) }}
                            </p>
                            <p class="text-[11px] text-[#757575] font-medium mt-1">
                                Tasa 0%
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
