<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import Modal from '../../../components/ui/Modal.vue';
import Pagination from '../../../components/ui/Pagination.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import type { MovimientoStock, PaginatedData, Producto } from '../../../types';

const props = defineProps<{
    movimientos: PaginatedData<MovimientoStock>;
    productos: Array<Pick<Producto, 'id' | 'nombre' | 'codigo_sku' | 'stock_actual'>>;
    tipos: Array<{ value: string; label: string; es_entrada: boolean }>;
    filters: {
        search?: string;
        producto_id?: number | null;
        tipo?: string | null;
        fecha_desde?: string | null;
        fecha_hasta?: string | null;
    };
}>();

const search = ref(props.filters.search || '');
const selectedProducto = ref(props.filters.producto_id ? String(props.filters.producto_id) : '');
const selectedTipo = ref(props.filters.tipo || '');
const fechaDesde = ref(props.filters.fecha_desde || '');
const fechaHasta = ref(props.filters.fecha_hasta || '');

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

const applyFilters = () => {
    router.get(
        '/kardex',
        {
            search: search.value || undefined,
            producto_id: selectedProducto.value || undefined,
            tipo: selectedTipo.value || undefined,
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

// Modal for manual adjustment
const isModalOpen = ref(false);

const adjustForm = useForm({
    producto_id: '' as number | '',
    tipo: 'ajuste_positivo',
    cantidad: 1,
    motivo: '',
});

const openAdjustModal = () => {
    adjustForm.reset();
    adjustForm.clearErrors();
    adjustForm.tipo = 'ajuste_positivo';
    adjustForm.cantidad = 1;
    isModalOpen.value = true;
};

const closeAdjustModal = () => {
    isModalOpen.value = false;
    adjustForm.reset();
    adjustForm.clearErrors();
};

const submitAdjust = () => {
    adjustForm.post('/kardex/ajustes', {
        onSuccess: () => closeAdjustModal(),
    });
};

const formatGs = (amount: number | string) => {
    return new Intl.NumberFormat('es-PY', {
        style: 'currency',
        currency: 'PYG',
        maximumFractionDigits: 0,
    }).format(Number(amount));
};

const tipoBadgeColor = (tipo: string) => {
    switch (tipo) {
        case 'compra':
            return 'bg-[#221BE7] text-white';
        case 'ajuste_positivo':
            return 'bg-emerald-700 text-white';
        case 'anulacion_venta':
            return 'bg-teal-700 text-white';
        case 'anulacion_compra':
            return 'bg-rose-700 text-white';
        case 'venta':
            return 'bg-amber-700 text-white';
        case 'ajuste_negativo':
            return 'bg-red-700 text-white';
        case 'consumo_interno':
            return 'bg-purple-700 text-white';
        default:
            return 'bg-[#757575] text-white';
    }
};

const isEntrada = (tipo: string) => {
    return ['compra', 'ajuste_positivo', 'anulacion_venta'].includes(tipo);
};
</script>

<template>
    <AppLayout title="Kardex de Inventario">
        <div class="space-y-6">
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                        Kardex de Inventario
                    </h2>
                    <p class="text-xs text-[#757575] mt-0.5">
                        Historial inmutable y auditable de movimientos físicos: entradas, salidas, ventas y ajustes manuales.
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-semibold text-white hover:bg-[#1a14b5] transition-colors focus:outline-none focus:ring-2 focus:ring-[#221BE7]"
                    @click="openAdjustModal"
                >
                    <AppIcon name="plus" class-name="h-4 w-4" />
                    <span>Ajuste Manual de Stock</span>
                </button>
            </div>

            <!-- Filters Section -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4 space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
                    <!-- Search Input -->
                    <div class="relative md:col-span-1">
                        <AppIcon
                            name="search"
                            class-name="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-[#757575]"
                        />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Buscar en Kardex..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] pl-9 pr-3 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @input="handleSearchInput"
                        />
                    </div>

                    <!-- Producto Selector -->
                    <div>
                        <select
                            v-model="selectedProducto"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        >
                            <option value="">Todos los productos</option>
                            <option v-for="p in productos" :key="p.id" :value="p.id">
                                {{ p.nombre }}
                            </option>
                        </select>
                    </div>

                    <!-- Tipo Selector -->
                    <div>
                        <select
                            v-model="selectedTipo"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        >
                            <option value="">Todos los tipos</option>
                            <option v-for="t in tipos" :key="t.value" :value="t.value">
                                {{ t.label }}
                            </option>
                        </select>
                    </div>

                    <!-- Fecha Desde -->
                    <div>
                        <input
                            v-model="fechaDesde"
                            type="date"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        />
                    </div>

                    <!-- Fecha Hasta -->
                    <div>
                        <input
                            v-model="fechaHasta"
                            type="date"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        />
                    </div>
                </div>
            </div>

            <!-- Kardex Table Card -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th scope="col" class="py-3 px-4">Fecha & Hora</th>
                                <th scope="col" class="py-3 px-4">Producto & Medida</th>
                                <th scope="col" class="py-3 px-4">Tipo Movimiento</th>
                                <th scope="col" class="py-3 px-4 text-center">Cantidad</th>
                                <th scope="col" class="py-3 px-4 text-center">Stock Resultante</th>
                                <th scope="col" class="py-3 px-4 text-right">Costo Momento</th>
                                <th scope="col" class="py-3 px-4">Motivo / Documento</th>
                                <th scope="col" class="py-3 px-4">Usuario</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5] text-[#1A1A1A]">
                            <tr
                                v-for="mov in movimientos.data"
                                :key="mov.id"
                                class="hover:bg-[#F5F5F5]/60 transition-colors"
                            >
                                <td class="py-3.5 px-4 font-mono text-[#757575] whitespace-nowrap">
                                    {{ new Date(mov.created_at).toLocaleString('es-PY') }}
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-semibold text-[#1A1A1A]">
                                        {{ mov.producto?.nombre || 'Producto' }}
                                    </div>
                                    <div v-if="mov.producto?.medida_cubierta" class="text-[10px] text-[#221BE7] font-bold">
                                        {{ mov.producto.medida_cubierta }}
                                    </div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <span
                                        class="inline-block rounded-md px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider whitespace-nowrap"
                                        :class="tipoBadgeColor(mov.tipo)"
                                    >
                                        {{ mov.tipo.replace('_', ' ') }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-center font-bold text-sm">
                                    <span :class="isEntrada(mov.tipo) ? 'text-emerald-700' : 'text-red-700'">
                                        {{ isEntrada(mov.tipo) ? '+' : '-' }}{{ mov.cantidad }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-center font-black text-sm text-[#1A1A1A]">
                                    {{ mov.stock_resultante }}
                                </td>
                                <td class="py-3.5 px-4 text-right font-medium text-[#757575]">
                                    {{ formatGs(mov.costo_unitario_momento) }}
                                </td>
                                <td class="py-3.5 px-4 text-[#1A1A1A] max-w-xs">
                                    {{ mov.motivo || '—' }}
                                </td>
                                <td class="py-3.5 px-4 text-[#757575] whitespace-nowrap">
                                    {{ mov.creator?.name || 'Sistema' }}
                                </td>
                            </tr>
                            <tr v-if="movimientos.data.length === 0">
                                <td colspan="8" class="py-12 text-center text-[#757575]">
                                    <AppIcon name="clipboard-list" class-name="mx-auto h-8 w-8 text-[#B1B1B1] mb-2" />
                                    <p class="font-medium">No se registran movimientos en el Kardex con los filtros aplicados.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination footer -->
                <div v-if="movimientos.links.length > 3" class="border-t border-[#E5E5E5] px-4 pb-4">
                    <Pagination :links="movimientos.links" />
                </div>
            </div>

            <!-- Modal for Manual Stock Adjustment -->
            <Modal
                :show="isModalOpen"
                title="Ajuste Manual de Inventario"
                max-width="md"
                @close="closeAdjustModal"
            >
                <form @submit.prevent="submitAdjust" class="space-y-4">
                    <div>
                        <label for="adj-prod" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                            Producto *
                        </label>
                        <select
                            id="adj-prod"
                            v-model="adjustForm.producto_id"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option value="">Seleccione el producto...</option>
                            <option v-for="p in productos" :key="p.id" :value="p.id">
                                {{ p.nombre }} (Stock actual: {{ p.stock_actual }})
                            </option>
                        </select>
                        <p v-if="adjustForm.errors.producto_id" class="mt-1 text-xs text-red-600 font-medium">
                            {{ adjustForm.errors.producto_id }}
                        </p>
                    </div>

                    <div>
                        <label for="adj-tipo" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                            Tipo de Ajuste *
                        </label>
                        <select
                            id="adj-tipo"
                            v-model="adjustForm.tipo"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option value="ajuste_positivo">Ajuste Positivo (+ Entrada por recuento físico)</option>
                            <option value="ajuste_negativo">Ajuste Negativo (- Salida por merma o rotura)</option>
                            <option value="consumo_interno">Consumo Interno (- Uso en taller/auxilio)</option>
                        </select>
                        <p v-if="adjustForm.errors.tipo" class="mt-1 text-xs text-red-600 font-medium">
                            {{ adjustForm.errors.tipo }}
                        </p>
                    </div>

                    <div>
                        <label for="adj-qty" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                            Cantidad a Ajustar *
                        </label>
                        <input
                            id="adj-qty"
                            v-model.number="adjustForm.cantidad"
                            type="number"
                            min="0.01"
                            step="any"
                            required
                            placeholder="1"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="adjustForm.errors.cantidad" class="mt-1 text-xs text-red-600 font-medium">
                            {{ adjustForm.errors.cantidad }}
                        </p>
                    </div>

                    <div>
                        <label for="adj-motivo" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                            Motivo / Justificación de Auditoría *
                        </label>
                        <textarea
                            id="adj-motivo"
                            v-model="adjustForm.motivo"
                            required
                            rows="2"
                            maxlength="255"
                            placeholder="Ej: Diferencia en conteo físico de inventario de fin de mes..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="adjustForm.errors.motivo" class="mt-1 text-xs text-red-600 font-medium">
                            {{ adjustForm.errors.motivo }}
                        </p>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-4 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-medium text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                            @click="closeAdjustModal"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="adjustForm.processing"
                            class="rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1a14b5] transition-colors disabled:opacity-50"
                        >
                            {{ adjustForm.processing ? 'Aplicando...' : 'Aplicar Ajuste' }}
                        </button>
                    </div>
                </form>
            </Modal>
        </div>
    </AppLayout>
</template>
