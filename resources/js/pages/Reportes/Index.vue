<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import DonutChart, { type DonutSegment } from '../../components/Reportes/DonutChart.vue';
import TrendBarChart, { type TrendBarItem } from '../../components/Reportes/TrendBarChart.vue';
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

interface TopProductoItem {
    producto_id: number;
    nombre: string;
    marca: string;
    codigo_sku: string;
    medida_cubierta: string;
    total_unidades: number;
    total_ingresos_con_iva: number;
    total_ingresos_sin_iva: number;
    total_ingresos: number;
    total_costo_historico: number;
    total_utilidad_sin_iva: number;
    porcentaje_unidades: number;
    porcentaje_ingresos: number;
}

interface TopServicioItem extends RankingServicio {
    total_ingresos: number;
    porcentaje_cantidad: number;
    porcentaje_ingresos: number;
}

interface FormaPagoItem {
    metodo: string;
    label: string;
    cantidad_cobros: number;
    monto: number;
    porcentaje: number;
}

interface ResumenEjecutivoData {
    top_productos: {
        por_unidades: TopProductoItem[];
        por_ingresos: TopProductoItem[];
    };
    top_servicios: {
        por_cantidad: TopServicioItem[];
        por_ingresos: TopServicioItem[];
    };
    formas_pago: {
        total_cobrado: number;
        cantidad_cobros: number;
        items: FormaPagoItem[];
        cuenta_corriente_pendiente: number;
        cuenta_corriente_ordenes: number;
    };
    comparativa: {
        periodo_anterior: { desde: string; hasta: string };
        ingresos_anterior: number;
        utilidad_neta_anterior: number;
        ordenes_anterior: number;
        variacion_ingresos_pct: number | null;
        variacion_utilidad_pct: number | null;
        variacion_ordenes_pct: number | null;
    };
    evolucion_grafica: {
        granularidad: 'dia' | 'mes';
        items: TrendBarItem[];
    };
    kpis_rapidos: {
        ticket_promedio: number;
        productos_monto: number;
        productos_unidades: number;
        servicios_monto: number;
        servicios_unidades: number;
    };
    top_clientes: ClienteFrecuente[];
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
    resumenEjecutivo: ResumenEjecutivoData;
    activeTab: string;
    vista?: 'resumida' | 'completa';
    filtros: {
        fecha_desde: string;
        fecha_hasta: string;
        con_iva: boolean;
        tab: string;
        vista?: 'resumida' | 'completa';
    };
}>();

const currentVista = ref<'resumida' | 'completa'>(props.vista || props.filtros?.vista || 'resumida');
const currentTab = ref(props.activeTab || 'utilidad');
const filterFechaDesde = ref(props.filtros.fecha_desde);
const filterFechaHasta = ref(props.filtros.fecha_hasta);
const filterConIva = ref(props.filtros.con_iva);

// Controles internos de la Vista Resumida
const productSortBy = ref<'unidades' | 'ingresos'>('unidades');
const showAllTopProducts = ref(false);
const serviceSortBy = ref<'cantidad' | 'ingresos'>('cantidad');
const showAllTopServices = ref(false);
const compositionMode = ref<'tipo_item' | 'origen' | 'resultado'>('tipo_item');

const formatMoney = (val: number): string => {
    return 'Gs. ' + new Intl.NumberFormat('es-PY').format(Math.round(val || 0));
};

const formatPct = (val: number): string => {
    return (val || 0).toFixed(1) + '%';
};

const formatVariation = (pct: number | null | undefined): string => {
    if (pct === null || pct === undefined) return 'Sin base previa';
    const sign = pct > 0 ? '+' : '';
    return `${sign}${pct.toFixed(1)}%`;
};

const applyFilters = () => {
    router.get('/reportes', {
        fecha_desde: filterFechaDesde.value,
        fecha_hasta: filterFechaHasta.value,
        con_iva: filterConIva.value ? '1' : '0',
        tab: currentTab.value,
        vista: currentVista.value,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
};

const changeVista = (vista: 'resumida' | 'completa', tabOverride?: string) => {
    currentVista.value = vista;
    if (tabOverride) {
        currentTab.value = tabOverride;
    }
    applyFilters();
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

const paymentColor = (metodo: string): string => {
    switch (metodo) {
        case 'efectivo':
            return '#10B981';
        case 'transferencia':
            return '#221BE7';
        case 'pos_debito':
            return '#06B6D4';
        case 'pos_credito':
            return '#8B5CF6';
        case 'qr':
            return '#F59E0B';
        case 'cheque':
            return '#64748B';
        default:
            return '#EC4899';
    }
};

const paymentSegments = computed<DonutSegment[]>(() => {
    return (props.resumenEjecutivo?.formas_pago?.items || []).map((item) => ({
        key: item.metodo,
        label: item.label,
        value: item.monto,
        color: paymentColor(item.metodo),
        subtitle: `${item.cantidad_cobros} ${item.cantidad_cobros === 1 ? 'cobro' : 'cobros'}`,
    }));
});

const compositionSegments = computed<DonutSegment[]>(() => {
    if (compositionMode.value === 'tipo_item') {
        const kpis = props.resumenEjecutivo?.kpis_rapidos;
        return [
            {
                key: 'productos',
                label: 'Productos / Cubiertas',
                value: kpis?.productos_monto || 0,
                color: '#221BE7',
                subtitle: `${kpis?.productos_unidades || 0} unidades`,
            },
            {
                key: 'servicios',
                label: 'Servicios de Taller',
                value: kpis?.servicios_monto || 0,
                color: '#10B981',
                subtitle: `${kpis?.servicios_unidades || 0} ejecuciones`,
            },
        ];
    }

    if (compositionMode.value === 'origen') {
        const originColors: Record<string, string> = {
            taller: '#221BE7',
            mostrador: '#F59E0B',
            caja_rapida: '#06B6D4',
        };
        return (props.reporte.ingresos_desglose.por_origen || []).map((orig) => ({
            key: orig.origen,
            label: origenLabel(orig.origen),
            value: filterConIva.value ? orig.total_con_iva : orig.total_sin_iva,
            color: originColors[orig.origen] || '#64748B',
            subtitle: `${orig.cantidad} órdenes`,
        }));
    }

    const res = props.reporte.resumen;
    return [
        {
            key: 'cmv',
            label: 'Costo Mercadería (CMV)',
            value: Math.max(0, res.cmv_total),
            color: '#64748B',
        },
        {
            key: 'gastos',
            label: 'Gastos OPEX',
            value: Math.max(0, res.gastos_operativos_totales),
            color: '#F59E0B',
        },
        {
            key: 'sueldos',
            label: 'Sueldos y Comisiones',
            value: Math.max(0, res.sueldos_totales),
            color: '#8B5CF6',
        },
        {
            key: 'utilidad',
            label: 'Utilidad Neta',
            value: Math.max(0, res.utilidad_neta),
            color: '#10B981',
        },
    ];
});

const visibleTopProducts = computed<TopProductoItem[]>(() => {
    const list =
        productSortBy.value === 'unidades'
            ? props.resumenEjecutivo?.top_productos?.por_unidades || []
            : props.resumenEjecutivo?.top_productos?.por_ingresos || [];
    return showAllTopProducts.value ? list : list.slice(0, 3);
});

const maxTopProductMetric = computed(() => {
    const first = visibleTopProducts.value[0];
    if (!first) return 1;
    return productSortBy.value === 'unidades'
        ? Math.max(1, first.total_unidades)
        : Math.max(1, first.total_ingresos);
});

const visibleTopServices = computed<TopServicioItem[]>(() => {
    const list =
        serviceSortBy.value === 'cantidad'
            ? props.resumenEjecutivo?.top_servicios?.por_cantidad || []
            : props.resumenEjecutivo?.top_servicios?.por_ingresos || [];
    return showAllTopServices.value ? list : list.slice(0, 3);
});

const maxTopServiceMetric = computed(() => {
    const first = visibleTopServices.value[0];
    if (!first) return 1;
    return serviceSortBy.value === 'cantidad'
        ? Math.max(1, first.total_cantidad)
        : Math.max(1, first.total_ingresos);
});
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

                    <!-- Conmutadores: Modo de Vista + Con IVA / Sin IVA -->
                    <div class="flex flex-wrap items-start md:items-end justify-end gap-4 w-full md:w-auto">
                        <div class="flex flex-col items-start md:items-end gap-1.5">
                            <span class="text-xs font-semibold text-[#757575] uppercase tracking-wider">
                                Modo de Vista
                            </span>
                            <div class="inline-flex rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-1">
                                <button
                                    type="button"
                                    @click="changeVista('resumida')"
                                    class="inline-flex items-center gap-1.5 rounded-lg px-3.5 py-1.5 text-xs font-semibold transition-colors"
                                    :class="currentVista === 'resumida' ? 'bg-[#221BE7] text-white shadow-xs' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                >
                                    <AppIcon name="pie-chart" class-name="h-3.5 w-3.5" />
                                    <span>Vista Resumida</span>
                                </button>
                                <button
                                    type="button"
                                    @click="changeVista('completa')"
                                    class="inline-flex items-center gap-1.5 rounded-lg px-3.5 py-1.5 text-xs font-semibold transition-colors"
                                    :class="currentVista === 'completa' ? 'bg-[#221BE7] text-white shadow-xs' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                >
                                    <AppIcon name="bar-chart" class-name="h-3.5 w-3.5" />
                                    <span>Vista Completa</span>
                                </button>
                            </div>
                        </div>

                        <div class="flex flex-col items-start md:items-end gap-1.5">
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

            <!-- ========================================================= -->
            <!-- MODO 1: VISTA RESUMIDA VISUAL (LECTURA RÁPIDA)            -->
            <!-- ========================================================= -->
            <div v-if="currentVista === 'resumida'" class="space-y-6">
                <!-- 4 Tarjetas KPI Compactas -->
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <!-- 1. Ingresos + Comparativa -->
                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">
                                    Ingresos del Período
                                </span>
                                <span
                                    v-if="resumenEjecutivo.comparativa.variacion_ingresos_pct !== null"
                                    class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="resumenEjecutivo.comparativa.variacion_ingresos_pct >= 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700'"
                                >
                                    {{ resumenEjecutivo.comparativa.variacion_ingresos_pct >= 0 ? '▲' : '▼' }}
                                    {{ formatVariation(resumenEjecutivo.comparativa.variacion_ingresos_pct) }}
                                </span>
                                <span v-else class="rounded-full bg-[#F5F5F5] px-2 py-0.5 text-[10px] font-semibold text-[#757575]">
                                    Sin base previa
                                </span>
                            </div>
                            <p class="mt-2 text-2xl font-extrabold text-[#1A1A1A]">
                                {{ formatMoney(reporte.resumen.ingresos_totales) }}
                            </p>
                        </div>
                        <p class="mt-3 border-t border-[#E5E5E5]/60 pt-2.5 text-[11px] text-[#757575]">
                            <strong class="text-[#1A1A1A]">{{ reporte.ingresos_desglose.cantidad_ordenes }}</strong> operaciones
                            <span v-if="resumenEjecutivo.comparativa.ingresos_anterior > 0">
                                &bull; Ant: {{ formatMoney(resumenEjecutivo.comparativa.ingresos_anterior) }}
                            </span>
                        </p>
                    </div>

                    <!-- 2. Utilidad Neta + Comparativa -->
                    <div
                        class="rounded-2xl border p-5 flex flex-col justify-between"
                        :class="reporte.resumen.utilidad_neta >= 0 ? 'border-emerald-200 bg-emerald-50/40' : 'border-red-200 bg-red-50/40'"
                    >
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <span
                                    class="text-[11px] font-bold uppercase tracking-wider"
                                    :class="reporte.resumen.utilidad_neta >= 0 ? 'text-emerald-800' : 'text-red-800'"
                                >
                                    Utilidad Neta Real
                                </span>
                                <span
                                    v-if="resumenEjecutivo.comparativa.variacion_utilidad_pct !== null"
                                    class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="resumenEjecutivo.comparativa.variacion_utilidad_pct >= 0 ? 'bg-emerald-200 text-emerald-900' : 'bg-red-200 text-red-800'"
                                >
                                    {{ resumenEjecutivo.comparativa.variacion_utilidad_pct >= 0 ? '▲' : '▼' }}
                                    {{ formatVariation(resumenEjecutivo.comparativa.variacion_utilidad_pct) }}
                                </span>
                            </div>
                            <p
                                class="mt-2 text-2xl font-extrabold tracking-tight"
                                :class="reporte.resumen.utilidad_neta >= 0 ? 'text-emerald-700' : 'text-red-700'"
                            >
                                {{ formatMoney(reporte.resumen.utilidad_neta) }}
                            </p>
                        </div>
                        <p class="mt-3 border-t border-[#E5E5E5]/60 pt-2.5 text-[11px] text-[#757575]">
                            Margen neto:
                            <strong :class="reporte.resumen.utilidad_neta >= 0 ? 'text-emerald-800' : 'text-red-800'">
                                {{ formatPct(reporte.resumen.margen_neto_porcentaje) }}
                            </strong>
                            &bull; Bruta: {{ formatPct(reporte.resumen.margen_bruto_porcentaje) }}
                        </p>
                    </div>

                    <!-- 3. Ticket Promedio y Recaudación -->
                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">
                                    Ticket Promedio
                                </span>
                                <div class="flex h-7 w-7 items-center justify-center rounded-lg bg-[#ecebfe] text-[#221BE7]">
                                    <AppIcon name="trending-up" class-name="h-4 w-4" />
                                </div>
                            </div>
                            <p class="mt-2 text-2xl font-extrabold text-[#221BE7]">
                                {{ formatMoney(resumenEjecutivo.kpis_rapidos.ticket_promedio) }}
                            </p>
                        </div>
                        <p class="mt-3 border-t border-[#E5E5E5]/60 pt-2.5 text-[11px] text-[#757575]">
                            Cobrado en caja:
                            <strong class="text-[#1A1A1A]">{{ formatMoney(resumenEjecutivo.formas_pago.total_cobrado) }}</strong>
                        </p>
                    </div>

                    <!-- 4. Posición de IVA -->
                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">
                                    Posición de IVA
                                </span>
                                <span
                                    class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="reporte.iva_resumen.saldo_tecnico > 0 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'"
                                >
                                    {{ reporte.iva_resumen.saldo_tecnico > 0 ? 'A Pagar' : 'A Favor' }}
                                </span>
                            </div>
                            <p
                                class="mt-2 text-2xl font-extrabold"
                                :class="reporte.iva_resumen.saldo_tecnico > 0 ? 'text-amber-700' : 'text-emerald-700'"
                            >
                                {{ formatMoney(Math.abs(reporte.iva_resumen.saldo_tecnico)) }}
                            </p>
                        </div>
                        <div class="mt-3 border-t border-[#E5E5E5]/60 pt-2.5 flex items-center justify-between text-[11px]">
                            <span class="text-[#757575]">Déb. {{ formatMoney(reporte.iva_resumen.debito_fiscal.total_debito) }}</span>
                            <button
                                type="button"
                                class="font-bold text-[#221BE7] hover:underline"
                                @click="changeVista('completa', 'iva')"
                            >
                                Ver IVA &rarr;
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Fila de Gráficos "Tipo Pizza" (2 columnas) -->
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <!-- Gráfico 1: Formas de Pago -->
                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h3 class="text-base font-bold text-[#1A1A1A]">
                                    Formas de Pago
                                </h3>
                                <p class="text-xs text-[#757575]">
                                    Distribución de cobros confirmados en caja ({{ resumenEjecutivo.formas_pago.cantidad_cobros }} recibos)
                                </p>
                            </div>
                            <span class="rounded-xl bg-[#F5F5F5] px-2.5 py-1 text-xs font-bold text-[#1A1A1A]">
                                {{ formatMoney(resumenEjecutivo.formas_pago.total_cobrado) }}
                            </span>
                        </div>

                        <DonutChart
                            :segments="paymentSegments"
                            center-label="Cobrado"
                            empty-text="No se registraron cobros confirmados en este período."
                            :format-value="formatMoney"
                        />

                        <div
                            v-if="resumenEjecutivo.formas_pago.cuenta_corriente_pendiente > 0"
                            class="flex items-center justify-between rounded-xl border border-amber-200 bg-amber-50/70 px-3.5 py-2.5 text-xs"
                        >
                            <span class="font-medium text-amber-900">
                                ⏳ Pendiente / Cuenta Corriente del período ({{ resumenEjecutivo.formas_pago.cuenta_corriente_ordenes }} órd.)
                            </span>
                            <strong class="text-amber-800">
                                {{ formatMoney(resumenEjecutivo.formas_pago.cuenta_corriente_pendiente) }}
                            </strong>
                        </div>
                    </div>

                    <!-- Gráfico 2: Composición (Prod vs Serv / Canales / Resultado) -->
                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-5">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h3 class="text-base font-bold text-[#1A1A1A]">
                                    Composición del Negocio
                                </h3>
                                <p class="text-xs text-[#757575]">
                                    Participación proporcional según el criterio elegido
                                </p>
                            </div>

                            <div class="inline-flex rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-0.5 text-[11px]">
                                <button
                                    type="button"
                                    class="rounded-lg px-2.5 py-1 font-bold transition"
                                    :class="compositionMode === 'tipo_item' ? 'bg-white text-[#221BE7] shadow-2xs' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                    @click="compositionMode = 'tipo_item'"
                                >
                                    Prod. / Serv.
                                </button>
                                <button
                                    type="button"
                                    class="rounded-lg px-2.5 py-1 font-bold transition"
                                    :class="compositionMode === 'origen' ? 'bg-white text-[#221BE7] shadow-2xs' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                    @click="compositionMode = 'origen'"
                                >
                                    Canales
                                </button>
                                <button
                                    type="button"
                                    class="rounded-lg px-2.5 py-1 font-bold transition"
                                    :class="compositionMode === 'resultado' ? 'bg-white text-[#221BE7] shadow-2xs' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                    @click="compositionMode = 'resultado'"
                                >
                                    Resultado
                                </button>
                            </div>
                        </div>

                        <DonutChart
                            :segments="compositionSegments"
                            :center-label="compositionMode === 'resultado' ? 'Distribución' : 'Total'"
                            empty-text="Sin datos registrados en este período."
                            :format-value="formatMoney"
                        />
                    </div>
                </div>

                <!-- Fila de Rankings Top 3 (2 columnas) -->
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <!-- Top 3 Productos Más Vendidos -->
                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h3 class="text-base font-bold text-[#1A1A1A]">
                                    🏆 {{ showAllTopProducts ? 'Top 10' : 'Top 3' }} Productos Más Vendidos
                                </h3>
                                <p class="text-xs text-[#757575]">
                                    Ranking real por producto en ventas completadas
                                </p>
                            </div>

                            <div class="flex items-center gap-2">
                                <div class="inline-flex rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-0.5 text-[11px]">
                                    <button
                                        type="button"
                                        class="rounded-lg px-2.5 py-1 font-bold transition"
                                        :class="productSortBy === 'unidades' ? 'bg-white text-[#221BE7] shadow-2xs' : 'text-[#757575]'"
                                        @click="productSortBy = 'unidades'"
                                    >
                                        Unidades
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg px-2.5 py-1 font-bold transition"
                                        :class="productSortBy === 'ingresos' ? 'bg-white text-[#221BE7] shadow-2xs' : 'text-[#757575]'"
                                        @click="productSortBy = 'ingresos'"
                                    >
                                        Gs.
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div v-if="visibleTopProducts.length > 0" class="space-y-3">
                            <div
                                v-for="(prod, idx) in visibleTopProducts"
                                :key="prod.producto_id"
                                class="rounded-xl border border-[#E5E5E5] bg-[#FAFAFA] p-3.5 space-y-2"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <div class="flex items-start gap-2.5 min-w-0">
                                        <span
                                            class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-xs font-extrabold"
                                            :class="
                                                idx === 0
                                                    ? 'bg-amber-400 text-amber-950'
                                                    : idx === 1
                                                        ? 'bg-neutral-300 text-neutral-900'
                                                        : idx === 2
                                                            ? 'bg-orange-200 text-orange-950'
                                                            : 'bg-white border border-[#E5E5E5] text-[#757575]'
                                            "
                                        >
                                            {{ idx + 1 }}
                                        </span>
                                        <div class="min-w-0">
                                            <p class="truncate text-xs font-extrabold text-[#1A1A1A]" :title="prod.nombre">
                                                {{ prod.nombre }}
                                            </p>
                                            <p class="text-[11px] text-[#757575]">
                                                <span v-if="prod.marca">{{ prod.marca }}</span>
                                                <span v-if="prod.medida_cubierta"> &bull; {{ prod.medida_cubierta }}</span>
                                                <span v-if="!prod.marca && !prod.medida_cubierta && prod.codigo_sku">{{ prod.codigo_sku }}</span>
                                            </p>
                                        </div>
                                    </div>

                                    <div class="shrink-0 text-right">
                                        <p class="text-xs font-extrabold text-[#221BE7]">
                                            {{ prod.total_unidades }} unid.
                                        </p>
                                        <p class="text-[11px] font-bold text-[#1A1A1A]">
                                            {{ formatMoney(prod.total_ingresos) }}
                                        </p>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2">
                                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-[#E5E5E5]">
                                        <div
                                            class="h-full rounded-full bg-[#221BE7] transition-all duration-300"
                                            :style="{
                                                width: `${Math.max(6, Math.round(((productSortBy === 'unidades' ? prod.total_unidades : prod.total_ingresos) / maxTopProductMetric) * 100))}%`,
                                            }"
                                        ></div>
                                    </div>
                                    <span class="w-11 text-right text-[10px] font-bold text-[#757575]">
                                        {{ formatPct(productSortBy === 'unidades' ? prod.porcentaje_unidades : prod.porcentaje_ingresos) }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div v-else class="rounded-xl border border-dashed border-[#E5E5E5] bg-[#FAFAFA] py-10 text-center text-xs text-[#757575]">
                            No se registraron ventas de productos en este período.
                        </div>

                        <div
                            v-if="resumenEjecutivo.top_productos.por_unidades.length > 3"
                            class="flex items-center justify-between border-t border-[#E5E5E5] pt-3 text-xs"
                        >
                            <button
                                type="button"
                                class="font-bold text-[#221BE7] hover:underline"
                                @click="showAllTopProducts = !showAllTopProducts"
                            >
                                {{ showAllTopProducts ? 'Mostrar solo Top 3' : `Ver Top ${resumenEjecutivo.top_productos.por_unidades.length} productos` }}
                            </button>
                            <button
                                type="button"
                                class="font-semibold text-[#757575] hover:text-[#1A1A1A]"
                                @click="changeVista('completa', 'taller')"
                            >
                                Ver rotación completa &rarr;
                            </button>
                        </div>
                    </div>

                    <!-- Top 3 Servicios Más Realizados -->
                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h3 class="text-base font-bold text-[#1A1A1A]">
                                    🔧 {{ showAllTopServices ? 'Top 10' : 'Top 3' }} Servicios de Taller
                                </h3>
                                <p class="text-xs text-[#757575]">
                                    Servicios de mano de obra con mayor demanda
                                </p>
                            </div>

                            <div class="inline-flex rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-0.5 text-[11px]">
                                <button
                                    type="button"
                                    class="rounded-lg px-2.5 py-1 font-bold transition"
                                    :class="serviceSortBy === 'cantidad' ? 'bg-white text-[#221BE7] shadow-2xs' : 'text-[#757575]'"
                                    @click="serviceSortBy = 'cantidad'"
                                >
                                    Cantidad
                                </button>
                                <button
                                    type="button"
                                    class="rounded-lg px-2.5 py-1 font-bold transition"
                                    :class="serviceSortBy === 'ingresos' ? 'bg-white text-[#221BE7] shadow-2xs' : 'text-[#757575]'"
                                    @click="serviceSortBy = 'ingresos'"
                                >
                                    Gs.
                                </button>
                            </div>
                        </div>

                        <div v-if="visibleTopServices.length > 0" class="space-y-3">
                            <div
                                v-for="(serv, idx) in visibleTopServices"
                                :key="serv.servicio_id"
                                class="rounded-xl border border-[#E5E5E5] bg-[#FAFAFA] p-3.5 space-y-2"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <div class="flex items-start gap-2.5 min-w-0">
                                        <span
                                            class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-xs font-extrabold"
                                            :class="
                                                idx === 0
                                                    ? 'bg-emerald-500 text-white'
                                                    : idx === 1
                                                        ? 'bg-emerald-200 text-emerald-950'
                                                        : idx === 2
                                                            ? 'bg-teal-100 text-teal-900'
                                                            : 'bg-white border border-[#E5E5E5] text-[#757575]'
                                            "
                                        >
                                            {{ idx + 1 }}
                                        </span>
                                        <div class="min-w-0">
                                            <p class="truncate text-xs font-extrabold text-[#1A1A1A]" :title="serv.nombre">
                                                {{ serv.nombre }}
                                            </p>
                                            <p v-if="serv.codigo" class="text-[11px] font-mono text-[#757575]">
                                                Cód: {{ serv.codigo }}
                                            </p>
                                        </div>
                                    </div>

                                    <div class="shrink-0 text-right">
                                        <p class="text-xs font-extrabold text-emerald-700">
                                            {{ serv.total_cantidad }} ejec.
                                        </p>
                                        <p class="text-[11px] font-bold text-[#1A1A1A]">
                                            {{ formatMoney(serv.total_ingresos) }}
                                        </p>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2">
                                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-[#E5E5E5]">
                                        <div
                                            class="h-full rounded-full bg-emerald-500 transition-all duration-300"
                                            :style="{
                                                width: `${Math.max(6, Math.round(((serviceSortBy === 'cantidad' ? serv.total_cantidad : serv.total_ingresos) / maxTopServiceMetric) * 100))}%`,
                                            }"
                                        ></div>
                                    </div>
                                    <span class="w-11 text-right text-[10px] font-bold text-[#757575]">
                                        {{ formatPct(serviceSortBy === 'cantidad' ? serv.porcentaje_cantidad : serv.porcentaje_ingresos) }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div v-else class="rounded-xl border border-dashed border-[#E5E5E5] bg-[#FAFAFA] py-10 text-center text-xs text-[#757575]">
                            No se registraron servicios de mano de obra en este período.
                        </div>

                        <div
                            v-if="resumenEjecutivo.top_servicios.por_cantidad.length > 3"
                            class="flex items-center justify-between border-t border-[#E5E5E5] pt-3 text-xs"
                        >
                            <button
                                type="button"
                                class="font-bold text-[#221BE7] hover:underline"
                                @click="showAllTopServices = !showAllTopServices"
                            >
                                {{ showAllTopServices ? 'Mostrar solo Top 3' : `Ver Top ${resumenEjecutivo.top_servicios.por_cantidad.length} servicios` }}
                            </button>
                            <button
                                type="button"
                                class="font-semibold text-[#757575] hover:text-[#1A1A1A]"
                                @click="changeVista('completa', 'taller')"
                            >
                                Ver detalle taller &rarr;
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Fila Inferior: Evolución de Ventas + Top 3 Clientes -->
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                    <div class="lg:col-span-8 rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-4">
                        <div>
                            <h3 class="text-base font-bold text-[#1A1A1A]">
                                Evolución de Ingresos y Utilidad Neta
                            </h3>
                            <p class="text-xs text-[#757575]">
                                Comportamiento del período seleccionado ({{ filtros.fecha_desde }} al {{ filtros.fecha_hasta }})
                            </p>
                        </div>

                        <TrendBarChart
                            :items="resumenEjecutivo.evolucion_grafica.items"
                            :granularidad="resumenEjecutivo.evolucion_grafica.granularidad"
                            :format-value="formatMoney"
                        />
                    </div>

                    <div class="lg:col-span-4 rounded-2xl border border-[#E5E5E5] bg-white p-6 flex flex-col justify-between space-y-4">
                        <div class="space-y-4">
                            <div>
                                <h3 class="text-base font-bold text-[#1A1A1A]">
                                    Top 3 Clientes
                                </h3>
                                <p class="text-xs text-[#757575]">Mayor frecuencia y facturación</p>
                            </div>

                            <div v-if="resumenEjecutivo.top_clientes.length > 0" class="space-y-2.5">
                                <div
                                    v-for="(cli, idx) in resumenEjecutivo.top_clientes"
                                    :key="cli.cliente_id"
                                    class="flex items-center justify-between gap-2 rounded-xl border border-[#E5E5E5] bg-[#FAFAFA] p-3 text-xs"
                                >
                                    <div class="min-w-0">
                                        <p class="truncate font-bold text-[#1A1A1A]">
                                            {{ idx + 1 }}. {{ cli.nombre_razon_social }}
                                        </p>
                                        <p class="text-[10px] text-[#757575]">
                                            {{ cli.total_visitas }} {{ cli.total_visitas === 1 ? 'visita' : 'visitas' }}
                                        </p>
                                    </div>
                                    <span class="shrink-0 font-extrabold text-[#221BE7]">
                                        {{ formatMoney(cli.total_consumido) }}
                                    </span>
                                </div>
                            </div>
                            <div v-else class="rounded-xl border border-dashed border-[#E5E5E5] bg-[#FAFAFA] py-8 text-center text-xs text-[#757575]">
                                Sin atenciones registradas.
                            </div>
                        </div>

                        <button
                            type="button"
                            class="w-full rounded-xl border border-[#221BE7]/30 bg-[#221BE7]/5 px-4 py-2.5 text-xs font-bold text-[#221BE7] transition hover:bg-[#221BE7]/10"
                            @click="changeVista('completa', 'utilidad')"
                        >
                            Ver Reporte Completo Detallado &rarr;
                        </button>
                    </div>
                </div>
            </div>

            <!-- ========================================================= -->
            <!-- MODO 2: VISTA COMPLETA DETALLADA (ACTUAL INTACTA)         -->
            <!-- ========================================================= -->
            <div v-else class="space-y-8">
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
        </div>
    </AppLayout>
</template>
