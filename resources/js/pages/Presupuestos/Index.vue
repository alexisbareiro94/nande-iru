<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Pagination from '../../components/ui/Pagination.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { usePermissions } from '../../composables/usePermissions';
import type { PaginatedData, Presupuesto } from '../../types';

const { canCreateWorkOrder } = usePermissions();

const props = defineProps<{
    presupuestos: PaginatedData<Presupuesto>;
    filters: {
        search?: string;
        estado?: string;
    };
    stats: {
        total_emitidos: number;
        total_aprobados: number;
        total_convertidos: number;
        monto_mes_actual: number;
    };
    estados: Array<{ value: string; label: string }>;
}>();

const search = ref(props.filters.search || '');
const selectedEstado = ref(props.filters.estado || '');

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

const applyFilters = () => {
    router.get(
        '/presupuestos',
        {
            search: search.value || undefined,
            estado: selectedEstado.value || undefined,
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

const formatGs = (amount: number | string | null | undefined) => {
    return new Intl.NumberFormat('es-PY', {
        style: 'currency',
        currency: 'PYG',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));
};

const formatDate = (dateStr: string | null | undefined) => {
    if (!dateStr) return '-';
    const date = new Date(dateStr);
    return date.toLocaleDateString('es-PY', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    });
};

const getStatusBadge = (estado: string) => {
    switch (estado) {
        case 'emitido':
            return {
                label: 'Emitido / Pendiente',
                classes: 'bg-[#221BE7]/10 text-[#221BE7] border border-[#221BE7]/30',
            };
        case 'aprobado':
            return {
                label: 'Aprobado',
                classes: 'bg-emerald-50 text-emerald-700 border border-emerald-300 font-semibold',
            };
        case 'convertido':
            return {
                label: 'Convertido a Taller',
                classes: 'bg-blue-50 text-blue-700 border border-blue-300 font-bold',
            };
        case 'rechazado':
            return {
                label: 'Rechazado',
                classes: 'bg-red-50 text-red-700 border border-red-300',
            };
        case 'vencido':
            return {
                label: 'Vencido',
                classes: 'bg-neutral-100 text-neutral-600 border border-neutral-300',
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
    <AppLayout title="Presupuestos y Cotizaciones">
        <Head title="Presupuestos y Cotizaciones" />

        <div class="space-y-6">
            <!-- Header Section -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                        Presupuestos y Cotizaciones
                    </h1>
                    <p class="text-sm text-[#757575]">
                        Cotizaciones rápidas de cubiertas, repuestos y mano de obra con conversión directa al taller.
                    </p>
                </div>

                <Link
                    v-if="canCreateWorkOrder"
                    href="/presupuestos/crear"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-[#1b15be] transition-colors"
                >
                    <AppIcon name="plus" class-name="h-4 w-4" />
                    <span>Nueva Cotización</span>
                </Link>
            </div>

            <!-- Stats Bar -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">
                            Cotizaciones Emitidas
                        </span>
                        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#221BE7]/10 text-[#221BE7]">
                            <AppIcon name="file-text" class-name="h-4 w-4" />
                        </div>
                    </div>
                    <div class="mt-3 text-2xl font-bold text-[#1A1A1A]">
                        {{ stats.total_emitidos }}
                    </div>
                    <p class="mt-1 text-xs text-[#757575]">Pendientes de respuesta del cliente</p>
                </div>

                <div class="rounded-xl border border-[#E5E5E5] bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">
                            Aprobadas
                        </span>
                        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                            <AppIcon name="check-circle" class-name="h-4 w-4" />
                        </div>
                    </div>
                    <div class="mt-3 text-2xl font-bold text-emerald-700">
                        {{ stats.total_aprobados }}
                    </div>
                    <p class="mt-1 text-xs text-[#757575]">Conformidad del cliente recibida</p>
                </div>

                <div class="rounded-xl border border-[#E5E5E5] bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">
                            Convertidas a Taller
                        </span>
                        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-blue-50 text-blue-600">
                            <AppIcon name="wrench" class-name="h-4 w-4" />
                        </div>
                    </div>
                    <div class="mt-3 text-2xl font-bold text-blue-700">
                        {{ stats.total_convertidos }}
                    </div>
                    <p class="mt-1 text-xs text-[#757575]">Órdenes activas en pista generadas</p>
                </div>

                <div class="rounded-xl border border-[#E5E5E5] bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">
                            Cotizado Mes Actual
                        </span>
                        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#221BE7]/10 text-[#221BE7]">
                            <AppIcon name="dollar-sign" class-name="h-4 w-4" />
                        </div>
                    </div>
                    <div class="mt-3 text-xl font-bold font-mono text-[#221BE7]">
                        {{ formatGs(stats.monto_mes_actual) }}
                    </div>
                    <p class="mt-1 text-xs text-[#757575]">Volumen presupuestado en el mes</p>
                </div>
            </div>

            <!-- Filters -->
            <div class="flex flex-col gap-3 rounded-xl border border-[#E5E5E5] bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-1 flex-col gap-3 sm:flex-row sm:items-center">
                    <div class="relative flex-1">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-[#757575]">
                            <AppIcon name="search" class-name="h-4 w-4" />
                        </div>
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Buscar por Nro. Cotización, Cliente, Chapa o Modelo..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] py-2 pl-9 pr-4 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @input="handleSearchInput"
                        />
                    </div>

                    <div class="w-full sm:w-64">
                        <select
                            v-model="selectedEstado"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        >
                            <option value="">Todos los Estados</option>
                            <option v-for="est in estados" :key="est.value" :value="est.value">
                                {{ est.label }}
                            </option>
                        </select>
                    </div>
                </div>

                <div v-if="search || selectedEstado" class="flex items-center">
                    <button
                        type="button"
                        class="text-xs font-semibold text-[#757575] hover:text-[#221BE7] transition-colors"
                        @click="() => { search = ''; selectedEstado = ''; applyFilters(); }"
                    >
                        Limpiar filtros
                    </button>
                </div>
            </div>

            <!-- Quotations Table Card -->
            <div class="overflow-hidden rounded-xl border border-[#E5E5E5] bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-[#1A1A1A]">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-xs font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th scope="col" class="px-5 py-3.5">Nro. Cotización</th>
                                <th scope="col" class="px-5 py-3.5">Cliente</th>
                                <th scope="col" class="px-5 py-3.5">Vehículo / Detalle</th>
                                <th scope="col" class="px-5 py-3.5">Fecha / Validez</th>
                                <th scope="col" class="px-5 py-3.5 text-right">Total Presupuestado</th>
                                <th scope="col" class="px-5 py-3.5 text-center">Estado</th>
                                <th scope="col" class="px-5 py-3.5 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr
                                v-for="presupuesto in presupuestos.data"
                                :key="presupuesto.id"
                                class="hover:bg-[#F5F5F5]/60 transition-colors"
                            >
                                <!-- Cotización Code -->
                                <td class="whitespace-nowrap px-5 py-4">
                                    <Link
                                        :href="`/presupuestos/${presupuesto.id}`"
                                        class="font-mono text-sm font-bold text-[#221BE7] hover:underline"
                                    >
                                        {{ presupuesto.numero_presupuesto }}
                                    </Link>
                                    <div class="text-[11px] text-[#757575]">
                                        {{ presupuesto.items?.length || 0 }} ítems cotizados
                                    </div>
                                </td>

                                <!-- Cliente -->
                                <td class="px-5 py-4">
                                    <div class="font-semibold text-[#1A1A1A]">
                                        {{ presupuesto.cliente?.nombre_razon_social || presupuesto.nombre_cliente || 'Cliente General' }}
                                    </div>
                                    <div class="text-xs text-[#757575]">
                                        {{ presupuesto.cliente?.ruc_ci ? `RUC: ${presupuesto.cliente.ruc_ci}` : (presupuesto.telefono_cliente || 'Sin teléfono') }}
                                    </div>
                                </td>

                                <!-- Vehículo -->
                                <td class="px-5 py-4">
                                    <div v-if="presupuesto.vehiculo" class="flex items-center gap-2">
                                        <span class="rounded bg-black px-1.5 py-0.5 font-mono text-[11px] font-bold text-white uppercase">
                                            {{ presupuesto.vehiculo.patente }}
                                        </span>
                                        <span class="text-xs font-medium text-[#1A1A1A]">
                                            {{ presupuesto.vehiculo.modelo }}
                                        </span>
                                    </div>
                                    <div v-else-if="presupuesto.vehiculo_info" class="text-xs text-[#1A1A1A]">
                                        {{ presupuesto.vehiculo_info }}
                                    </div>
                                    <div v-else class="text-xs text-[#B1B1B1] italic">
                                        No especificado
                                    </div>
                                </td>

                                <!-- Fecha y Validez -->
                                <td class="whitespace-nowrap px-5 py-4 text-xs">
                                    <div class="text-[#1A1A1A] font-medium">
                                        {{ formatDate(presupuesto.fecha_emision) }}
                                    </div>
                                    <div class="text-[11px] text-[#757575]">
                                        Válido hasta: {{ formatDate(presupuesto.fecha_vencimiento) }}
                                    </div>
                                </td>

                                <!-- Total -->
                                <td class="whitespace-nowrap px-5 py-4 text-right font-mono text-sm font-bold text-[#1A1A1A]">
                                    {{ formatGs(presupuesto.total_general) }}
                                </td>

                                <!-- Estado Badge -->
                                <td class="whitespace-nowrap px-5 py-4 text-center">
                                    <span
                                        :class="[
                                            getStatusBadge(presupuesto.estado).classes,
                                            'inline-flex rounded-full px-2.5 py-0.5 text-xs'
                                        ]"
                                    >
                                        {{ getStatusBadge(presupuesto.estado).label }}
                                    </span>
                                </td>

                                <!-- Acciones -->
                                <td class="whitespace-nowrap px-5 py-4 text-right text-xs">
                                    <div class="flex items-center justify-end gap-2">
                                        <Link
                                            :href="`/presupuestos/${presupuesto.id}`"
                                            class="inline-flex items-center gap-1 rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1.5 font-semibold text-[#1A1A1A] hover:border-[#221BE7] hover:text-[#221BE7] transition-colors"
                                            title="Ver Detalle"
                                        >
                                            <AppIcon name="eye" class-name="h-3.5 w-3.5" />
                                            <span class="hidden sm:inline">Ver</span>
                                        </Link>

                                        <Link
                                            :href="`/presupuestos/${presupuesto.id}/imprimir`"
                                            class="inline-flex items-center gap-1 rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1.5 font-semibold text-[#757575] hover:border-[#1A1A1A] hover:text-[#1A1A1A] transition-colors"
                                            title="Imprimir Voucher A4"
                                            target="_blank"
                                        >
                                            <AppIcon name="printer" class-name="h-3.5 w-3.5" />
                                        </Link>

                                        <Link
                                            v-if="presupuesto.estado !== 'convertido'"
                                            :href="`/presupuestos/${presupuesto.id}?convertir=true`"
                                            class="inline-flex items-center gap-1 rounded-lg bg-[#221BE7] px-2.5 py-1.5 font-semibold text-white hover:bg-[#1b15be] transition-colors"
                                            title="Convertir a Orden de Taller"
                                        >
                                            <AppIcon name="wrench" class-name="h-3.5 w-3.5" />
                                            <span class="hidden md:inline">A Taller</span>
                                        </Link>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="presupuestos.data.length === 0">
                                <td colspan="7" class="py-12 text-center text-[#757575]">
                                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#F5F5F5] text-[#757575] mb-3">
                                        <AppIcon name="file-text" class-name="h-6 w-6" />
                                    </div>
                                    <p class="font-semibold text-[#1A1A1A]">No se encontraron cotizaciones</p>
                                    <p class="text-xs text-[#757575] mt-1">
                                        Prueba ajustando los filtros o genera una nueva cotización rápida para tus clientes.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination footer -->
                <div v-if="presupuestos.links && presupuestos.links.length > 3" class="border-t border-[#E5E5E5] p-4">
                    <Pagination :links="presupuestos.links" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
