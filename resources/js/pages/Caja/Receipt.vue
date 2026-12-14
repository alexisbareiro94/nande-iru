<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppIcon from '../../components/ui/AppIcon.vue';
import type { Cobro } from '../../types';

defineProps<{
    cobro: Cobro;
}>();

const formatGs = (amount: number | string | null | undefined) => {
    return new Intl.NumberFormat('es-PY', {
        style: 'currency',
        currency: 'PYG',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));
};

const formatDate = (isoStr: string | null | undefined) => {
    if (!isoStr) return '-';
    return new Date(isoStr).toLocaleDateString('es-PY', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const printReceipt = () => {
    window.print();
};
</script>

<template>
    <div class="min-h-screen bg-[#F5F5F5] p-4 sm:p-8 flex flex-col items-center">
        <Head :title="`Recibo #${cobro.numero_recibo}`" />

        <!-- Print Actions Bar (Hidden on print) -->
        <div class="mb-6 flex w-full max-w-md items-center justify-between print:hidden">
            <Link
                href="/caja"
                class="inline-flex items-center gap-2 text-xs font-semibold text-[#757575] hover:text-[#221BE7]"
            >
                <AppIcon name="arrow-left" class-name="h-4 w-4" />
                <span>Volver a Caja</span>
            </Link>

            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-bold text-white shadow hover:bg-[#1b15be]"
                @click="printReceipt"
            >
                <AppIcon name="file-text" class-name="h-4 w-4" />
                <span>Imprimir Recibo</span>
            </button>
        </div>

        <!-- Receipt Ticket Box -->
        <div class="w-full max-w-md rounded-2xl border border-[#E5E5E5] bg-white p-6 shadow-sm print:border-none print:shadow-none print:p-0">
            <!-- Header -->
            <div class="text-center border-b border-[#E5E5E5] pb-4 space-y-1">
                <h1 class="text-lg font-extrabold tracking-tight text-[#1A1A1A]">
                    ÑANDE IRŨ CENTRO AUTOMOTRIZ
                </h1>
                <p class="text-[11px] text-[#757575]">
                    Alineación 3D • Balanceo • Gomería • Venta de Neumáticos
                </p>
                <p class="text-[11px] text-[#757575]">
                    RUC: 80012345-6 • Asunción, Paraguay
                </p>
                <div class="pt-2 flex flex-col items-center gap-1.5">
                    <span class="rounded bg-black px-2.5 py-0.5 font-mono text-xs font-bold text-white uppercase">
                        RECIBO OFICIAL DE DINERO
                    </span>
                    <span
                        v-if="cobro.estado === 'anulado'"
                        class="rounded border border-red-300 bg-red-100 px-3 py-1 text-xs font-extrabold uppercase tracking-wider text-red-700"
                    >
                        VENTA ANULADA / DEVUELTA
                    </span>
                </div>
            </div>

            <!-- Banner de anulación -->
            <div v-if="cobro.estado === 'anulado'" class="my-3 rounded-xl border border-red-200 bg-red-50 p-3 text-xs text-red-900 space-y-1">
                <p class="font-bold uppercase text-red-700">Detalle de Devolución / Anulación</p>
                <p v-if="cobro.metodo_devolucion">
                    <span class="font-semibold">Método de devolución:</span>
                    <span class="capitalize">{{ cobro.metodo_devolucion.replace('_', ' ') }}</span>
                    <span v-if="cobro.referencia_devolucion"> (Ref: {{ cobro.referencia_devolucion }})</span>
                </p>
                <p v-if="cobro.anulado_at">
                    <span class="font-semibold">Fecha anulación:</span> {{ formatDate(cobro.anulado_at) }}
                </p>
                <p v-if="cobro.anulacion_motivo">
                    <span class="font-semibold">Motivo:</span> {{ cobro.anulacion_motivo }}
                </p>
            </div>

            <!-- Receipt Meta Info -->
            <div class="py-4 border-b border-[#E5E5E5] text-xs space-y-1.5">
                <div class="flex justify-between">
                    <span class="text-[#757575]">Nro. de Recibo:</span>
                    <span class="font-mono font-bold text-[#1A1A1A]">{{ cobro.numero_recibo }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-[#757575]">Fecha y Hora:</span>
                    <span class="font-medium text-[#1A1A1A]">{{ formatDate(cobro.fecha_cobro) }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-[#757575]">Punto de Cobro:</span>
                    <span class="font-medium text-[#1A1A1A]">{{ cobro.sesion_caja?.caja?.nombre || 'Caja Principal' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-[#757575]">Cajero / Operador:</span>
                    <span class="font-medium text-[#1A1A1A]">{{ cobro.creator?.name || 'Sistema' }}</span>
                </div>
            </div>

            <!-- Customer Info -->
            <div class="py-4 border-b border-[#E5E5E5] text-xs space-y-1">
                <span class="text-[10px] font-bold uppercase tracking-wider text-[#757575]">Titular / Pagador:</span>
                <p class="font-bold text-sm text-[#1A1A1A]">
                    {{ cobro.cliente?.nombre_razon_social || 'Consumidor Final' }}
                </p>
                <p class="text-[#757575]">
                    RUC / CI: {{ cobro.cliente?.ruc_ci || 'S/D' }}
                </p>
            </div>

            <!-- Orders Imputed Breakdown -->
            <div class="py-4 border-b border-[#E5E5E5] space-y-3">
                <span class="text-[10px] font-bold uppercase tracking-wider text-[#757575]">Concepto e Imputación de Pago:</span>
                <div
                    v-for="imp in cobro.imputaciones"
                    :key="imp.id"
                    class="rounded-lg bg-[#F5F5F5] p-2.5 text-xs space-y-1"
                >
                    <div class="flex justify-between font-bold">
                        <span>Orden #{{ imp.orden?.numero_orden }}</span>
                        <span class="text-[#221BE7]">{{ formatGs(imp.monto_imputado) }}</span>
                    </div>
                    <div v-if="imp.orden?.items && imp.orden.items.length > 0" class="text-[11px] text-[#757575] space-y-0.5">
                        <div v-for="it in imp.orden.items" :key="it.id" class="flex justify-between">
                            <span>• {{ it.cantidad }}x {{ it.descripcion_historica }}</span>
                            <span>{{ formatGs(it.subtotal_bruto) }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Payment Methods Desglose -->
            <div class="py-4 border-b border-[#E5E5E5] space-y-2 text-xs">
                <span class="text-[10px] font-bold uppercase tracking-wider text-[#757575]">Forma de Cobro:</span>
                <div v-for="m in cobro.metodos" :key="m.id" class="flex justify-between items-center text-xs">
                    <span class="capitalize text-[#1A1A1A]">
                        {{ m.metodo_pago.replace('_', ' ') }}
                        <span v-if="m.referencia_comprobante" class="text-[11px] text-[#757575]">
                            (Ref: {{ m.referencia_comprobante }})
                        </span>
                    </span>
                    <span class="font-bold">{{ formatGs(m.monto) }}</span>
                </div>
            </div>

            <!-- Total Box -->
            <div class="py-4 text-center space-y-1">
                <span class="text-xs uppercase tracking-wider text-[#757575] font-bold">Total Abonado</span>
                <p class="text-2xl font-black text-[#221BE7]">
                    {{ formatGs(cobro.monto_total_cobrado) }}
                </p>
                <p v-if="cobro.observaciones" class="text-xs italic text-[#757575] pt-1">
                    Nota: {{ cobro.observaciones }}
                </p>
            </div>

            <!-- Footer Message -->
            <div class="border-t border-dashed border-[#E5E5E5] pt-4 text-center text-[10px] text-[#757575] space-y-1">
                <p>¡Gracias por su preferencia!</p>
                <p>Conserve este recibo como constancia de su pago.</p>
                <p class="font-mono text-[9px] pt-1">Sistema Ñande Irũ • Impreso el {{ formatDate(new Date().toISOString()) }}</p>
            </div>
        </div>
    </div>
</template>

<style scoped>
@media print {
    body {
        background-color: white !important;
    }
}
</style>
