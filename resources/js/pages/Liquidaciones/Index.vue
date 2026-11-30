<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import Pagination from '../../components/ui/Pagination.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { CommissionCalculationResult, Empleado, LiquidacionSalario, PaginatedData, SesionCaja } from '../../types';

const props = defineProps<{
    liquidaciones: PaginatedData<LiquidacionSalario>;
    empleados: Empleado[];
    sesion_activa: SesionCaja | null;
    tipos: Array<{ value: string; label: string }>;
    metodos_pago: Array<{ value: string; label: string }>;
    filters: {
        search?: string;
        empleado_id?: number | null;
        tipo?: string | null;
        metodo_pago?: string | null;
        periodo_anio: number;
        periodo_mes: number;
    };
    stats: {
        total_liquidado: number;
        total_sueldos: number;
        total_adelantos: number;
        total_comisiones: number;
    };
}>();

const formatGs = (val: number | string | null | undefined) => {
    return new Intl.NumberFormat('es-PY', {
        style: 'currency',
        currency: 'PYG',
        maximumFractionDigits: 0,
    }).format(Number(val || 0));
};

const formatDate = (isoStr: string | null | undefined) => {
    if (!isoStr) return '-';
    return new Date(isoStr).toLocaleDateString('es-PY', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    });
};

const monthNames = [
    'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
    'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
];

// --- Filtros reactivos ---
const filterSearch = ref(props.filters.search || '');
const filterEmpleado = ref(props.filters.empleado_id ? String(props.filters.empleado_id) : '');
const filterTipo = ref(props.filters.tipo || '');
const filterMetodo = ref(props.filters.metodo_pago || '');
const filterAnio = ref(props.filters.periodo_anio || new Date().getFullYear());
const filterMes = ref(props.filters.periodo_mes || new Date().getMonth() + 1);

let debounceTimeout: ReturnType<typeof setTimeout> | null = null;
const applyFilters = () => {
    if (debounceTimeout) clearTimeout(debounceTimeout);
    debounceTimeout = setTimeout(() => {
        router.get(
            '/liquidaciones',
            {
                search: filterSearch.value || undefined,
                empleado_id: filterEmpleado.value || undefined,
                tipo: filterTipo.value || undefined,
                metodo_pago: filterMetodo.value || undefined,
                periodo_anio: filterAnio.value || undefined,
                periodo_mes: filterMes.value || undefined,
            },
            { preserveState: true, replace: true }
        );
    }, 300);
};

watch([filterSearch, filterEmpleado, filterTipo, filterMetodo, filterAnio, filterMes], () => {
    applyFilters();
});

const resetFilters = () => {
    filterSearch.value = '';
    filterEmpleado.value = '';
    filterTipo.value = '';
    filterMetodo.value = '';
    filterAnio.value = new Date().getFullYear();
    filterMes.value = new Date().getMonth() + 1;
    applyFilters();
};

// --- Modal de Registro de Liquidación ---
const isCreateModalOpen = ref(false);
const liquidationForm = useForm({
    empleado_id: '' as number | string,
    periodo_anio: new Date().getFullYear(),
    periodo_mes: new Date().getMonth() + 1,
    tipo: 'sueldo_mensual' as 'sueldo_mensual' | 'adelanto' | 'comision' | 'aguinaldo' | 'bono',
    fecha_pago: new Date().toISOString().slice(0, 10),
    monto: '' as number | string,
    metodo_pago: 'transferencia',
    sesion_caja_id: props.sesion_activa?.id || ('' as number | string),
    pagar_con_caja_chica: false,
    observaciones: '',
});

const selectedEmpleado = computed(() => {
    return props.empleados.find(e => String(e.id) === String(liquidationForm.empleado_id)) || null;
});

const onEmpleadoChange = () => {
    const emp = selectedEmpleado.value;
    if (!emp) return;

    if (liquidationForm.tipo === 'sueldo_mensual' && Number(emp.salario_base) > 0) {
        liquidationForm.monto = emp.salario_base;
    }
};

const onTipoChange = () => {
    const emp = selectedEmpleado.value;
    if (!emp) return;

    if (liquidationForm.tipo === 'sueldo_mensual' && Number(emp.salario_base) > 0) {
        liquidationForm.monto = emp.salario_base;
    } else if (liquidationForm.tipo === 'adelanto' && Number(emp.salario_base) > 0) {
        liquidationForm.monto = Math.round(Number(emp.salario_base) * 0.4);
    } else if (liquidationForm.tipo === 'comision') {
        fetchCommissionPreview();
    }
};

const openCreateModal = () => {
    liquidationForm.reset();
    liquidationForm.periodo_anio = Number(filterAnio.value) || new Date().getFullYear();
    liquidationForm.periodo_mes = Number(filterMes.value) || new Date().getMonth() + 1;
    liquidationForm.fecha_pago = new Date().toISOString().slice(0, 10);
    liquidationForm.metodo_pago = 'transferencia';
    liquidationForm.sesion_caja_id = props.sesion_activa?.id || '';
    liquidationForm.pagar_con_caja_chica = false;
    isCreateModalOpen.value = true;
};

const submitLiquidation = () => {
    liquidationForm.post('/liquidaciones', {
        preserveScroll: true,
        onSuccess: () => {
            isCreateModalOpen.value = false;
            liquidationForm.reset();
        },
    });
};

// --- Calculadora de Comisiones ---
const isCommissionModalOpen = ref(false);
const commissionEmployeeId = ref<number | string>('');
const commissionAnio = ref(new Date().getFullYear());
const commissionMes = ref(new Date().getMonth() + 1);
const commissionLoading = ref(false);
const commissionData = ref<CommissionCalculationResult | null>(null);

const fetchCommissionPreview = async () => {
    const empId = isCommissionModalOpen.value ? commissionEmployeeId.value : liquidationForm.empleado_id;
    const anio = isCommissionModalOpen.value ? commissionAnio.value : liquidationForm.periodo_anio;
    const mes = isCommissionModalOpen.value ? commissionMes.value : liquidationForm.periodo_mes;

    if (!empId) return;

    commissionLoading.value = true;
    try {
        const response = await fetch(`/liquidaciones/comisiones/calcular?empleado_id=${empId}&periodo_anio=${anio}&periodo_mes=${mes}`);
        if (response.ok) {
            const data: CommissionCalculationResult = await response.json();
            commissionData.value = data;
            if (isCreateModalOpen.value && liquidationForm.tipo === 'comision') {
                liquidationForm.monto = data.comision_pendiente;
            }
        }
    } catch {
        // error handling
    } finally {
        commissionLoading.value = false;
    }
};

const openCommissionCalculator = () => {
    commissionEmployeeId.value = props.empleados.length > 0 ? props.empleados[0].id : '';
    commissionAnio.value = Number(filterAnio.value) || new Date().getFullYear();
    commissionMes.value = Number(filterMes.value) || new Date().getMonth() + 1;
    isCommissionModalOpen.value = true;
    fetchCommissionPreview();
};

const liquidateCommission = () => {
    if (!commissionData.value) return;
    isCommissionModalOpen.value = false;

    liquidationForm.empleado_id = commissionData.value.empleado.id;
    liquidationForm.periodo_anio = commissionData.value.periodo.anio;
    liquidationForm.periodo_mes = commissionData.value.periodo.mes;
    liquidationForm.tipo = 'comision';
    liquidationForm.monto = commissionData.value.comision_pendiente;
    liquidationForm.fecha_pago = new Date().toISOString().slice(0, 10);
    liquidationForm.observaciones = `Comisión de ${commissionData.value.empleado.porcentaje_comision}% sobre ${commissionData.value.cantidad_servicios} servicios de taller.`;
    isCreateModalOpen.value = true;
};
</script>

<template>
    <AppLayout title="Liquidación de Sueldos y Comisiones">
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold tracking-tight text-[#1A1A1A]">
                        Liquidación de Sueldos y Comisiones
                    </h2>
                    <p class="text-sm text-[#757575] mt-1">
                        Control de nómina, adelantos y liquidación de comisiones a mecánicos, gomeros y alineadores.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2.5 text-sm font-medium text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors flex items-center gap-2"
                        @click="openCommissionCalculator"
                    >
                        <AppIcon name="wrench" class-name="h-4 w-4 text-[#757575]" />
                        <span>Calcular Comisiones</span>
                    </button>

                    <button
                        type="button"
                        class="rounded-xl bg-[#221BE7] px-4 py-2.5 text-sm font-medium text-white hover:bg-[#1a14b8] transition-colors flex items-center gap-2"
                        @click="openCreateModal"
                    >
                        <AppIcon name="plus" class-name="h-4 w-4" />
                        <span>Nueva Liquidación</span>
                    </button>
                </div>
            </div>

            <!-- Sesión de Caja Activa Pill -->
            <div
                v-if="sesion_activa"
                class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-emerald-900"
            >
                <div class="flex items-center gap-2.5">
                    <div class="h-2.5 w-2.5 rounded-full bg-emerald-500 animate-pulse" />
                    <div>
                        <span class="font-semibold">{{ sesion_activa.caja?.nombre || 'Caja Abierta' }}</span>
                        <span class="text-emerald-700 ml-1">
                            (Cajero: {{ sesion_activa.cajero?.name || 'Usuario' }})
                        </span>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <span>Efectivo disponible en caja chica:</span>
                    <span class="text-sm font-bold text-emerald-950">
                        {{ formatGs(sesion_activa.saldo_esperado_efectivo) }}
                    </span>
                </div>
            </div>

            <!-- KPIs -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-[#757575]">
                        <span>Total Liquidado</span>
                        <AppIcon name="dollar-sign" class-name="h-4 w-4 text-[#221BE7]" />
                    </div>
                    <p class="mt-3 text-2xl font-bold text-[#1A1A1A]">
                        {{ formatGs(stats.total_liquidado) }}
                    </p>
                    <p class="mt-1 text-xs text-[#757575]">
                        {{ monthNames[filterMes - 1] }} {{ filterAnio }}
                    </p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-[#757575]">
                        <span>Sueldos Mensuales</span>
                        <AppIcon name="user-check" class-name="h-4 w-4 text-emerald-600" />
                    </div>
                    <p class="mt-3 text-2xl font-bold text-emerald-600">
                        {{ formatGs(stats.total_sueldos) }}
                    </p>
                    <p class="mt-1 text-xs text-[#757575]">
                        Salarios base pagados
                    </p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-[#757575]">
                        <span>Adelantos Quincenales</span>
                        <AppIcon name="clock" class-name="h-4 w-4 text-blue-600" />
                    </div>
                    <p class="mt-3 text-2xl font-bold text-blue-600">
                        {{ formatGs(stats.total_adelantos) }}
                    </p>
                    <p class="mt-1 text-xs text-[#757575]">
                        Anticipos a cuenta
                    </p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-[#757575]">
                        <span>Comisiones Taller</span>
                        <AppIcon name="wrench" class-name="h-4 w-4 text-purple-600" />
                    </div>
                    <p class="mt-3 text-2xl font-bold text-purple-600">
                        {{ formatGs(stats.total_comisiones) }}
                    </p>
                    <p class="mt-1 text-xs text-[#757575]">
                        Alineadores y gomeros
                    </p>
                </div>
            </div>

            <!-- Filtros -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4 space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
                    <div class="col-span-1 sm:col-span-2">
                        <label class="block text-xs font-medium text-[#757575] mb-1">Buscar</label>
                        <div class="relative">
                            <input
                                v-model="filterSearch"
                                type="text"
                                placeholder="Nombre o CI de empleado..."
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:outline-none"
                            />
                            <AppIcon name="search" class-name="absolute right-3 top-2.5 h-3.5 w-3.5 text-[#757575]" />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-[#757575] mb-1">Empleado</label>
                        <select
                            v-model="filterEmpleado"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                        >
                            <option value="">Todos los empleados</option>
                            <option v-for="emp in empleados" :key="emp.id" :value="emp.id">
                                {{ emp.nombre_completo }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-[#757575] mb-1">Tipo</label>
                        <select
                            v-model="filterTipo"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                        >
                            <option value="">Todos los tipos</option>
                            <option v-for="t in tipos" :key="t.value" :value="t.value">
                                {{ t.label }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-[#757575] mb-1">Mes</label>
                        <select
                            v-model="filterMes"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                        >
                            <option v-for="(mes, idx) in monthNames" :key="idx + 1" :value="idx + 1">
                                {{ mes }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-[#757575] mb-1">Año</label>
                        <select
                            v-model="filterAnio"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                        >
                            <option v-for="y in [2026, 2025, 2024]" :key="y" :value="y">
                                {{ y }}
                            </option>
                        </select>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-1">
                    <p class="text-xs text-[#757575]">
                        Mostrando <span class="font-semibold text-[#1A1A1A]">{{ liquidaciones.data.length }}</span> registros
                    </p>
                    <button
                        type="button"
                        class="text-xs text-[#757575] hover:text-[#221BE7] underline"
                        @click="resetFilters"
                    >
                        Limpiar filtros
                    </button>
                </div>
            </div>

            <!-- Tabla de Liquidaciones -->
            <div class="overflow-hidden rounded-2xl border border-[#E5E5E5] bg-white">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-[#1A1A1A]">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th class="px-4 py-3">Fecha Pago</th>
                                <th class="px-4 py-3">Empleado</th>
                                <th class="px-4 py-3">Periodo</th>
                                <th class="px-4 py-3">Tipo Liquidación</th>
                                <th class="px-4 py-3">Medio de Pago</th>
                                <th class="px-4 py-3">Detalle / Notas</th>
                                <th class="px-4 py-3 text-right">Monto Liquidado</th>
                                <th class="px-4 py-3">Registrado por</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr v-if="liquidaciones.data.length === 0">
                                <td colspan="8" class="px-4 py-12 text-center text-[#757575]">
                                    <AppIcon name="dollar-sign" class-name="mx-auto h-8 w-8 text-[#B1B1B1] mb-2" />
                                    No se encontraron liquidaciones de sueldo registradas en este periodo.
                                </td>
                            </tr>
                            <tr
                                v-for="liq in liquidaciones.data"
                                :key="liq.id"
                                class="hover:bg-[#F5F5F5]/60 transition-colors"
                            >
                                <td class="px-4 py-3 font-medium whitespace-nowrap">
                                    {{ formatDate(liq.fecha_pago) }}
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-[#1A1A1A]">
                                        {{ liq.empleado?.nombre_completo || 'N/A' }}
                                    </p>
                                    <p class="text-[11px] text-[#757575] capitalize">
                                        {{ liq.empleado?.cargo?.replace('_', ' ') || 'Personal' }} · CI: {{ liq.empleado?.documento_ci }}
                                    </p>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap font-medium text-[#757575]">
                                    {{ monthNames[liq.periodo_mes - 1] }} / {{ liq.periodo_anio }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span
                                        class="inline-flex rounded-full px-2.5 py-0.5 text-[10px] font-semibold"
                                        :class="[
                                            liq.tipo === 'sueldo_mensual'
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : liq.tipo === 'comision'
                                                    ? 'bg-purple-100 text-purple-800'
                                                    : liq.tipo === 'adelanto'
                                                        ? 'bg-blue-100 text-blue-800'
                                                        : 'bg-neutral-100 text-[#1A1A1A]'
                                        ]"
                                    >
                                        {{
                                            liq.tipo === 'sueldo_mensual'
                                                ? 'Sueldo Mensual'
                                                : liq.tipo === 'comision'
                                                    ? 'Comisión Taller'
                                                    : liq.tipo === 'adelanto'
                                                        ? 'Adelanto'
                                                        : liq.tipo
                                        }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <span class="capitalize">{{ liq.metodo_pago.replace('_', ' ') }}</span>
                                        <span
                                            v-if="liq.sesion_caja_id"
                                            class="rounded px-1.5 py-0.5 text-[10px] bg-amber-100 text-amber-800 font-semibold"
                                            title="Debitado de Caja Chica"
                                        >
                                            Caja
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-[#757575] max-w-xs truncate" :title="liq.observaciones || ''">
                                    {{ liq.observaciones || '-' }}
                                </td>
                                <td class="px-4 py-3 text-right font-bold text-[#1A1A1A] whitespace-nowrap">
                                    {{ formatGs(liq.monto) }}
                                </td>
                                <td class="px-4 py-3 text-[#757575] whitespace-nowrap">
                                    {{ liq.creator?.name || 'Sistema' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Paginación -->
                <div class="border-t border-[#E5E5E5] px-4 py-3">
                    <Pagination :links="liquidaciones.links" />
                </div>
            </div>

            <!-- Modal: Nueva Liquidación de Sueldo / Comisión -->
            <Modal :show="isCreateModalOpen" title="Registrar Liquidación de Nómina" max-width="xl" @close="isCreateModalOpen = false">
                <form class="space-y-4" @submit.prevent="submitLiquidation">
                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                            Empleado / Técnico *
                        </label>
                        <select
                            v-model="liquidationForm.empleado_id"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            @change="onEmpleadoChange"
                        >
                            <option value="" disabled>Seleccione un empleado</option>
                            <option v-for="emp in empleados" :key="emp.id" :value="emp.id">
                                {{ emp.nombre_completo }} — {{ emp.cargo?.replace('_', ' ') }} (CI: {{ emp.documento_ci }})
                            </option>
                        </select>
                        <p v-if="liquidationForm.errors.empleado_id" class="mt-1 text-xs text-red-600">
                            {{ liquidationForm.errors.empleado_id }}
                        </p>
                    </div>

                    <!-- Ficha resumen del empleado seleccionado -->
                    <div
                        v-if="selectedEmpleado"
                        class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-xs grid grid-cols-2 sm:grid-cols-3 gap-2"
                    >
                        <div>
                            <span class="text-[#757575] block">Modalidad:</span>
                            <span class="font-semibold capitalize text-[#1A1A1A]">{{ selectedEmpleado.modalidad_pago }}</span>
                        </div>
                        <div>
                            <span class="text-[#757575] block">Salario Base:</span>
                            <span class="font-semibold text-[#1A1A1A]">{{ formatGs(selectedEmpleado.salario_base) }}</span>
                        </div>
                        <div>
                            <span class="text-[#757575] block">% Comisión Servicios:</span>
                            <span class="font-semibold text-purple-700">{{ selectedEmpleado.porcentaje_comision }}%</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Tipo de Pago *
                            </label>
                            <select
                                v-model="liquidationForm.tipo"
                                required
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                                @change="onTipoChange"
                            >
                                <option v-for="t in tipos" :key="t.value" :value="t.value">
                                    {{ t.label }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Mes del Periodo *
                            </label>
                            <select
                                v-model="liquidationForm.periodo_mes"
                                required
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                                @change="onTipoChange"
                            >
                                <option v-for="(mes, idx) in monthNames" :key="idx + 1" :value="idx + 1">
                                    {{ mes }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Año *
                            </label>
                            <select
                                v-model="liquidationForm.periodo_anio"
                                required
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                                @change="onTipoChange"
                            >
                                <option v-for="y in [2026, 2025, 2024]" :key="y" :value="y">
                                    {{ y }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Shortcut para comisiones calculadas -->
                    <div
                        v-if="liquidationForm.tipo === 'comision' && selectedEmpleado"
                        class="rounded-xl border border-purple-200 bg-purple-50 p-3 flex items-center justify-between text-xs text-purple-900"
                    >
                        <div>
                            <p class="font-semibold">Cálculo de Comisión Automático</p>
                            <p class="text-purple-700 mt-0.5">
                                Devengado en {{ monthNames[liquidationForm.periodo_mes - 1] }}:
                                <span class="font-bold">{{ formatGs(commissionData?.comision_generada || 0) }}</span>
                                (Pendiente: {{ formatGs(commissionData?.comision_pendiente || 0) }})
                            </p>
                        </div>
                        <button
                            type="button"
                            class="rounded-lg bg-purple-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-purple-700 transition-colors"
                            :disabled="commissionLoading"
                            @click="fetchCommissionPreview"
                        >
                            {{ commissionLoading ? 'Calculando...' : 'Re-calcular' }}
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Fecha de Pago *
                            </label>
                            <input
                                v-model="liquidationForm.fecha_pago"
                                type="date"
                                required
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Monto a Liquidar (Gs.) *
                            </label>
                            <input
                                v-model="liquidationForm.monto"
                                type="number"
                                min="1"
                                step="any"
                                required
                                placeholder="0"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm font-bold text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            />
                            <p v-if="liquidationForm.errors.monto" class="mt-1 text-xs text-red-600">
                                {{ liquidationForm.errors.monto }}
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Medio de Pago *
                            </label>
                            <select
                                v-model="liquidationForm.metodo_pago"
                                required
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            >
                                <option v-for="m in metodos_pago" :key="m.value" :value="m.value">
                                    {{ m.label }}
                                </option>
                            </select>
                        </div>

                        <!-- Checkbox Caja Chica si es efectivo -->
                        <div v-if="liquidationForm.metodo_pago === 'efectivo'" class="flex items-center pt-5">
                            <label class="flex items-center gap-2 cursor-pointer select-none">
                                <input
                                    v-model="liquidationForm.pagar_con_caja_chica"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                />
                                <span class="text-xs font-medium text-[#1A1A1A]">
                                    Pagar desde Caja Chica
                                </span>
                            </label>
                        </div>
                    </div>

                    <div
                        v-if="liquidationForm.metodo_pago === 'efectivo' && liquidationForm.pagar_con_caja_chica && sesion_activa"
                        class="rounded-xl bg-amber-50 border border-amber-200 p-3 text-xs text-amber-900"
                    >
                        <p class="font-semibold">Salida de Efectivo de Caja Chica:</p>
                        <p class="mt-0.5">
                            Se registrará un egreso por <span class="font-bold">{{ formatGs(liquidationForm.monto || 0) }}</span> en <span class="font-semibold">{{ sesion_activa.caja?.nombre }}</span>.
                        </p>
                        <p class="mt-0.5 text-amber-700">
                            Saldo en caja: {{ formatGs(sesion_activa.saldo_esperado_efectivo) }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                            Observaciones (Opcional)
                        </label>
                        <input
                            v-model="liquidationForm.observaciones"
                            type="text"
                            placeholder="Detalle o referencia del comprobante..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                        />
                    </div>

                    <!-- Footer Buttons -->
                    <div class="mt-6 flex justify-end gap-3 pt-3 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] px-4 py-2.5 text-xs font-medium text-[#757575] hover:bg-[#F5F5F5] transition-colors"
                            @click="isCreateModalOpen = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="liquidationForm.processing"
                            class="rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-semibold text-white hover:bg-[#1a14b8] transition-colors disabled:opacity-50"
                        >
                            {{ liquidationForm.processing ? 'Registrando...' : 'Confirmar Liquidación' }}
                        </button>
                    </div>
                </form>
            </Modal>

            <!-- Modal: Calculadora de Comisiones de Taller -->
            <Modal :show="isCommissionModalOpen" title="Comisiones de Taller (Gomeros y Alineadores)" max-width="2xl" @close="isCommissionModalOpen = false">
                <div class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">Técnico</label>
                            <select
                                v-model="commissionEmployeeId"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                                @change="fetchCommissionPreview"
                            >
                                <option v-for="emp in empleados" :key="emp.id" :value="emp.id">
                                    {{ emp.nombre_completo }} ({{ emp.porcentaje_comision }}%)
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">Mes</label>
                            <select
                                v-model="commissionMes"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                                @change="fetchCommissionPreview"
                            >
                                <option v-for="(m, idx) in monthNames" :key="idx + 1" :value="idx + 1">
                                    {{ m }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">Año</label>
                            <select
                                v-model="commissionAnio"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                                @change="fetchCommissionPreview"
                            >
                                <option v-for="y in [2026, 2025, 2024]" :key="y" :value="y">
                                    {{ y }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Indicador de carga -->
                    <div v-if="commissionLoading" class="py-12 text-center text-xs text-[#757575]">
                        <AppIcon name="clock" class-name="mx-auto h-6 w-6 text-[#221BE7] animate-spin mb-2" />
                        Calculando servicios ejecutados por el técnico...
                    </div>

                    <!-- Resumen de Comisiones -->
                    <div v-else-if="commissionData" class="space-y-4">
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3">
                                <span class="text-[11px] text-[#757575] uppercase font-semibold">Servicios</span>
                                <p class="text-lg font-bold text-[#1A1A1A] mt-1">{{ commissionData.cantidad_servicios }}</p>
                            </div>
                            <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3">
                                <span class="text-[11px] text-[#757575] uppercase font-semibold">Total Neto</span>
                                <p class="text-lg font-bold text-[#1A1A1A] mt-1">{{ formatGs(commissionData.total_servicios_neto) }}</p>
                            </div>
                            <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3">
                                <span class="text-[11px] text-[#757575] uppercase font-semibold">Comisión Total</span>
                                <p class="text-lg font-bold text-purple-700 mt-1">{{ formatGs(commissionData.comision_generada) }}</p>
                            </div>
                            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3">
                                <span class="text-[11px] text-emerald-800 uppercase font-semibold">Saldo a Pagar</span>
                                <p class="text-lg font-bold text-emerald-800 mt-1">{{ formatGs(commissionData.comision_pendiente) }}</p>
                            </div>
                        </div>

                        <!-- Detalle de Servicios Realizados -->
                        <div class="overflow-hidden rounded-xl border border-[#E5E5E5]">
                            <p class="bg-[#F5F5F5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] border-b border-[#E5E5E5]">
                                Servicios ejecutados en pista ({{ commissionData.servicios.length }})
                            </p>
                            <div class="max-h-56 overflow-y-auto">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-neutral-50 text-[10px] text-[#757575] uppercase">
                                        <tr>
                                            <th class="px-3 py-1.5">Orden</th>
                                            <th class="px-3 py-1.5">Fecha</th>
                                            <th class="px-3 py-1.5">Servicio</th>
                                            <th class="px-3 py-1.5 text-right">Neto</th>
                                            <th class="px-3 py-1.5 text-right">Comisión</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-[#E5E5E5]">
                                        <tr v-if="commissionData.servicios.length === 0">
                                            <td colspan="5" class="px-3 py-4 text-center text-[#757575]">
                                                No hay servicios registrados para este técnico en el mes seleccionado.
                                            </td>
                                        </tr>
                                        <tr v-for="s in commissionData.servicios" :key="s.id" class="hover:bg-neutral-50">
                                            <td class="px-3 py-2 font-medium">{{ s.numero_orden }}</td>
                                            <td class="px-3 py-2 text-[#757575]">{{ s.fecha }}</td>
                                            <td class="px-3 py-2 text-[#1A1A1A]">{{ s.descripcion }}</td>
                                            <td class="px-3 py-2 text-right">{{ formatGs(s.subtotal_neto) }}</td>
                                            <td class="px-3 py-2 text-right font-semibold text-purple-700">{{ formatGs(s.comision_item) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="flex items-center justify-between pt-3 border-t border-[#E5E5E5]">
                            <button
                                type="button"
                                class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-medium text-[#757575] hover:bg-[#F5F5F5]"
                                @click="isCommissionModalOpen = false"
                            >
                                Cerrar
                            </button>

                            <button
                                v-if="commissionData.comision_pendiente > 0"
                                type="button"
                                class="rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1a14b8] transition-colors flex items-center gap-1.5"
                                @click="liquidateCommission"
                            >
                                <AppIcon name="plus" class-name="h-4 w-4" />
                                <span>Liquidar Comisión ({{ formatGs(commissionData.comision_pendiente) }})</span>
                            </button>
                        </div>
                    </div>
                </div>
            </Modal>
        </div>
    </AppLayout>
</template>
