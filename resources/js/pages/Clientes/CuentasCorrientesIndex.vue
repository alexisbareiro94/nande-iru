<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Pagination from '../../components/ui/Pagination.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { Cliente, PaginatedData } from '../../types';

const props = defineProps<{
    clientes: PaginatedData<Cliente>;
    filters: {
        search?: string;
        con_saldo?: boolean;
        tipo_cliente?: string | null;
    };
    stats: {
        total_deuda_acumulada: number;
        clientes_con_saldo: number;
        clientes_habilitados: number;
        total_limite_otorgado: number;
    };
}>();

const formatGs = (val: number | string | null | undefined) => {
    return new Intl.NumberFormat('es-PY', {
        style: 'currency',
        currency: 'PYG',
        maximumFractionDigits: 0,
    }).format(Number(val || 0));
};

const filterSearch = ref(props.filters.search || '');
const filterConSaldo = ref(Boolean(props.filters.con_saldo));
const filterTipo = ref(props.filters.tipo_cliente || '');

let searchDebounce: ReturnType<typeof setTimeout> | null = null;
watch([filterSearch, filterConSaldo, filterTipo], () => {
    if (searchDebounce) clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
        router.get(
            '/cuentas-corrientes',
            {
                search: filterSearch.value || undefined,
                con_saldo: filterConSaldo.value || undefined,
                tipo_cliente: filterTipo.value || undefined,
            },
            { preserveState: true, replace: true }
        );
    }, 300);
});
</script>

<template>
    <AppLayout title="Cuentas Corrientes y Saldos de Clientes">
        <Head title="Cuentas Corrientes" />

        <div class="space-y-6">
            <!-- Header Card -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm">
                <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div>
                        <div class="flex items-center gap-3">
                            <h1 class="text-xl font-bold tracking-tight text-[#1A1A1A]">
                                Cartera de Cuentas Corrientes
                            </h1>
                            <span class="rounded-full bg-[#221BE7]/10 px-3 py-1 text-xs font-semibold text-[#221BE7]">
                                Créditos y Saldos
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-[#757575]">
                            Monitoreo de deudas acumuladas, límites de crédito por cliente o flota y estados de cuenta en tiempo real.
                        </p>
                    </div>

                    <div class="flex items-center gap-3">
                        <Link
                            href="/facturas"
                            class="inline-flex items-center gap-2 rounded-xl border border-[#E5E5E5] px-4 py-2.5 text-xs font-bold text-[#1A1A1A] hover:bg-[#F5F5F5] transition"
                        >
                            <AppIcon name="clipboard-list" class-name="h-4 w-4 text-[#221BE7]" />
                            <span>Bandeja de Facturación</span>
                        </Link>
                    </div>
                </div>

                <!-- KPI Metric Cards -->
                <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Total Deuda Acumulada</p>
                        <p class="mt-1 text-lg font-extrabold text-red-600">
                            {{ formatGs(stats.total_deuda_acumulada) }}
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">Saldo adeudado en cartera</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Clientes con Deuda</p>
                        <p class="mt-1 text-lg font-extrabold text-[#1A1A1A]">
                            {{ stats.clientes_con_saldo }} clientes
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">Con órdenes pendientes impagas</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Línea de Crédito Otorgada</p>
                        <p class="mt-1 text-lg font-extrabold text-[#221BE7]">
                            {{ formatGs(stats.total_limite_otorgado) }}
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">Límite total asignado</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Clientes Habilitados</p>
                        <p class="mt-1 text-lg font-extrabold text-[#1A1A1A]">
                            {{ stats.clientes_habilitados }} cuentas
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">Con cuenta corriente activa</p>
                    </div>
                </div>
            </div>

            <!-- Filters Bar -->
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-4 rounded-xl border border-[#E5E5E5] bg-white p-4">
                <div class="sm:col-span-2">
                    <label class="block text-[10px] font-bold uppercase text-[#757575] mb-1">Buscar Cliente</label>
                    <input
                        v-model="filterSearch"
                        type="text"
                        placeholder="Buscar por Nombre, RUC o Teléfono..."
                        class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                    />
                </div>

                <div>
                    <label class="block text-[10px] font-bold uppercase text-[#757575] mb-1">Tipo de Cliente</label>
                    <select
                        v-model="filterTipo"
                        class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                    >
                        <option value="">Todos los tipos</option>
                        <option value="particular">Particular</option>
                        <option value="taller_mecanico">Taller Mecánico</option>
                        <option value="flota">Flota Empresarial</option>
                    </select>
                </div>

                <div class="flex items-end pb-1">
                    <label class="flex items-center gap-2 cursor-pointer text-xs font-bold text-[#1A1A1A]">
                        <input
                            v-model="filterConSaldo"
                            type="checkbox"
                            class="rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                        />
                        <span>Solo clientes con saldo pendiente</span>
                    </label>
                </div>
            </div>

            <!-- Clientes Table -->
            <div class="overflow-hidden rounded-xl border border-[#E5E5E5] bg-white shadow-sm">
                <table class="w-full text-left text-xs">
                    <thead class="bg-[#F5F5F5] uppercase text-[#757575] font-semibold">
                        <tr>
                            <th class="px-4 py-3">Cliente / Razón Social</th>
                            <th class="px-4 py-3">RUC / Cédula</th>
                            <th class="px-4 py-3">Tipo</th>
                            <th class="px-4 py-3 text-right">Límite de Crédito</th>
                            <th class="px-4 py-3 text-right">Saldo Deuda</th>
                            <th class="px-4 py-3 text-right">Crédito Disponible</th>
                            <th class="px-4 py-3 text-center">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E5E5E5]">
                        <tr v-for="c in clientes.data" :key="c.id" class="hover:bg-neutral-50 transition">
                            <td class="px-4 py-3">
                                <Link
                                    :href="`/clientes/${c.id}/cuenta-corriente`"
                                    class="font-bold text-[#1A1A1A] hover:text-[#221BE7] hover:underline"
                                >
                                    {{ c.nombre_razon_social }}
                                </Link>
                                <p class="text-[10px] text-[#757575]">{{ c.telefono || 'Sin teléfono' }}</p>
                            </td>
                            <td class="px-4 py-3 font-mono font-medium text-[#757575]">
                                {{ c.ruc_ci || '-' }}
                            </td>
                            <td class="px-4 py-3">
                                <span class="rounded bg-neutral-100 px-2 py-0.5 text-[10px] font-bold text-[#757575]">
                                    {{ c.tipo_cliente }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right font-medium text-[#1A1A1A]">
                                {{ Number(c.limite_credito) > 0 ? formatGs(c.limite_credito) : 'Ilimitado' }}
                            </td>
                            <td class="px-4 py-3 text-right font-extrabold">
                                <span :class="Number(c.saldo_pendiente_cache || 0) > 0 ? 'text-red-600' : 'text-emerald-600'">
                                    {{ formatGs(c.saldo_pendiente_cache) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right font-medium text-[#757575]">
                                <span v-if="Number(c.limite_credito) > 0">
                                    {{ formatGs(Math.max(0, Number(c.limite_credito) - Number(c.saldo_pendiente_cache || 0))) }}
                                </span>
                                <span v-else>-</span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <Link
                                    :href="`/clientes/${c.id}/cuenta-corriente`"
                                    class="rounded-lg bg-[#221BE7] px-3 py-1.5 text-[11px] font-bold text-white hover:bg-[#1b15be] transition shadow-sm"
                                >
                                    Ver Estado de Cuenta
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="clientes.data.length === 0">
                            <td colspan="7" class="py-12 text-center text-[#757575]">
                                No se encontraron clientes habilitados para cuenta corriente con los filtros aplicados.
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="border-t border-[#E5E5E5] p-3">
                    <Pagination :links="clientes.links" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
