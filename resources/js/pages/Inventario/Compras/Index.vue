<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import Pagination from '../../../components/ui/Pagination.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import type { Compra, PaginatedData, Proveedor } from '../../../types';

const props = defineProps<{
    compras: PaginatedData<Compra>;
    proveedores: Array<Pick<Proveedor, 'id' | 'razon_social'>>;
    filters: {
        search?: string;
        proveedor_id?: number | null;
        estado?: string | null;
        fecha_desde?: string | null;
        fecha_hasta?: string | null;
    };
}>();

const search = ref(props.filters.search || '');
const selectedProveedor = ref(props.filters.proveedor_id ? String(props.filters.proveedor_id) : '');
const selectedEstado = ref(props.filters.estado || '');
const fechaDesde = ref(props.filters.fecha_desde || '');
const fechaHasta = ref(props.filters.fecha_hasta || '');

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

const applyFilters = () => {
    router.get(
        '/compras',
        {
            search: search.value || undefined,
            proveedor_id: selectedProveedor.value || undefined,
            estado: selectedEstado.value || undefined,
            fecha_desde: fechaDesde.value || undefined,
            fecha_hasta: fechaHasta.value || undefined,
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
</script>

<template>
    <AppLayout title="Facturas de Compra a Distribuidores">
        <div class="space-y-6">
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                        Facturas de Compra a Distribuidores
                    </h2>
                    <p class="text-xs text-[#757575] mt-0.5">
                        Registro oficial de compras de stock, cálculo de reposición y asientos de entrada en el Kardex.
                    </p>
                </div>
                <Link
                    href="/compras/create"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-semibold text-white hover:bg-[#1a14b5] transition-colors focus:outline-none focus:ring-2 focus:ring-[#221BE7]"
                >
                    <AppIcon name="plus" class-name="h-4 w-4" />
                    <span>Registrar Factura de Compra</span>
                </Link>
            </div>

            <!-- Filters Section -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4 space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
                    <!-- Search Input -->
                    <div class="relative">
                        <AppIcon
                            name="search"
                            class-name="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-[#757575]"
                        />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Nro Factura o Razón Social..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] pl-9 pr-3 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @input="handleSearchInput"
                        />
                    </div>

                    <!-- Proveedor Selector -->
                    <div>
                        <select
                            v-model="selectedProveedor"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        >
                            <option value="">Todos los proveedores</option>
                            <option v-for="p in proveedores" :key="p.id" :value="p.id">
                                {{ p.razon_social }}
                            </option>
                        </select>
                    </div>

                    <!-- Estado Selector -->
                    <div>
                        <select
                            v-model="selectedEstado"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        >
                            <option value="">Todos los estados</option>
                            <option value="registrada">Registradas</option>
                            <option value="anulada">Anuladas</option>
                        </select>
                    </div>

                    <!-- Fecha Desde -->
                    <div>
                        <input
                            v-model="fechaDesde"
                            type="date"
                            placeholder="Desde"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        />
                    </div>

                    <!-- Fecha Hasta -->
                    <div>
                        <input
                            v-model="fechaHasta"
                            type="date"
                            placeholder="Hasta"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        />
                    </div>
                </div>
            </div>

            <!-- Purchases Table Card -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th scope="col" class="py-3 px-4">Factura Nro</th>
                                <th scope="col" class="py-3 px-4">Proveedor</th>
                                <th scope="col" class="py-3 px-4">Fecha Compra</th>
                                <th scope="col" class="py-3 px-4 text-center">Condición</th>
                                <th scope="col" class="py-3 px-4 text-center">Estado</th>
                                <th scope="col" class="py-3 px-4 text-center">Ítems</th>
                                <th scope="col" class="py-3 px-4 text-right">Subtotal Neto</th>
                                <th scope="col" class="py-3 px-4 text-right">IVA</th>
                                <th scope="col" class="py-3 px-4 text-right">Total Factura</th>
                                <th scope="col" class="py-3 px-4 text-right">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5] text-[#1A1A1A]">
                            <tr
                                v-for="compra in compras.data"
                                :key="compra.id"
                                class="hover:bg-[#F5F5F5]/60 transition-colors"
                                :class="compra.estado === 'anulada' ? 'bg-[#F5F5F5]/40 opacity-75' : ''"
                            >
                                <td class="py-3.5 px-4 font-mono font-bold text-[#1A1A1A]">
                                    <span :class="compra.estado === 'anulada' ? 'line-through text-[#757575]' : ''">
                                        {{ compra.nro_factura_compra }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-semibold text-[#1A1A1A]">
                                        {{ compra.proveedor?.razon_social || 'Proveedor eliminado' }}
                                    </div>
                                    <div class="text-[10px] text-[#757575]">
                                        RUC: {{ compra.proveedor?.ruc || '—' }}
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 text-[#757575]">
                                    {{ String(compra.fecha_compra).substring(0, 10) }}
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <span
                                        class="inline-block rounded-md px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider"
                                        :class="compra.condicion_compra === 'contado' ? 'bg-[#221BE7] text-white' : 'bg-amber-700 text-white'"
                                    >
                                        {{ compra.condicion_compra }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <span
                                        class="inline-block rounded-md px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider"
                                        :class="compra.estado === 'anulada' ? 'bg-rose-700 text-white' : 'bg-emerald-700 text-white'"
                                    >
                                        {{ compra.estado === 'anulada' ? 'Anulada' : 'Registrada' }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-center font-medium text-[#1A1A1A]">
                                    {{ compra.items_count || 0 }} productos
                                </td>
                                <td class="py-3.5 px-4 text-right font-medium text-[#757575]">
                                    {{ formatGs(compra.subtotal_neto) }}
                                </td>
                                <td class="py-3.5 px-4 text-right font-medium text-[#757575]">
                                    {{ formatGs(compra.monto_iva) }}
                                </td>
                                <td
                                    class="py-3.5 px-4 text-right font-bold"
                                    :class="compra.estado === 'anulada' ? 'text-[#757575] line-through' : 'text-[#221BE7]'"
                                >
                                    {{ formatGs(compra.total) }}
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    <Link
                                        :href="`/compras/${compra.id}`"
                                        class="inline-flex items-center gap-1 rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] hover:text-[#221BE7] transition-colors"
                                    >
                                        <span>Detalles</span>
                                        <AppIcon name="chevron-right" class-name="h-3 w-3" />
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="compras.data.length === 0">
                                <td colspan="10" class="py-12 text-center text-[#757575]">
                                    <AppIcon name="shopping-cart" class-name="mx-auto h-8 w-8 text-[#B1B1B1] mb-2" />
                                    <p class="font-medium">No se encontraron facturas de compra registradas.</p>
                                    <p class="text-[11px] mt-0.5">Haga clic en "Registrar Factura de Compra" para asentar stock de proveedores.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination footer -->
                <div v-if="compras.links.length > 3" class="border-t border-[#E5E5E5] px-4 pb-4">
                    <Pagination :links="compras.links" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
