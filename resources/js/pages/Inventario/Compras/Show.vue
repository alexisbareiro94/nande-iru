<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import { usePermissions } from '../../../composables/usePermissions';
import type { Compra } from '../../../types';

const props = defineProps<{
    compra: Compra;
}>();

const { canManageInventory } = usePermissions();

const showCancelModal = ref(false);
const cancelForm = useForm({
    motivo: '',
});

const openCancelModal = () => {
    cancelForm.reset();
    cancelForm.clearErrors();
    showCancelModal.value = true;
};

const closeCancelModal = () => {
    if (cancelForm.processing) return;
    showCancelModal.value = false;
};

const submitCancel = () => {
    cancelForm.post(`/compras/${props.compra.id}/anular`, {
        preserveScroll: true,
        onSuccess: () => {
            showCancelModal.value = false;
        },
    });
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
    <AppLayout :title="`Factura Compra ${compra.nro_factura_compra}`">
        <div class="space-y-6 max-w-4xl mx-auto">
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span
                            class="rounded px-2 py-0.5 text-xs font-bold uppercase"
                            :class="compra.estado === 'anulada' ? 'bg-rose-700 text-white' : 'bg-[#221BE7] text-white'"
                        >
                            {{ compra.estado === 'anulada' ? 'Compra Anulada' : 'Factura Compra' }}
                        </span>
                        <h2
                            class="text-2xl font-bold tracking-tight"
                            :class="compra.estado === 'anulada' ? 'text-[#757575] line-through' : 'text-[#1A1A1A]'"
                        >
                            {{ compra.nro_factura_compra }}
                        </h2>
                    </div>
                    <p class="text-xs text-[#757575] mt-0.5">
                        Registrado el {{ new Date(compra.created_at).toLocaleString('es-PY') }} por {{ compra.creator?.name || 'Sistema' }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        href="/compras"
                        class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                    >
                        Volver al Historial
                    </Link>
                    <Link
                        v-if="compra.condicion_compra === 'credito' && compra.proveedor_id"
                        :href="`/cuentas-pagar/${compra.proveedor_id}`"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                    >
                        <AppIcon name="credit-card" class-name="h-4 w-4 text-[#221BE7]" />
                        <span>Cuenta por Pagar</span>
                    </Link>
                    <Link
                        href="/kardex"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1a14b5] transition-colors"
                    >
                        <AppIcon name="clipboard-list" class-name="h-4 w-4" />
                        <span>Ver en Kardex</span>
                    </Link>
                    <button
                        v-if="compra.estado !== 'anulada' && canManageInventory"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-rose-300 bg-white px-4 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50 transition-colors focus:outline-none focus:ring-2 focus:ring-rose-500"
                        @click="openCancelModal"
                    >
                        <AppIcon name="alert-triangle" class-name="h-4 w-4" />
                        <span>Anular Compra</span>
                    </button>
                </div>
            </div>

            <!-- Cancellation Banner (if voided) -->
            <div
                v-if="compra.estado === 'anulada'"
                class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-rose-900 space-y-2"
            >
                <div class="flex items-start gap-3">
                    <div class="rounded-xl bg-rose-100 p-2 text-rose-700 shrink-0">
                        <AppIcon name="alert-triangle" class-name="h-5 w-5" />
                    </div>
                    <div class="flex-1 space-y-1">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1">
                            <h4 class="text-sm font-bold text-rose-900 uppercase tracking-wider">
                                Factura de Compra Anulada
                            </h4>
                            <span v-if="compra.anulado_at" class="text-xs text-rose-700">
                                Anulada el {{ new Date(compra.anulado_at).toLocaleString('es-PY') }}
                            </span>
                        </div>
                        <p v-if="compra.anulador" class="text-xs text-rose-800">
                            Responsable: <span class="font-semibold">{{ compra.anulador.name }}</span>
                        </p>
                        <div v-if="compra.anulacion_motivo" class="text-xs text-rose-900 bg-white rounded-xl p-3 border border-rose-200 mt-2">
                            <span class="font-bold text-rose-800 block mb-0.5">Motivo de Anulación:</span>
                            <p class="whitespace-pre-line">{{ compra.anulacion_motivo }}</p>
                        </div>
                        <p class="text-[11px] text-rose-700 pt-1">
                            Aviso: Los artículos ingresados fueron revertidos del stock físico de cada producto y asentados en el Kardex como contra-asiento de anulación.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Summary Cards -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-[#757575]">Proveedor</span>
                    <p class="text-sm font-bold text-[#1A1A1A] mt-1">{{ compra.proveedor?.razon_social }}</p>
                    <p class="text-xs text-[#757575]">RUC: {{ compra.proveedor?.ruc }}</p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-[#757575]">Emisión & Pago</span>
                    <p class="text-sm font-bold text-[#1A1A1A] mt-1">Fecha: {{ String(compra.fecha_compra).substring(0, 10) }}</p>
                    <p class="text-xs text-[#757575] capitalize">Condición: {{ compra.condicion_compra }}</p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-[#757575]">Total Factura</span>
                    <p
                        class="text-lg font-black mt-0.5"
                        :class="compra.estado === 'anulada' ? 'text-[#757575] line-through' : 'text-[#221BE7]'"
                    >
                        {{ formatGs(compra.total) }}
                    </p>
                    <p class="text-xs text-[#757575]">IVA Liquidado: {{ formatGs(compra.monto_iva) }}</p>
                </div>
            </div>

            <!-- Accounts Payable Banner (if credit purchase) -->
            <div
                v-if="compra.condicion_compra === 'credito'"
                class="rounded-2xl border border-[#E5E5E5] bg-white p-5 shadow-sm"
            >
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-[#E5E5E5] pb-3">
                    <div class="flex items-center gap-2">
                        <AppIcon name="credit-card" class-name="h-5 w-5 text-[#221BE7]" />
                        <h4 class="text-sm font-bold text-[#1A1A1A]">Estado de Cuenta por Pagar</h4>
                    </div>
                    <div class="flex items-center gap-2">
                        <span
                            class="rounded-full px-2.5 py-0.5 text-xs font-bold uppercase"
                            :class="(compra.estado_pago === 'pagada' || compra.estado_pago === 'pagado') ? 'bg-emerald-100 text-emerald-800' : (compra.estado_pago === 'parcial' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800')"
                        >
                            {{ compra.estado_pago || 'Pendiente' }}
                        </span>
                        <Link
                            v-if="compra.proveedor_id && compra.estado !== 'anulada' && Number(compra.saldo_pendiente || 0) > 0"
                            :href="`/cuentas-pagar/${compra.proveedor_id}`"
                            class="rounded-xl bg-[#221BE7] px-3 py-1.5 text-xs font-bold text-white hover:bg-[#1b15be] transition shadow-sm"
                        >
                            Registrar Pago
                        </Link>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-4">
                    <div>
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-[#757575]">Vencimiento</span>
                        <p class="text-sm font-bold text-[#1A1A1A] mt-0.5">
                            {{ compra.fecha_vencimiento ? String(compra.fecha_vencimiento).substring(0, 10) : 'Sin vencimiento' }}
                        </p>
                    </div>
                    <div>
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-[#757575]">Monto Pagado</span>
                        <p class="text-sm font-bold text-emerald-600 mt-0.5">
                            {{ formatGs(compra.monto_pagado || 0) }}
                        </p>
                    </div>
                    <div>
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-[#757575]">Saldo Pendiente</span>
                        <p class="text-sm font-extrabold text-red-600 mt-0.5">
                            {{ formatGs(compra.saldo_pendiente ?? compra.total) }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Items Table Card -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white overflow-hidden">
                <div class="p-4 border-b border-[#E5E5E5] flex items-center justify-between">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-[#757575]">
                        Detalle de Productos Ingresados
                    </h3>
                    <span v-if="compra.estado === 'anulada'" class="text-xs font-semibold text-rose-700 bg-rose-50 px-2 py-0.5 rounded-lg border border-rose-200">
                        Stock Revertido
                    </span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th scope="col" class="py-3 px-4">Producto</th>
                                <th scope="col" class="py-3 px-4">Medida</th>
                                <th scope="col" class="py-3 px-4 text-center">Cantidad</th>
                                <th scope="col" class="py-3 px-4 text-right">Costo Unit. Compra</th>
                                <th scope="col" class="py-3 px-4 text-center">Tasa IVA</th>
                                <th scope="col" class="py-3 px-4 text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5] text-[#1A1A1A]">
                            <tr
                                v-for="item in compra.items"
                                :key="item.id"
                                class="hover:bg-[#F5F5F5]/60 transition-colors"
                                :class="compra.estado === 'anulada' ? 'opacity-70' : ''"
                            >
                                <td class="py-3.5 px-4 font-semibold text-[#1A1A1A]">
                                    {{ item.producto?.nombre || 'Producto' }}
                                    <span v-if="item.producto?.codigo_sku" class="text-[11px] text-[#757575] block font-mono">
                                        SKU: {{ item.producto.codigo_sku }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 font-bold text-[#221BE7]">
                                    {{ item.producto?.medida_cubierta || '—' }}
                                </td>
                                <td class="py-3.5 px-4 text-center font-bold text-sm">
                                    {{ item.cantidad }}
                                </td>
                                <td class="py-3.5 px-4 text-right font-medium text-[#1A1A1A]">
                                    {{ formatGs(item.costo_unitario_compra) }}
                                </td>
                                <td class="py-3.5 px-4 text-center text-[#757575]">
                                    IVA {{ item.tasa_iva }}%
                                </td>
                                <td class="py-3.5 px-4 text-right font-bold text-[#1A1A1A]">
                                    {{ formatGs(item.subtotal) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Footer totals breakdown -->
                <div class="border-t border-[#E5E5E5] bg-[#F5F5F5] p-4 flex justify-end">
                    <div class="w-72 space-y-1.5 text-xs">
                        <div class="flex justify-between text-[#757575]">
                            <span>Subtotal Neto:</span>
                            <span>{{ formatGs(compra.subtotal_neto) }}</span>
                        </div>
                        <div class="flex justify-between text-[#757575]">
                            <span>Monto IVA Total:</span>
                            <span>{{ formatGs(compra.monto_iva) }}</span>
                        </div>
                        <div class="border-t border-[#E5E5E5] pt-1.5 flex justify-between font-bold text-sm text-[#1A1A1A]">
                            <span>Total Factura:</span>
                            <span :class="compra.estado === 'anulada' ? 'text-[#757575] line-through' : 'text-[#221BE7]'">
                                {{ formatGs(compra.total) }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Cancellation Confirmation Modal -->
        <div
            v-if="showCancelModal"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-xs"
            @keydown.esc="closeCancelModal"
        >
            <div
                class="w-full max-w-lg rounded-2xl border border-[#E5E5E5] bg-white p-6 shadow-xl space-y-5"
                role="dialog"
                aria-modal="true"
                aria-labelledby="cancel-modal-title"
            >
                <div class="flex items-start justify-between">
                    <div class="flex items-center gap-2.5">
                        <div class="rounded-xl bg-rose-100 p-2 text-rose-700">
                            <AppIcon name="alert-triangle" class-name="h-5 w-5" />
                        </div>
                        <div>
                            <h3 id="cancel-modal-title" class="text-base font-bold text-[#1A1A1A]">
                                Anular Factura de Compra
                            </h3>
                            <p class="text-xs text-[#757575]">
                                Factura N° {{ compra.nro_factura_compra }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1 text-[#757575] hover:bg-[#F5F5F5] transition-colors"
                        @click="closeCancelModal"
                    >
                        <AppIcon name="x" class-name="h-4 w-4" />
                    </button>
                </div>

                <div class="rounded-xl bg-amber-50 border border-amber-200 p-3 text-xs text-amber-900 space-y-1">
                    <p class="font-bold flex items-center gap-1.5">
                        <AppIcon name="alert-circle" class-name="h-4 w-4 text-amber-700" />
                        <span>Reversión de Inventario Físico</span>
                    </p>
                    <p>
                        Al anular esta compra, se descontarán del stock físico las cantidades ingresadas por cada producto y se registrará un contra-asiento de tipo <span class="font-semibold">"anulación de compra"</span> en el Kardex.
                    </p>
                </div>

                <!-- Products to revert list -->
                <div class="space-y-1.5">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">
                        Artículos a descontar del inventario:
                    </span>
                    <div class="max-h-40 overflow-y-auto divide-y divide-[#E5E5E5] rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-2 text-xs">
                        <div
                            v-for="item in compra.items"
                            :key="item.id"
                            class="py-1.5 px-2 flex items-center justify-between"
                        >
                            <div class="truncate pr-2">
                                <span class="font-semibold text-[#1A1A1A] block truncate">
                                    {{ item.producto?.nombre }}
                                </span>
                                <span class="text-[10px] text-[#757575]">
                                    Stock actual: {{ item.producto?.stock_actual ?? '—' }} | Medida: {{ item.producto?.medida_cubierta || '—' }}
                                </span>
                            </div>
                            <span class="font-bold text-rose-700 shrink-0">
                                -{{ item.cantidad }} un.
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Reason Input Form -->
                <form @submit.prevent="submitCancel" class="space-y-4">
                    <div>
                        <label for="motivo_anulacion" class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                            Motivo de la Anulación <span class="text-rose-600">*</span>
                        </label>
                        <textarea
                            id="motivo_anulacion"
                            v-model="cancelForm.motivo"
                            rows="3"
                            placeholder="Ingrese la justificación de la anulación (ej. Error en proveedor, factura duplicada, devolución física al distribuidor)..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-rose-600 focus:bg-white focus:outline-none focus:ring-1 focus:ring-rose-600"
                            :disabled="cancelForm.processing"
                            required
                        ></textarea>
                        <div v-if="cancelForm.errors.motivo" class="text-xs text-rose-600 mt-1 font-medium">
                            {{ cancelForm.errors.motivo }}
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                            :disabled="cancelForm.processing"
                            @click="closeCancelModal"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-rose-700 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-800 transition-colors disabled:opacity-50 focus:outline-none focus:ring-2 focus:ring-rose-600"
                            :disabled="cancelForm.processing || cancelForm.motivo.trim().length < 3"
                        >
                            <span v-if="cancelForm.processing">Procesando...</span>
                            <span v-else>Confirmar Anulación</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
