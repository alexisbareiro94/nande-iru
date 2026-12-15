<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Pagination from '../../components/ui/Pagination.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { usePermissions } from '../../composables/usePermissions';
import type { Orden, PaginatedData } from '../../types';

const { canCreateWorkOrder } = usePermissions();

const props = defineProps<{
    ordenes: PaginatedData<Orden>;
    filters: {
        search?: string;
        estado?: string;
        pendientes_ficha?: boolean;
    };
    stats: {
        total_en_proceso: number;
        total_finalizada_taller: number;
        total_completadas_hoy: number;
        total_pendientes_ficha?: number;
    };
    estados: Array<{ value: string; label: string }>;
}>();

const search = ref(props.filters.search || '');
const selectedEstado = ref(props.filters.estado || '');
const onlyPendingFicha = ref(Boolean(props.filters.pendientes_ficha));

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

const applyFilters = () => {
    router.get(
        '/taller',
        {
            search: search.value || undefined,
            estado: selectedEstado.value || undefined,
            pendientes_ficha: onlyPendingFicha.value ? 1 : undefined,
        },
        {
            preserveState: true,
            replace: true,
        }
    );
};

const handleSearchInput = () => {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
    }
    searchDebounceTimer = setTimeout(() => {
        applyFilters();
    }, 300);
};

const formatGs = (amount: number | string) => {
    return new Intl.NumberFormat('es-PY', {
        style: 'currency',
        currency: 'PYG',
        maximumFractionDigits: 0,
    }).format(Number(amount));
};

const formatDate = (isoStr: string) => {
    if (!isoStr) return '-';
    const date = new Date(isoStr);
    return date.toLocaleDateString('es-PY', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const getStatusBadge = (estado: string) => {
    switch (estado) {
        case 'en_proceso':
            return {
                label: 'En Proceso',
                classes: 'bg-[#221BE7]/10 text-[#221BE7] border border-[#221BE7]/30',
            };
        case 'finalizada_taller':
            return {
                label: 'Listo para Caja',
                classes: 'bg-amber-50 text-amber-700 border border-amber-300 font-semibold',
            };
        case 'completada':
            return {
                label: 'Cobrada / Completada',
                classes: 'bg-emerald-50 text-emerald-700 border border-emerald-300',
            };
        case 'anulada':
            return {
                label: 'Anulada',
                classes: 'bg-red-50 text-red-600 border border-red-200',
            };
        default:
            return {
                label: estado,
                classes: 'bg-neutral-100 text-neutral-600 border border-neutral-200',
            };
    }
};
</script>

<template>
    <AppLayout title="Taller y Órdenes de Trabajo">
        <Head title="Taller y Órdenes de Trabajo" />

        <div class="space-y-6">
            <!-- Header Section -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                        Taller y Órdenes de Trabajo
                    </h1>
                    <p class="text-sm text-[#757575]">
                        Gestión operativa de pista: recepción, diagnóstico técnico, imputación de ítems, fotos y pase a caja.
                    </p>
                </div>

                <Link
                    v-if="canCreateWorkOrder"
                    href="/taller/crear"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-[#1b15be] transition-colors"
                >
                    <AppIcon name="plus" class-name="h-4 w-4" />
                    <span>Nueva Recepción / Orden</span>
                </Link>
            </div>

            <!-- Stats KPI Cards -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                En Pista / En Proceso
                            </p>
                            <p class="mt-1 text-2xl font-bold text-[#221BE7]">
                                {{ stats.total_en_proceso }}
                            </p>
                        </div>
                        <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-[#221BE7]/10 text-[#221BE7]">
                            <AppIcon name="wrench" class-name="h-6 w-6" />
                        </div>
                    </div>
                </div>

                <div class="rounded-xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                Listas en Bandeja Caja
                            </p>
                            <p class="mt-1 text-2xl font-bold text-amber-600">
                                {{ stats.total_finalizada_taller }}
                            </p>
                        </div>
                        <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-amber-50 text-amber-600 border border-amber-200">
                            <AppIcon name="credit-card" class-name="h-6 w-6" />
                        </div>
                    </div>
                </div>

                <div class="rounded-xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                Completadas Hoy
                            </p>
                            <p class="mt-1 text-2xl font-bold text-emerald-600">
                                {{ stats.total_completadas_hoy }}
                            </p>
                        </div>
                        <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 border border-emerald-200">
                            <AppIcon name="check" class-name="h-6 w-6" />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filters Bar -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white p-4 space-y-3">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-12">
                    <div class="sm:col-span-6">
                        <div class="relative">
                            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-[#757575]">
                                <AppIcon name="search" class-name="h-4 w-4" />
                            </div>
                            <input
                                v-model="search"
                                type="text"
                                placeholder="Buscar por N° Orden, Chapa, Vehículo, Cliente o RUC..."
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] py-2.5 pl-10 pr-4 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                @input="handleSearchInput"
                            />
                        </div>
                    </div>

                    <div class="sm:col-span-3">
                        <select
                            v-model="selectedEstado"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        >
                            <option value="">Todos los estados</option>
                            <option
                                v-for="est in estados"
                                :key="est.value"
                                :value="est.value"
                            >
                                {{ est.label }}
                            </option>
                        </select>
                    </div>

                    <div class="sm:col-span-3 flex items-center">
                        <button
                            type="button"
                            class="w-full inline-flex items-center justify-center gap-2 rounded-xl border px-3 py-2.5 text-xs font-bold transition-colors"
                            :class="onlyPendingFicha
                                ? 'border-amber-400 bg-amber-50 text-amber-800'
                                : 'border-[#E5E5E5] bg-[#F5F5F5] text-[#1A1A1A] hover:bg-white'"
                            @click="onlyPendingFicha = !onlyPendingFicha; applyFilters()"
                        >
                            <AppIcon name="alert-circle" class-name="h-4 w-4" />
                            <span>Pendientes de ficha ({{ stats.total_pendientes_ficha || 0 }})</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Table of Work Orders -->
            <div class="overflow-hidden rounded-xl border border-[#E5E5E5] bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-[#1A1A1A]">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-xs font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th class="px-5 py-3.5">N° Orden</th>
                                <th class="px-5 py-3.5">Fecha</th>
                                <th class="px-5 py-3.5">Vehículo / Chapa</th>
                                <th class="px-5 py-3.5">Cliente</th>
                                <th class="px-5 py-3.5">Técnico Ppal.</th>
                                <th class="px-5 py-3.5 text-center">Ítems</th>
                                <th class="px-5 py-3.5 text-right">Total Gs.</th>
                                <th class="px-5 py-3.5 text-center">Estado</th>
                                <th class="px-5 py-3.5 text-right">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr
                                v-for="orden in ordenes.data"
                                :key="orden.id"
                                class="hover:bg-[#F5F5F5]/60 transition-colors"
                            >
                                <td class="whitespace-nowrap px-5 py-4 font-mono font-bold text-[#221BE7]">
                                    <div>{{ orden.numero_orden }}</div>
                                    <span
                                        v-if="orden.orden_trabajo?.requiere_completar_ficha"
                                        class="mt-1 inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-sans font-bold text-amber-800 border border-amber-200"
                                    >
                                        Completar ficha
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-xs text-[#757575]">
                                    {{ formatDate(orden.fecha_emision) }}
                                </td>
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-2">
                                        <Link
                                            v-if="orden.vehiculo"
                                            :href="`/vehiculos/${orden.vehiculo.id}`"
                                            class="group inline-flex items-center gap-1 rounded bg-black px-2 py-0.5 text-xs font-mono font-bold uppercase tracking-wider text-white hover:bg-[#221BE7] transition-colors"
                                            title="Ver Ficha Clínica del Vehículo"
                                        >
                                            <span>{{ orden.vehiculo.patente }}</span>
                                        </Link>
                                        <span v-else class="rounded bg-neutral-200 px-2 py-0.5 text-xs font-mono font-bold uppercase tracking-wider text-neutral-700">
                                            S/V
                                        </span>
                                        <span class="font-medium text-[#1A1A1A]">
                                            {{ orden.vehiculo?.modelo || 'Sin vehículo' }}
                                        </span>
                                    </div>
                                    <div v-if="orden.vehiculo?.medida_cubierta_habitual" class="text-[11px] text-[#757575] mt-0.5">
                                        Cubierta: {{ orden.vehiculo.medida_cubierta_habitual }}
                                    </div>
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-medium text-[#1A1A1A] line-clamp-1">
                                        {{ orden.cliente?.nombre_razon_social || '-' }}
                                    </p>
                                    <p class="text-xs text-[#757575]">
                                        RUC: {{ orden.cliente?.ruc_ci || 'S/D' }}
                                    </p>
                                </td>
                                <td class="px-5 py-4 text-sm">
                                    {{ orden.orden_trabajo?.tecnico_principal?.nombre_completo || 'Sin asignar' }}
                                </td>
                                <td class="px-5 py-4 text-center font-semibold text-[#757575]">
                                    {{ orden.items?.length || 0 }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-right font-bold text-[#1A1A1A]">
                                    {{ formatGs(orden.total_general) }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-center">
                                    <span
                                        :class="[
                                            'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium',
                                            getStatusBadge(orden.estado_operativo).classes,
                                        ]"
                                    >
                                        {{ getStatusBadge(orden.estado_operativo).label }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-right">
                                    <Link
                                        :href="`/taller/${orden.id}`"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs font-medium text-[#1A1A1A] hover:border-[#221BE7] hover:text-[#221BE7] transition-colors"
                                    >
                                        <AppIcon name="eye" class-name="h-3.5 w-3.5" />
                                        <span>Detalles</span>
                                    </Link>
                                </td>
                            </tr>

                            <tr v-if="ordenes.data.length === 0">
                                <td colspan="9" class="px-5 py-12 text-center text-[#757575]">
                                    <div class="flex flex-col items-center justify-center">
                                        <div class="flex h-12 w-12 items-center justify-center rounded-full bg-[#F5F5F5] text-[#757575]">
                                            <AppIcon name="clipboard-list" class-name="h-6 w-6" />
                                        </div>
                                        <p class="mt-3 text-sm font-medium text-[#1A1A1A]">No se encontraron órdenes de trabajo</p>
                                        <p class="mt-1 text-xs text-[#757575]">Intenta modificar los filtros o registra una nueva recepción de vehículo.</p>
                                        <Link
                                            href="/taller/crear"
                                            class="mt-4 inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1b15be]"
                                        >
                                            <AppIcon name="plus" class-name="h-4 w-4" />
                                            <span>Nueva Recepción</span>
                                        </Link>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="ordenes.total > ordenes.per_page" class="border-t border-[#E5E5E5] p-4">
                    <Pagination :links="ordenes.links" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
