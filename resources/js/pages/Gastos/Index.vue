<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import Pagination from '../../components/ui/Pagination.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { CategoriaGasto, GastoOperativo, PaginatedData, Proveedor, SesionCaja } from '../../types';

const props = defineProps<{
    gastos: PaginatedData<GastoOperativo>;
    categorias: CategoriaGasto[];
    proveedores: Proveedor[];
    sesion_activa: SesionCaja | null;
    metodos_pago: Array<{ value: string; label: string }>;
    tasas_iva: Array<{ value: number; label: string }>;
    filters: {
        search?: string;
        categoria_gasto_id?: number | null;
        proveedor_id?: number | null;
        estado?: string | null;
        metodo_pago?: string | null;
        fecha_desde?: string | null;
        fecha_hasta?: string | null;
    };
    stats: {
        total_gastos: number;
        total_iva_credito: number;
        total_neto_sin_iva: number;
        gastos_caja_chica: number;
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

// --- Filtros reactivos ---
const filterSearch = ref(props.filters.search || '');
const filterCategoria = ref(props.filters.categoria_gasto_id ? String(props.filters.categoria_gasto_id) : '');
const filterProveedor = ref(props.filters.proveedor_id ? String(props.filters.proveedor_id) : '');
const filterEstado = ref(props.filters.estado || '');
const filterMetodo = ref(props.filters.metodo_pago || '');
const filterFechaDesde = ref(props.filters.fecha_desde || '');
const filterFechaHasta = ref(props.filters.fecha_hasta || '');

let debounceTimeout: ReturnType<typeof setTimeout> | null = null;
const applyFilters = () => {
    if (debounceTimeout) clearTimeout(debounceTimeout);
    debounceTimeout = setTimeout(() => {
        router.get(
            '/gastos',
            {
                search: filterSearch.value || undefined,
                categoria_gasto_id: filterCategoria.value || undefined,
                proveedor_id: filterProveedor.value || undefined,
                estado: filterEstado.value || undefined,
                metodo_pago: filterMetodo.value || undefined,
                fecha_desde: filterFechaDesde.value || undefined,
                fecha_hasta: filterFechaHasta.value || undefined,
            },
            { preserveState: true, replace: true }
        );
    }, 300);
};

watch([filterSearch, filterCategoria, filterProveedor, filterEstado, filterMetodo, filterFechaDesde, filterFechaHasta], () => {
    applyFilters();
});

const resetFilters = () => {
    filterSearch.value = '';
    filterCategoria.value = '';
    filterProveedor.value = '';
    filterEstado.value = '';
    filterMetodo.value = '';
    filterFechaDesde.value = '';
    filterFechaHasta.value = '';
    applyFilters();
};

// --- Modal de Registro de Gasto ---
const isExpenseModalOpen = ref(false);
const expenseForm = useForm({
    categoria_gasto_id: '' as number | string,
    proveedor_id: '' as number | string,
    sesion_caja_id: props.sesion_activa?.id || ('' as number | string),
    fecha_gasto: new Date().toISOString().slice(0, 10),
    nro_comprobante: '',
    descripcion: '',
    tasa_iva: 10,
    monto_total: '' as number | string,
    metodo_pago: 'efectivo',
    pagar_con_caja_chica: !!props.sesion_activa,
});

const openCreateModal = () => {
    expenseForm.reset();
    expenseForm.fecha_gasto = new Date().toISOString().slice(0, 10);
    expenseForm.tasa_iva = 10;
    expenseForm.metodo_pago = 'efectivo';
    expenseForm.pagar_con_caja_chica = !!props.sesion_activa;
    expenseForm.sesion_caja_id = props.sesion_activa?.id || '';
    if (props.categorias.length > 0) {
        expenseForm.categoria_gasto_id = props.categorias[0].id;
    }
    isExpenseModalOpen.value = true;
};

// Preview impositivo del gasto
const previewIva = computed(() => {
    const total = Number(expenseForm.monto_total) || 0;
    if (total <= 0) return { iva: 0, neto: 0 };
    if (expenseForm.tasa_iva === 10) {
        const iva = Math.round(total / 11);
        return { iva, neto: total - iva };
    }
    if (expenseForm.tasa_iva === 5) {
        const iva = Math.round(total / 21);
        return { iva, neto: total - iva };
    }
    return { iva: 0, neto: total };
});

const submitExpense = () => {
    expenseForm.post('/gastos', {
        preserveScroll: true,
        onSuccess: () => {
            isExpenseModalOpen.value = false;
            expenseForm.reset();
        },
    });
};

// --- Anulación de Gasto ---
const cancelExpense = (gasto: GastoOperativo) => {
    if (confirm(`¿Estás seguro de anular el gasto "${gasto.descripcion}" por ${formatGs(gasto.monto_total)}?`)) {
        router.post(`/gastos/${gasto.id}/anular`, {}, { preserveScroll: true });
    }
};

// --- Modal de Categorías de Gasto ---
const isCategoryModalOpen = ref(false);
const categoryForm = useForm({
    nombre: '',
    es_fijo: false,
});

const submitCategory = () => {
    categoryForm.post('/categorias-gasto', {
        preserveScroll: true,
        onSuccess: () => {
            categoryForm.reset();
        },
    });
};

const deleteCategory = (cat: CategoriaGasto) => {
    if (confirm(`¿Eliminar la categoría "${cat.nombre}"?`)) {
        router.delete(`/categorias-gasto/${cat.id}`, { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout title="Gastos Operativos">
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold tracking-tight text-[#1A1A1A]">
                        Gastos Operativos
                    </h2>
                    <p class="text-sm text-[#757575] mt-1">
                        Control de costos fijos, insumos de taller, servicios y egresos de caja chica.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2.5 text-sm font-medium text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors flex items-center gap-2"
                        @click="isCategoryModalOpen = true"
                    >
                        <AppIcon name="layers" class-name="h-4 w-4 text-[#757575]" />
                        <span>Categorías</span>
                    </button>

                    <button
                        type="button"
                        class="rounded-xl bg-[#221BE7] px-4 py-2.5 text-sm font-medium text-white hover:bg-[#1a14b8] transition-colors flex items-center gap-2"
                        @click="openCreateModal"
                    >
                        <AppIcon name="plus" class-name="h-4 w-4" />
                        <span>Registrar Gasto</span>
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
                    <span>Saldo en efectivo disponible:</span>
                    <span class="text-sm font-bold text-emerald-950">
                        {{ formatGs(sesion_activa.saldo_esperado_efectivo) }}
                    </span>
                </div>
            </div>

            <!-- KPIs -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-[#757575]">
                        <span>Total Gastos</span>
                        <AppIcon name="wallet" class-name="h-4 w-4 text-[#221BE7]" />
                    </div>
                    <p class="mt-3 text-2xl font-bold text-[#1A1A1A]">
                        {{ formatGs(stats.total_gastos) }}
                    </p>
                    <p class="mt-1 text-xs text-[#757575]">
                        Periodo filtrado
                    </p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-[#757575]">
                        <span>Crédito Fiscal IVA</span>
                        <AppIcon name="file-text" class-name="h-4 w-4 text-emerald-600" />
                    </div>
                    <p class="mt-3 text-2xl font-bold text-emerald-600">
                        {{ formatGs(stats.total_iva_credito) }}
                    </p>
                    <p class="mt-1 text-xs text-[#757575]">
                        IVA recuperable en compras
                    </p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-[#757575]">
                        <span>Gasto Neto (Sin IVA)</span>
                        <AppIcon name="credit-card" class-name="h-4 w-4 text-[#757575]" />
                    </div>
                    <p class="mt-3 text-2xl font-bold text-[#1A1A1A]">
                        {{ formatGs(stats.total_neto_sin_iva) }}
                    </p>
                    <p class="mt-1 text-xs text-[#757575]">
                        Costo real para utilidad
                    </p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-[#757575]">
                        <span>Caja Chica (Efectivo)</span>
                        <AppIcon name="arrow-down" class-name="h-4 w-4 text-amber-600" />
                    </div>
                    <p class="mt-3 text-2xl font-bold text-amber-600">
                        {{ formatGs(stats.gastos_caja_chica) }}
                    </p>
                    <p class="mt-1 text-xs text-[#757575]">
                        Pagados desde mostrador
                    </p>
                </div>
            </div>

            <!-- Filtros -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4 space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3">
                    <div class="col-span-1 sm:col-span-2">
                        <label class="block text-xs font-medium text-[#757575] mb-1">Buscar</label>
                        <div class="relative">
                            <input
                                v-model="filterSearch"
                                type="text"
                                placeholder="Concepto, comprobante..."
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:outline-none"
                            />
                            <AppIcon name="search" class-name="absolute right-3 top-2.5 h-3.5 w-3.5 text-[#757575]" />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-[#757575] mb-1">Categoría</label>
                        <select
                            v-model="filterCategoria"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                        >
                            <option value="">Todas</option>
                            <option v-for="cat in categorias" :key="cat.id" :value="cat.id">
                                {{ cat.nombre }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-[#757575] mb-1">Estado</label>
                        <select
                            v-model="filterEstado"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                        >
                            <option value="">Todos</option>
                            <option value="registrado">Registrado</option>
                            <option value="anulado">Anulado</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-[#757575] mb-1">Desde</label>
                        <input
                            v-model="filterFechaDesde"
                            type="date"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-[#757575] mb-1">Hasta</label>
                        <input
                            v-model="filterFechaHasta"
                            type="date"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                        />
                    </div>
                </div>

                <div class="flex items-center justify-between pt-1">
                    <p class="text-xs text-[#757575]">
                        Mostrando <span class="font-semibold text-[#1A1A1A]">{{ gastos.data.length }}</span> de {{ gastos.total }} gastos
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

            <!-- Tabla de Gastos -->
            <div class="overflow-hidden rounded-2xl border border-[#E5E5E5] bg-white">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-[#1A1A1A]">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th class="px-4 py-3">Fecha</th>
                                <th class="px-4 py-3">Concepto / Comprobante</th>
                                <th class="px-4 py-3">Categoría</th>
                                <th class="px-4 py-3">Proveedor</th>
                                <th class="px-4 py-3">Medio de Pago</th>
                                <th class="px-4 py-3 text-right">IVA Crédito</th>
                                <th class="px-4 py-3 text-right">Monto Total</th>
                                <th class="px-4 py-3 text-center">Estado</th>
                                <th class="px-4 py-3 text-right">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr v-if="gastos.data.length === 0">
                                <td colspan="9" class="px-4 py-12 text-center text-[#757575]">
                                    <AppIcon name="wallet" class-name="mx-auto h-8 w-8 text-[#B1B1B1] mb-2" />
                                    No se encontraron gastos registrados en este periodo.
                                </td>
                            </tr>
                            <tr
                                v-for="gasto in gastos.data"
                                :key="gasto.id"
                                class="hover:bg-[#F5F5F5]/60 transition-colors"
                                :class="{ 'opacity-60 bg-red-50/20': gasto.estado === 'anulado' }"
                            >
                                <td class="px-4 py-3 font-medium whitespace-nowrap">
                                    {{ formatDate(gasto.fecha_gasto) }}
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-[#1A1A1A] max-w-xs truncate" :title="gasto.descripcion">
                                        {{ gasto.descripcion }}
                                    </p>
                                    <p v-if="gasto.nro_comprobante" class="text-[11px] text-[#757575]">
                                        Doc: {{ gasto.nro_comprobante }}
                                    </p>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center gap-1.5 rounded-lg px-2 py-0.5 text-[11px] font-medium bg-[#F5F5F5] text-[#1A1A1A]">
                                        {{ gasto.categoria?.nombre || 'General' }}
                                        <span v-if="gasto.categoria?.es_fijo" class="text-[10px] text-[#221BE7] font-semibold">(Fijo)</span>
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-[#757575]">
                                    <span v-if="gasto.proveedor">{{ gasto.proveedor.razon_social }}</span>
                                    <span v-else class="text-[#B1B1B1]">-</span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <span class="capitalize">{{ gasto.metodo_pago.replace('_', ' ') }}</span>
                                        <span
                                            v-if="gasto.sesion_caja_id"
                                            class="rounded px-1.5 py-0.5 text-[10px] bg-amber-100 text-amber-800 font-semibold"
                                            title="Debitado de Caja Chica"
                                        >
                                            Caja
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right font-medium text-emerald-700 whitespace-nowrap">
                                    <span v-if="Number(gasto.monto_iva_credito) > 0">
                                        {{ formatGs(gasto.monto_iva_credito) }}
                                        <span class="text-[10px] text-[#757575]">({{ gasto.tasa_iva }}%)</span>
                                    </span>
                                    <span v-else class="text-[#757575]">Exento</span>
                                </td>
                                <td class="px-4 py-3 text-right font-bold text-[#1A1A1A] whitespace-nowrap">
                                    {{ formatGs(gasto.monto_total) }}
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <span
                                        class="inline-flex rounded-full px-2.5 py-0.5 text-[10px] font-semibold"
                                        :class="[
                                            gasto.estado === 'registrado'
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-red-100 text-red-800'
                                        ]"
                                    >
                                        {{ gasto.estado === 'registrado' ? 'Registrado' : 'Anulado' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <button
                                        v-if="gasto.estado === 'registrado'"
                                        type="button"
                                        class="rounded-lg p-1 text-[#757575] hover:bg-red-50 hover:text-red-600 transition-colors"
                                        title="Anular gasto"
                                        @click="cancelExpense(gasto)"
                                    >
                                        <AppIcon name="trash" class-name="h-4 w-4" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Paginación -->
                <div class="border-t border-[#E5E5E5] px-4 py-3">
                    <Pagination :links="gastos.links" />
                </div>
            </div>

            <!-- Modal: Nuevo Gasto Operativo -->
            <Modal :show="isExpenseModalOpen" title="Registrar Gasto Operativo" max-width="xl" @close="isExpenseModalOpen = false">
                <form class="space-y-4" @submit.prevent="submitExpense">
                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                            Categoría de Gasto *
                        </label>
                        <select
                            v-model="expenseForm.categoria_gasto_id"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                        >
                            <option value="" disabled>Seleccione una categoría</option>
                            <option v-for="cat in categorias" :key="cat.id" :value="cat.id">
                                {{ cat.nombre }} {{ cat.es_fijo ? '(Costo Fijo)' : '(Variable)' }}
                            </option>
                        </select>
                        <p v-if="expenseForm.errors.categoria_gasto_id" class="mt-1 text-xs text-red-600">
                            {{ expenseForm.errors.categoria_gasto_id }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Fecha de Gasto *
                            </label>
                            <input
                                v-model="expenseForm.fecha_gasto"
                                type="date"
                                required
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Nro. Comprobante / Factura
                            </label>
                            <input
                                v-model="expenseForm.nro_comprobante"
                                type="text"
                                placeholder="Ej: 001-001-0004523"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                            Proveedor / Beneficiario (Opcional)
                        </label>
                        <select
                            v-model="expenseForm.proveedor_id"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                        >
                            <option value="">Ninguno / Proveedor ocasional</option>
                            <option v-for="prov in proveedores" :key="prov.id" :value="prov.id">
                                {{ prov.razon_social }} (RUC: {{ prov.ruc }})
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                            Descripción / Concepto *
                        </label>
                        <textarea
                            v-model="expenseForm.descripcion"
                            rows="2"
                            required
                            placeholder="Detalle del egreso, ej: Compra de parches y pegamento para vulcanizado"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                        />
                        <p v-if="expenseForm.errors.descripcion" class="mt-1 text-xs text-red-600">
                            {{ expenseForm.errors.descripcion }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Tasa de IVA *
                            </label>
                            <select
                                v-model="expenseForm.tasa_iva"
                                required
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            >
                                <option v-for="tasa in tasas_iva" :key="tasa.value" :value="tasa.value">
                                    {{ tasa.label }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Monto Total (IVA incluido) *
                            </label>
                            <input
                                v-model="expenseForm.monto_total"
                                type="number"
                                min="1"
                                step="any"
                                required
                                placeholder="0"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm font-bold text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            />
                            <p v-if="expenseForm.errors.monto_total" class="mt-1 text-xs text-red-600">
                                {{ expenseForm.errors.monto_total }}
                            </p>
                        </div>
                    </div>

                    <!-- Desglose Impositivo Automático -->
                    <div
                        v-if="Number(expenseForm.monto_total) > 0"
                        class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-xs space-y-1.5"
                    >
                        <div class="flex justify-between text-[#757575]">
                            <span>Base Neta (Costo sin IVA):</span>
                            <span class="font-semibold text-[#1A1A1A]">{{ formatGs(previewIva.neto) }}</span>
                        </div>
                        <div class="flex justify-between text-emerald-700">
                            <span>Crédito Fiscal IVA ({{ expenseForm.tasa_iva }}%):</span>
                            <span class="font-semibold">{{ formatGs(previewIva.iva) }}</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Medio de Pago *
                            </label>
                            <select
                                v-model="expenseForm.metodo_pago"
                                required
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            >
                                <option v-for="m in metodos_pago" :key="m.value" :value="m.value">
                                    {{ m.label }}
                                </option>
                            </select>
                        </div>

                        <!-- Checkbox Caja Chica -->
                        <div v-if="expenseForm.metodo_pago === 'efectivo'" class="flex items-center pt-5">
                            <label class="flex items-center gap-2 cursor-pointer select-none">
                                <input
                                    v-model="expenseForm.pagar_con_caja_chica"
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
                        v-if="expenseForm.metodo_pago === 'efectivo' && expenseForm.pagar_con_caja_chica && sesion_activa"
                        class="rounded-xl bg-amber-50 border border-amber-200 p-3 text-xs text-amber-900"
                    >
                        <p class="font-semibold">Aviso de Salida de Efectivo:</p>
                        <p class="mt-0.5">
                            Se registrará un egreso por <span class="font-bold">{{ formatGs(expenseForm.monto_total || 0) }}</span> en la sesión de <span class="font-semibold">{{ sesion_activa.caja?.nombre }}</span>.
                        </p>
                        <p class="mt-0.5 text-amber-700">
                            Saldo actual en caja: {{ formatGs(sesion_activa.saldo_esperado_efectivo) }}
                        </p>
                    </div>

                    <!-- Footer Buttons -->
                    <div class="mt-6 flex justify-end gap-3 pt-3 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] px-4 py-2.5 text-xs font-medium text-[#757575] hover:bg-[#F5F5F5] transition-colors"
                            @click="isExpenseModalOpen = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="expenseForm.processing"
                            class="rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-semibold text-white hover:bg-[#1a14b8] transition-colors disabled:opacity-50"
                        >
                            {{ expenseForm.processing ? 'Registrando...' : 'Guardar Gasto' }}
                        </button>
                    </div>
                </form>
            </Modal>

            <!-- Modal: Administrar Categorías de Gasto -->
            <Modal :show="isCategoryModalOpen" title="Categorías de Gastos Operativos" max-width="lg" @close="isCategoryModalOpen = false">
                <div class="space-y-4">
                    <!-- Formulario de Alta Rápida de Categoría -->
                    <form class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3.5 space-y-3" @submit.prevent="submitCategory">
                        <p class="text-xs font-semibold text-[#1A1A1A]">Nueva Categoría</p>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <div class="sm:col-span-2">
                                <input
                                    v-model="categoryForm.nombre"
                                    type="text"
                                    required
                                    placeholder="Nombre (ej: Publicidad y Redes)"
                                    class="w-full rounded-lg border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                                />
                            </div>
                            <div class="flex items-center">
                                <label class="flex items-center gap-1.5 text-xs text-[#757575] cursor-pointer">
                                    <input
                                        v-model="categoryForm.es_fijo"
                                        type="checkbox"
                                        class="h-3.5 w-3.5 rounded border-[#E5E5E5] text-[#221BE7]"
                                    />
                                    <span>Gasto Fijo</span>
                                </label>
                            </div>
                        </div>
                        <div class="flex justify-end">
                            <button
                                type="submit"
                                :disabled="categoryForm.processing"
                                class="rounded-lg bg-[#221BE7] px-3 py-1.5 text-xs font-medium text-white hover:bg-[#1a14b8] transition-colors"
                            >
                                Guardar Categoría
                            </button>
                        </div>
                    </form>

                    <!-- Lista de Categorías Existentes -->
                    <div class="divide-y divide-[#E5E5E5] max-h-60 overflow-y-auto">
                        <div
                            v-for="cat in categorias"
                            :key="cat.id"
                            class="flex items-center justify-between py-2 text-xs"
                        >
                            <div>
                                <span class="font-medium text-[#1A1A1A]">{{ cat.nombre }}</span>
                                <span
                                    class="ml-2 rounded px-1.5 py-0.5 text-[10px]"
                                    :class="cat.es_fijo ? 'bg-blue-100 text-blue-800' : 'bg-neutral-100 text-[#757575]'"
                                >
                                    {{ cat.es_fijo ? 'Fijo' : 'Variable' }}
                                </span>
                            </div>
                            <div class="flex items-center gap-3 text-[#757575]">
                                <span>{{ cat.gastos_count || 0 }} gastos</span>
                                <button
                                    v-if="!cat.gastos_count || cat.gastos_count === 0"
                                    type="button"
                                    class="rounded p-1 hover:text-red-600"
                                    title="Eliminar categoría"
                                    @click="deleteCategory(cat)"
                                >
                                    <AppIcon name="trash" class-name="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end pt-3 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-medium text-[#757575] hover:bg-[#F5F5F5]"
                            @click="isCategoryModalOpen = false"
                        >
                            Cerrar
                        </button>
                    </div>
                </div>
            </Modal>
        </div>
    </AppLayout>
</template>
