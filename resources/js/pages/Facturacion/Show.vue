<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { Factura, SesionCaja } from '../../types';

const props = defineProps<{
    factura: Factura;
    sesionActiva: SesionCaja | null;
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

const printInvoice = () => {
    window.print();
};

const anularFactura = () => {
    if (!confirm(`¿Confirma anular la Factura N° ${props.factura.nro_completo}? Las órdenes vinculadas quedarán liberadas.`)) {
        return;
    }
    router.post(`/facturas/${props.factura.id}/anular`, {}, {
        preserveScroll: true,
    });
};

// Modal de Cobro Diferido en Caja
const isPayModalOpen = ref(false);
const payForm = useForm({
    sesion_caja_id: props.sesionActiva?.id || 0,
    metodos_pago: [
        {
            metodo_pago: 'efectivo',
            monto: Number(props.factura.total_factura || 0),
            referencia_comprobante: '',
        },
    ],
    observaciones: `Cobro diferido de Factura ${props.factura.nro_completo}`,
});

const openPayModal = () => {
    if (!props.sesionActiva) {
        alert('Debe tener una sesión de caja abierta para registrar el cobro.');
        return;
    }
    payForm.sesion_caja_id = props.sesionActiva.id;
    payForm.metodos_pago = [
        {
            metodo_pago: 'efectivo',
            monto: Number(props.factura.total_factura || 0),
            referencia_comprobante: '',
        },
    ];
    isPayModalOpen.value = true;
};

const submitPayment = () => {
    payForm.post(`/facturas/${props.factura.id}/cobrar`, {
        onSuccess: () => {
            isPayModalOpen.value = false;
        },
    });
};

const totalAbonado = computed(() => {
    return payForm.metodos_pago.reduce((acc, m) => acc + Number(m.monto || 0), 0);
});

// Comprobación si la factura ya fue pagada
const isFullyPaid = computed(() => {
    if (!props.factura.ordenes || props.factura.ordenes.length === 0) return false;
    return props.factura.ordenes.every(o => Number(o.saldo_pendiente || 0) <= 0);
});
</script>

<template>
    <AppLayout title="Factura Legal Preimpresa">
        <Head :title="`Factura N° ${factura.nro_completo || factura.numero_factura}`" />

        <div class="space-y-6">
            <!-- Top Controls (Invisible en impresión) -->
            <div class="no-print rounded-xl border border-[#E5E5E5] bg-white p-4 shadow-sm">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-center gap-3">
                        <Link
                            href="/facturas"
                            class="rounded-lg border border-[#E5E5E5] p-2 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#1A1A1A] transition"
                        >
                            <AppIcon name="arrow-left" class-name="h-4 w-4" />
                        </Link>
                        <div>
                            <div class="flex items-center gap-2">
                                <h1 class="text-base font-bold text-[#1A1A1A]">
                                    Factura N° {{ factura.nro_completo || factura.numero_factura }}
                                </h1>
                                <span
                                    class="rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase"
                                    :class="factura.estado === 'emitida' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'"
                                >
                                    {{ factura.estado }}
                                </span>
                                <span
                                    v-if="isFullyPaid"
                                    class="rounded-full bg-blue-100 px-2.5 py-0.5 text-[10px] font-bold text-blue-800"
                                >
                                    Cancelada / Pagada
                                </span>
                                <span
                                    v-else
                                    class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-bold text-amber-800"
                                >
                                    Saldo Pendiente
                                </span>
                            </div>
                            <p class="text-xs text-[#757575]">
                                Timbrado N° {{ factura.timbrado }} · Emisión: {{ formatDate(factura.fecha_emision) }}
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            v-if="!isFullyPaid && factura.estado === 'emitida' && sesionActiva"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-bold text-white shadow-sm hover:bg-emerald-700 transition"
                            @click="openPayModal"
                        >
                            <AppIcon name="credit-card" class-name="h-4 w-4" />
                            <span>Cobrar en Caja Activa</span>
                        </button>
                        <Link
                            :href="`/facturas/${factura.id}/imprimir`"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-[#1b15be] transition"
                        >
                            <AppIcon name="printer" class-name="h-4 w-4" />
                            <span>Imprimir Factura Legal</span>
                        </Link>
                        <button
                            v-if="factura.estado === 'emitida'"
                            type="button"
                            class="rounded-xl border border-red-200 px-3 py-2 text-xs font-bold text-red-600 hover:bg-red-50 transition"
                            @click="anularFactura"
                        >
                            Anular Factura
                        </button>
                    </div>
                </div>
            </div>

            <!-- COMPROBANTE FÍSICO / PREIMPRESO (Optimizado para pantalla e impresión oficial) -->
            <div class="printable-invoice mx-auto max-w-4xl rounded-2xl border-2 border-neutral-900 bg-white p-8 text-[#1A1A1A] shadow-md font-sans">
                <!-- Encabezado Oficial -->
                <div class="grid grid-cols-12 gap-4 border-b-2 border-neutral-900 pb-4">
                    <div class="col-span-7 pr-4">
                        <h2 class="text-xl font-black uppercase tracking-tight text-[#1A1A1A]">
                            Ñande Irũ Centro Automotriz
                        </h2>
                        <p class="text-[11px] font-semibold text-[#757575] mt-0.5">
                            De Alexis González · Servicios de Alineación 3D, Balanceo, Gomería y Venta de Neumáticos
                        </p>
                        <p class="text-[10px] text-[#757575] mt-1">
                            Casa Central: Avda. Principal N° 1240 · Tel: (0981) 123-456 · Asunción - Paraguay
                        </p>
                    </div>

                    <div class="col-span-5 rounded-xl border border-neutral-900 p-3 text-center bg-[#FAFAFA]">
                        <p class="text-xs font-bold uppercase tracking-wider text-neutral-800">
                            TIMBRADO N° {{ factura.timbrado }}
                        </p>
                        <p class="text-[10px] text-neutral-600">
                            Válido desde: 01/01/2026 hasta: 31/12/2026
                        </p>
                        <p class="mt-1 text-xs font-bold text-neutral-800">
                            RUC: 80012345-6
                        </p>
                        <p class="mt-1 text-sm font-black tracking-widest text-[#221BE7]">
                            FACTURA
                        </p>
                        <p class="text-sm font-mono font-black text-neutral-900">
                            N° {{ factura.nro_completo || `${factura.establecimiento}-${factura.punto_expedicion}-${factura.numero_factura}` }}
                        </p>
                    </div>
                </div>

                <!-- Datos del Cliente y Condición de Venta -->
                <div class="grid grid-cols-12 gap-3 border-b-2 border-neutral-900 py-3 text-xs">
                    <div class="col-span-8 space-y-1">
                        <div class="flex">
                            <span class="w-32 font-bold uppercase text-[#757575]">Fecha de Emisión:</span>
                            <span class="font-bold text-[#1A1A1A]">{{ formatDate(factura.fecha_emision) }}</span>
                        </div>
                        <div class="flex">
                            <span class="w-32 font-bold uppercase text-[#757575]">Señor(es):</span>
                            <span class="font-extrabold text-[#1A1A1A]">{{ factura.razon_social_impresa }}</span>
                        </div>
                        <div class="flex">
                            <span class="w-32 font-bold uppercase text-[#757575]">RUC / C.I. N°:</span>
                            <span class="font-mono font-bold text-[#1A1A1A]">{{ factura.ruc_ci_impreso }}</span>
                        </div>
                    </div>

                    <div class="col-span-4 space-y-1">
                        <div class="flex items-center justify-between">
                            <span class="font-bold uppercase text-[#757575]">Condición de Venta:</span>
                            <div class="flex items-center gap-3">
                                <label class="flex items-center gap-1 font-bold">
                                    <span class="inline-block h-3.5 w-3.5 border border-neutral-900 text-center leading-3 font-mono text-[10px]">
                                        {{ factura.condicion_venta === 'contado' ? 'X' : '' }}
                                    </span>
                                    <span>Contado</span>
                                </label>
                                <label class="flex items-center gap-1 font-bold">
                                    <span class="inline-block h-3.5 w-3.5 border border-neutral-900 text-center leading-3 font-mono text-[10px]">
                                        {{ factura.condicion_venta === 'credito' ? 'X' : '' }}
                                    </span>
                                    <span>Crédito</span>
                                </label>
                            </div>
                        </div>
                        <div class="flex">
                            <span class="font-bold uppercase text-[#757575]">Teléfono:</span>
                            <span class="ml-2">{{ factura.cliente?.telefono || '-' }}</span>
                        </div>
                    </div>
                </div>

                <!-- Tabla de Ítems / Discriminación de Ventas -->
                <div class="py-2">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="border-b-2 border-neutral-900 text-[10px] font-bold uppercase tracking-wider text-neutral-800">
                                <th class="w-12 py-2 text-center">Cant.</th>
                                <th class="py-2 text-left">Descripción de la Mercadería / Servicio</th>
                                <th class="w-24 py-2 text-right">Precio Unit.</th>
                                <th class="w-24 py-2 text-right">Exentas</th>
                                <th class="w-24 py-2 text-right">5%</th>
                                <th class="w-24 py-2 text-right">10%</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr v-for="it in factura.items" :key="it.id">
                                <td class="py-2 text-center font-bold">{{ it.cantidad }}</td>
                                <td class="py-2">
                                    <p class="font-medium text-[#1A1A1A]">{{ it.descripcion }}</p>
                                </td>
                                <td class="py-2 text-right font-mono">{{ formatGs(it.precio_unitario) }}</td>
                                <td class="py-2 text-right font-mono">{{ Number(it.monto_exento || 0) > 0 ? formatGs(it.monto_exento) : '-' }}</td>
                                <td class="py-2 text-right font-mono">{{ Number(it.monto_gravado_5 || 0) > 0 ? formatGs(it.monto_gravado_5) : '-' }}</td>
                                <td class="py-2 text-right font-mono font-bold">{{ Number(it.monto_gravado_10 || 0) > 0 ? formatGs(it.monto_gravado_10) : '-' }}</td>
                            </tr>
                            <!-- Relleno visual de renglones si son pocos ítems -->
                            <tr v-for="n in Math.max(0, 4 - (factura.items?.length || 0))" :key="`blank-${n}`">
                                <td class="py-2 text-center text-transparent">-</td>
                                <td class="py-2 text-transparent">-</td>
                                <td class="py-2 text-transparent">-</td>
                                <td class="py-2 text-transparent">-</td>
                                <td class="py-2 text-transparent">-</td>
                                <td class="py-2 text-transparent">-</td>
                            </tr>
                        </tbody>
                        <tfoot class="border-t-2 border-neutral-900 font-bold">
                            <tr>
                                <td colspan="3" class="py-2 text-right uppercase text-[11px]">Subtotales:</td>
                                <td class="py-2 text-right font-mono">{{ formatGs(factura.total_exento) }}</td>
                                <td class="py-2 text-right font-mono">{{ formatGs(factura.total_gravado_5) }}</td>
                                <td class="py-2 text-right font-mono">{{ formatGs(factura.total_gravado_10) }}</td>
                            </tr>
                            <tr class="border-t border-neutral-900 text-sm">
                                <td colspan="4" class="py-2 uppercase font-extrabold text-[#1A1A1A]">
                                    TOTAL A PAGAR:
                                </td>
                                <td colspan="2" class="py-2 text-right font-mono text-base font-black text-[#221BE7]">
                                    {{ formatGs(factura.total_factura) }}
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- Liquidación del IVA (Pie SET) -->
                <div class="mt-3 rounded-xl border border-neutral-900 p-3 bg-[#FAFAFA] text-xs">
                    <div class="grid grid-cols-12 gap-2 items-center">
                        <div class="col-span-3 font-bold uppercase text-[10px] text-neutral-700">
                            LIQUIDACIÓN DEL IVA:
                        </div>
                        <div class="col-span-3 font-mono">
                            <span class="text-[#757575] mr-1">(5%):</span>
                            <span class="font-bold">{{ formatGs(factura.total_iva_5) }}</span>
                        </div>
                        <div class="col-span-3 font-mono">
                            <span class="text-[#757575] mr-1">(10%):</span>
                            <span class="font-bold">{{ formatGs(factura.total_iva_10) }}</span>
                        </div>
                        <div class="col-span-3 text-right font-mono">
                            <span class="text-[#757575] mr-1">TOTAL IVA:</span>
                            <span class="font-extrabold text-[#221BE7]">{{ formatGs(factura.total_iva) }}</span>
                        </div>
                    </div>
                </div>

                <!-- Pie de firma -->
                <div class="mt-8 pt-4 flex justify-between items-end text-[11px] text-[#757575]">
                    <div>
                        <p>Emitido por: {{ factura.creator?.name || 'Sistema' }}</p>
                        <p class="text-[9px]">Original: Cliente · Duplicado: Archivo Tributario</p>
                    </div>
                    <div class="text-center w-48 border-t border-neutral-400 pt-1 text-[#1A1A1A] font-bold">
                        Firma y Sello Autorizado
                    </div>
                </div>
            </div>

            <!-- DETALLES DE AUDITORÍA Y ÓRDENES VINCULADAS (No impreso) -->
            <div class="no-print mx-auto max-w-4xl space-y-4">
                <!-- Órdenes Consolidadas -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-[#1A1A1A] mb-3">
                        Órdenes de Trabajo Relacionadas en esta Factura
                    </h3>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div
                            v-for="orden in factura.ordenes"
                            :key="orden.id"
                            class="flex items-center justify-between rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3"
                        >
                            <div>
                                <Link
                                    :href="`/taller/${orden.id}`"
                                    class="font-mono font-bold text-xs text-[#221BE7] hover:underline"
                                >
                                    #{{ orden.numero_orden }}
                                </Link>
                                <p class="text-[11px] text-[#757575] mt-0.5">
                                    {{ orden.vehiculo ? `🚗 ${orden.vehiculo.patente} (${orden.vehiculo.modelo})` : 'Mostrador' }}
                                </p>
                            </div>
                            <div class="text-right">
                                <span class="text-xs font-extrabold text-[#1A1A1A]">
                                    {{ formatGs(orden.total_general) }}
                                </span>
                                <div class="text-[10px] font-bold">
                                    <span :class="Number(orden.saldo_pendiente) <= 0 ? 'text-emerald-700' : 'text-amber-700'">
                                        {{ Number(orden.saldo_pendiente) <= 0 ? 'Saldado' : `Saldo: ${formatGs(orden.saldo_pendiente)}` }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL DE COBRO DE FACTURA EN CAJA -->
        <Modal :show="isPayModalOpen" max-width="md" @close="isPayModalOpen = false">
            <div class="p-6 space-y-4">
                <div class="border-b border-[#E5E5E5] pb-3">
                    <h2 class="text-base font-bold text-[#1A1A1A]">
                        Cobro de Factura en Caja Activa
                    </h2>
                    <p class="text-xs text-[#757575] mt-0.5">
                        Imputa el pago a las órdenes asociadas y asienta el ingreso en {{ sesionActiva?.caja?.nombre }}.
                    </p>
                </div>

                <form @submit.prevent="submitPayment" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Medio de Pago
                        </label>
                        <select
                            v-model="payForm.metodos_pago[0].metodo_pago"
                            class="mt-1 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs font-bold text-[#1A1A1A] focus:border-[#221BE7]"
                        >
                            <option value="efectivo">Efectivo</option>
                            <option value="transferencia">Transferencia Bancaria</option>
                            <option value="pos_debito">Tarjeta POS Débito</option>
                            <option value="pos_credito">Tarjeta POS Crédito</option>
                            <option value="qr">Pago QR</option>
                            <option value="cheque">Cheque</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Monto a Cobrar (Gs.)
                        </label>
                        <input
                            v-model.number="payForm.metodos_pago[0].monto"
                            type="number"
                            min="1"
                            step="any"
                            class="mt-1 w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-sm font-bold text-[#1A1A1A] focus:border-[#221BE7]"
                            required
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Referencia de Pago (Opcional)
                        </label>
                        <input
                            v-model="payForm.metodos_pago[0].referencia_comprobante"
                            type="text"
                            placeholder="N° de cupón POS, referencia de transferencia..."
                            class="mt-1 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7]"
                        />
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5]"
                            @click="isPayModalOpen = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="payForm.processing || totalAbonado <= 0"
                            class="rounded-xl bg-[#221BE7] px-5 py-2.5 text-xs font-bold text-white hover:bg-[#1b15be] disabled:opacity-50 transition"
                        >
                            {{ payForm.processing ? 'Registrando...' : `Confirmar Cobro (${formatGs(totalAbonado)})` }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>
    </AppLayout>
</template>

<style scoped>
@media print {
    .no-print {
        display: none !important;
    }
    aside, header, nav {
        display: none !important;
    }
    body {
        background-color: white !important;
    }
    .printable-invoice {
        border: 2px solid black !important;
        box-shadow: none !important;
        margin: 0 !important;
        max-width: 100% !important;
        padding: 1.5rem !important;
    }
}
</style>
