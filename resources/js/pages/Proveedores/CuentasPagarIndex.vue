<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Pagination from '../../components/ui/Pagination.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { PaginatedData, Proveedor } from '../../types';

interface ProveedorConCuentas extends Proveedor {
    compras_pendientes_count: number;
    compras_vencidas_count: number;
}

const props = defineProps<{
    proveedores: PaginatedData<ProveedorConCuentas>;
    filters: {
        search?: string;
        con_saldo?: boolean;
        con_vencidas?: boolean;
    };
    stats: {
        total_deuda_acumulada: number;
        facturas_vencidas_monto: number;
        facturas_vencidas_count: number;
        facturas_por_vencer_monto: number;
        proveedores_con_deuda: number;
        total_pagos_mes: number;
    };
}>();

const formatGs = (val: number | string | null | undefined): string => {
    return new Intl.NumberFormat('es-PY', {
        style: 'currency',
        currency: 'PYG',
        maximumFractionDigits: 0,
    }).format(Number(val || 0));
};

const filterSearch = ref(props.filters.search || '');
const filterConSaldo = ref(Boolean(props.filters.con_saldo));
const filterConVencidas = ref(Boolean(props.filters.con_vencidas));

let searchDebounce: ReturnType<typeof setTimeout> | null = null;
watch([filterSearch, filterConSaldo, filterConVencidas], () => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }
    searchDebounce = setTimeout(() => {
        router.get(
            '/cuentas-pagar',
            {
                search: filterSearch.value || undefined,
                con_saldo: filterConSaldo.value ? 'true' : undefined,
                con_vencidas: filterConVencidas.value ? 'true' : undefined,
            },
            { preserveState: true, replace: true }
        );
    }, 300);
});
</script>

<template>
    <AppLayout title="Cuentas por Pagar a Proveedores">
        <Head title="Cuentas por Pagar" />

        <div class="space-y-6">
            <!-- Header Card -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm">
                <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div>
                        <div class="flex items-center gap-3">
                            <h1 class="text-xl font-bold tracking-tight text-[#1A1A1A]">
                                Cuentas por Pagar a Proveedores
                            </h1>
                            <span class="rounded-full bg-[#221BE7]/10 px-3 py-1 text-xs font-semibold text-[#221BE7]">
                                Pasivos Comerciales
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-[#757575]">
                            Monitoreo de compromisos de pago con distribuidores, control de facturas vencidas y registro de órdenes de pago.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <Link
                            href="/compras"
                            class="inline-flex items-center gap-2 rounded-xl border border-[#E5E5E5] px-4 py-2.5 text-xs font-bold text-[#1A1A1A] hover:bg-[#F5F5F5] transition"
                        >
                            <AppIcon name="shopping-cart" class-name="h-4 w-4 text-[#221BE7]" />
                            <span>Bandeja de Compras</span>
                        </Link>
                        <Link
                            href="/proveedores"
                            class="inline-flex items-center gap-2 rounded-xl border border-[#E5E5E5] px-4 py-2.5 text-xs font-bold text-[#1A1A1A] hover:bg-[#F5F5F5] transition"
                        >
                            <AppIcon name="truck" class-name="h-4 w-4 text-[#221BE7]" />
                            <span>Proveedores</span>
                        </Link>
                    </div>
                </div>

                <!-- KPI Metric Cards -->
                <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <div class="flex items-center justify-between">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Total Deuda Pendiente</p>
                            <AppIcon name="wallet" class-name="h-4 w-4 text-red-600" />
                        </div>
                        <p class="mt-1 text-lg font-extrabold text-red-600">
                            {{ formatGs(stats.total_deuda_acumulada) }}
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">Saldo total adeudado a distribuidores</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <div class="flex items-center justify-between">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Facturas Vencidas</p>
                            <span class="rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-bold text-rose-700">
                                {{ stats.facturas_vencidas_count }}
                            </span>
                        </div>
                        <p class="mt-1 text-lg font-extrabold text-rose-700">
                            {{ formatGs(stats.facturas_vencidas_monto) }}
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">Requieren pago urgente inmediato</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <div class="flex items-center justify-between">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Por Vencer (15 días)</p>
                            <AppIcon name="clock" class-name="h-4 w-4 text-amber-600" />
                        </div>
                        <p class="mt-1 text-lg font-extrabold text-amber-700">
                            {{ formatGs(stats.facturas_por_vencer_monto) }}
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">Vencimientos próximos programados</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <div class="flex items-center justify-between">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Pagos del Mes</p>
                            <AppIcon name="dollar-sign" class-name="h-4 w-4 text-emerald-600" />
                        </div>
                        <p class="mt-1 text-lg font-extrabold text-emerald-600">
                            {{ formatGs(stats.total_pagos_mes) }}
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">{{ stats.proveedores_con_deuda }} proveedores con saldo activo</p>
                    </div>
                </div>
            </div>

            <!-- Filters Bar -->
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-4 rounded-xl border border-[#E5E5E5] bg-white p-4">
                <div class="sm:col-span-2">
                    <label class="block text-[10px] font-bold uppercase text-[#757575] mb-1">Buscar Proveedor</label>
                    <input
                        v-model="filterSearch"
                        type="text"
                        placeholder="Buscar por Razón Social, RUC o Teléfono..."
                        class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                    />
                </div>

                <div class="flex items-end pb-1">
                    <label class="flex items-center gap-2 cursor-pointer text-xs font-bold text-[#1A1A1A]">
                        <input
                            v-model="filterConSaldo"
                            type="checkbox"
                            class="rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                        />
                        <span>Solo con saldo pendiente</span>
                    </label>
                </div>

                <div class="flex items-end pb-1">
                    <label class="flex items-center gap-2 cursor-pointer text-xs font-bold text-rose-700">
                        <input
                            v-model="filterConVencidas"
                            type="checkbox"
                            class="rounded border-[#E5E5E5] text-rose-600 focus:ring-rose-600"
                        />
                        <span>Solo con facturas vencidas</span>
                    </label>
                </div>
            </div>

            <!-- Proveedores Table -->
            <div class="overflow-hidden rounded-xl border border-[#E5E5E5] bg-white shadow-sm">
                <table class="w-full text-left text-xs">
                    <thead class="bg-[#F5F5F5] uppercase text-[#757575] font-semibold">
                        <tr>
                            <th class="px-4 py-3">Proveedor / Razón Social</th>
                            <th class="px-4 py-3">RUC</th>
                            <th class="px-4 py-3 text-center">Facturas Pendientes</th>
                            <th class="px-4 py-3 text-center">Vencidas</th>
                            <th class="px-4 py-3 text-right">Límite Crédito</th>
                            <th class="px-4 py-3 text-right">Saldo Pendiente</th>
                            <th class="px-4 py-3 text-center">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E5E5E5]">
                        <tr v-for="prov in proveedores.data" :key="prov.id" class="hover:bg-neutral-50 transition">
                            <td class="px-4 py-3">
                                <Link
                                    :href="`/cuentas-pagar/${prov.id}`"
                                    class="font-bold text-[#1A1A1A] hover:text-[#221BE7] hover:underline"
                                >
                                    {{ prov.razon_social }}
                                </Link>
                                <p class="text-[10px] text-[#757575]">
                                    {{ prov.telefono || 'Sin teléfono' }}
                                    <span v-if="prov.dias_credito_habitual" class="ml-1 text-[#221BE7]">
                                        • {{ prov.dias_credito_habitual }} días habituales
                                    </span>
                                </p>
                            </td>
                            <td class="px-4 py-3 font-mono font-medium text-[#757575]">
                                {{ prov.ruc || '-' }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span
                                    v-if="prov.compras_pendientes_count > 0"
                                    class="inline-flex items-center rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700"
                                >
                                    {{ prov.compras_pendientes_count }} facturas
                                </span>
                                <span v-else class="text-[11px] text-[#757575]">0</span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span
                                    v-if="prov.compras_vencidas_count > 0"
                                    class="inline-flex items-center rounded-full bg-rose-100 px-2.5 py-0.5 text-[11px] font-bold text-rose-700"
                                >
                                    {{ prov.compras_vencidas_count }} vencidas
                                </span>
                                <span v-else class="text-[11px] text-emerald-600 font-medium">Al día</span>
                            </td>
                            <td class="px-4 py-3 text-right font-medium text-[#1A1A1A]">
                                {{ Number(prov.limite_credito || 0) > 0 ? formatGs(prov.limite_credito) : 'Sin límite' }}
                            </td>
                            <td class="px-4 py-3 text-right font-extrabold">
                                <span :class="Number(prov.saldo_pendiente_cache || 0) > 0 ? 'text-red-600' : 'text-emerald-600'">
                                    {{ formatGs(prov.saldo_pendiente_cache) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <Link
                                    :href="`/cuentas-pagar/${prov.id}`"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-[#221BE7] px-3 py-1.5 text-[11px] font-bold text-white hover:bg-[#1b15be] transition shadow-sm"
                                >
                                    <AppIcon name="credit-card" class-name="h-3.5 w-3.5" />
                                    <span>Estado de Cuenta</span>
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="proveedores.data.length === 0">
                            <td colspan="7" class="py-12 text-center text-[#757575]">
                                No se encontraron proveedores con los filtros aplicados.
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="border-t border-[#E5E5E5] p-3">
                    <Pagination :links="proveedores.links" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
