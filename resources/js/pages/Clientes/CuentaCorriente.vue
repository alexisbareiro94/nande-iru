<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { Cliente, Cobro, Factura, Orden, SesionCaja } from '../../types';

const props = defineProps<{
    cliente: Cliente;
    ordenesPendientes: Orden[];
    facturas: Factura[];
    cobros: Cobro[];
    sesionActiva: SesionCaja | null;
    metrics: {
        saldo_pendiente: number;
        limite_credito: number;
        credito_disponible: number;
        porcentaje_uso: number;
        ordenes_pendientes_count: number;
        facturas_count: number;
        cobros_count: number;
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

const activeTab = ref<'ordenes' | 'facturas' | 'cobros'>('ordenes');

// Selección múltiple de órdenes
const selectedOrderIds = ref<number[]>([]);

const allSelected = computed(() => {
    return props.ordenesPendientes.length > 0 && selectedOrderIds.value.length === props.ordenesPendientes.length;
});

const toggleSelectAll = () => {
    if (allSelected.value) {
        selectedOrderIds.value = [];
    } else {
        selectedOrderIds.value = props.ordenesPendientes.map(o => o.id);
    }
};

const toggleOrder = (id: number) => {
    const idx = selectedOrderIds.value.indexOf(id);
    if (idx >= 0) {
        selectedOrderIds.value.splice(idx, 1);
    } else {
        selectedOrderIds.value.push(id);
    }
};

const totalSelectedOrders = computed(() => {
    return props.ordenesPendientes
        .filter(o => selectedOrderIds.value.includes(o.id))
        .reduce((acc, o) => acc + Number(o.saldo_pendiente || o.total_general), 0);
});

// ==========================================
// 1. MODAL: CONSOLIDAR EN 1 FACTURA
// ==========================================
const isConsolidateModalOpen = ref(false);
const consolidateForm = useForm({
    cliente_id: props.cliente.id,
    timbrado: '12548900',
    establecimiento: '001',
    punto_expedicion: '001',
    numero_factura: '',
    fecha_emision: new Date().toISOString().slice(0, 10),
    condicion_venta: 'credito' as 'contado' | 'credito',
    razon_social_impresa: props.cliente.nombre_razon_social,
    ruc_ci_impreso: props.cliente.ruc_ci || '44444401-7',
    orden_ids: [] as number[],
});

const calculatedInvoiceTotals = computed(() => {
    const selectedOrders = props.ordenesPendientes.filter(o => consolidateForm.orden_ids.includes(o.id));
    let gravado10 = 0;
    let gravado5 = 0;
    let exento = 0;

    for (const ord of selectedOrders) {
        for (const it of ord.items || []) {
            const subtotal = Number(it.precio_final_unitario || 0) * Number(it.cantidad || 1);
            const tasa = Number(it.tasa_iva || 10);
            if (tasa === 10) gravado10 += subtotal;
            else if (tasa === 5) gravado5 += subtotal;
            else exento += subtotal;
        }
    }

    const iva10 = Math.round(gravado10 / 11);
    const iva5 = Math.round(gravado5 / 21);
    const totalIva = iva10 + iva5;
    const totalFactura = gravado10 + gravado5 + exento;

    return { gravado10, iva10, gravado5, iva5, exento, totalIva, totalFactura };
});

const openConsolidateModal = () => {
    if (selectedOrderIds.value.length === 0) {
        alert('Debe seleccionar al menos una orden de la lista.');
        return;
    }
    consolidateForm.orden_ids = [...selectedOrderIds.value];
    consolidateForm.numero_factura = '';
    consolidateForm.condicion_venta = 'credito';
    isConsolidateModalOpen.value = true;
};

const submitConsolidate = () => {
    if (!consolidateForm.numero_factura.trim()) {
        alert('Debe ingresar el número de factura preimpresa.');
        return;
    }
    consolidateForm.post('/facturas/consolidar', {
        onSuccess: () => {
            isConsolidateModalOpen.value = false;
            selectedOrderIds.value = [];
        },
    });
};

// ==========================================
// 2. MODAL: COBRO DE ÓRDENES EN CAJA ACTIVA
// ==========================================
const isPayModalOpen = ref(false);
const payForm = useForm({
    sesion_caja_id: props.sesionActiva?.id || 0,
    cliente_id: props.cliente.id,
    orden_ids: [] as number[],
    metodos_pago: [
        {
            metodo_pago: 'efectivo',
            monto: 0,
            referencia_comprobante: '',
        },
    ],
    observaciones: '',
});

const openPayModal = () => {
    if (!props.sesionActiva) {
        alert('Debe tener una sesión de caja abierta para registrar el cobro.');
        return;
    }
    if (selectedOrderIds.value.length === 0) {
        alert('Debe seleccionar al menos una orden para cobrar.');
        return;
    }
    payForm.sesion_caja_id = props.sesionActiva.id;
    payForm.cliente_id = props.cliente.id;
    payForm.orden_ids = [...selectedOrderIds.value];
    payForm.metodos_pago = [
        {
            metodo_pago: 'efectivo',
            monto: totalSelectedOrders.value,
            referencia_comprobante: '',
        },
    ];
    payForm.observaciones = `Cobro de ${selectedOrderIds.value.length} órdenes acumuladas de ${props.cliente.nombre_razon_social}`;
    isPayModalOpen.value = true;
};

const submitPayment = () => {
    payForm.post('/caja/cobros', {
        onSuccess: () => {
            isPayModalOpen.value = false;
            selectedOrderIds.value = [];
        },
    });
};

const totalAbonado = computed(() => {
    return payForm.metodos_pago.reduce((acc, m) => acc + Number(m.monto || 0), 0);
});
</script>

<template>
    <AppLayout :title="`Cuenta Corriente: ${cliente.nombre_razon_social}`">
        <Head :title="`Estado de Cuenta - ${cliente.nombre_razon_social}`" />

        <div class="space-y-6">
            <!-- Client Header & Credit Metrics Card -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm">
                <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div class="flex items-center gap-3">
                        <Link
                            href="/cuentas-corrientes"
                            class="rounded-lg border border-[#E5E5E5] p-2 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#1A1A1A] transition"
                        >
                            <AppIcon name="arrow-left" class-name="h-4 w-4" />
                        </Link>
                        <div>
                            <div class="flex items-center gap-2">
                                <h1 class="text-xl font-bold tracking-tight text-[#1A1A1A]">
                                    {{ cliente.nombre_razon_social }}
                                </h1>
                                <span class="rounded-full bg-neutral-100 px-2.5 py-0.5 text-xs font-bold text-[#757575]">
                                    {{ cliente.tipo_cliente }}
                                </span>
                                <span
                                    v-if="cliente.permite_cuenta_corriente"
                                    class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-800"
                                >
                                    Crédito Habilitado
                                </span>
                            </div>
                            <p class="mt-0.5 text-xs text-[#757575]">
                                RUC/CI: {{ cliente.ruc_ci || 'S/N' }} · Tel: {{ cliente.telefono || '-' }} · {{ cliente.direccion || 'Sin dirección registrada' }}
                            </p>
                        </div>
                    </div>

                    <!-- Botones de Acción Rápida -->
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            :disabled="selectedOrderIds.length === 0"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-[#1b15be] disabled:opacity-50 transition"
                            @click="openConsolidateModal"
                        >
                            <AppIcon name="clipboard-list" class-name="h-4 w-4" />
                            <span>Consolidar en 1 Factura ({{ selectedOrderIds.length }})</span>
                        </button>
                        <button
                            v-if="sesionActiva"
                            type="button"
                            :disabled="selectedOrderIds.length === 0"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-emerald-700 disabled:opacity-50 transition"
                            @click="openPayModal"
                        >
                            <AppIcon name="credit-card" class-name="h-4 w-4" />
                            <span>Cobrar en Caja ({{ selectedOrderIds.length }})</span>
                        </button>
                    </div>
                </div>

                <!-- Financial Metrics Breakdown -->
                <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-xl border border-red-200 bg-red-50/50 p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-red-700">Deuda Total Pendiente</p>
                        <p class="mt-1 text-xl font-black text-red-600">
                            {{ formatGs(metrics.saldo_pendiente) }}
                        </p>
                        <p class="mt-1 text-[10px] text-red-700">Consumos acumulados sin cancelar</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Línea de Crédito</p>
                        <p class="mt-1 text-xl font-black text-[#1A1A1A]">
                            {{ metrics.limite_credito > 0 ? formatGs(metrics.limite_credito) : 'Ilimitado' }}
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">Límite máximo permitido</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Crédito Disponible</p>
                        <p class="mt-1 text-xl font-black text-[#221BE7]">
                            {{ metrics.limite_credito > 0 ? formatGs(metrics.credito_disponible) : '-' }}
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">Margen para nuevos servicios</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <div class="flex items-center justify-between">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Uso de Línea</p>
                            <span class="text-xs font-bold text-[#1A1A1A]">{{ metrics.porcentaje_uso }}%</span>
                        </div>
                        <div class="mt-2.5 h-2 w-full overflow-hidden rounded-full bg-neutral-200">
                            <div
                                class="h-full rounded-full transition-all"
                                :class="metrics.porcentaje_uso > 85 ? 'bg-red-500' : 'bg-[#221BE7]'"
                                :style="{ width: `${metrics.porcentaje_uso}%` }"
                            ></div>
                        </div>
                        <p class="mt-2 text-[10px] text-[#757575]">{{ ordenesPendientes.length }} órdenes sin cancelar</p>
                    </div>
                </div>
            </div>

            <!-- Tabs Navigation -->
            <div class="flex items-center gap-2 border-b border-[#E5E5E5] pb-2">
                <button
                    type="button"
                    class="rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === 'ordenes' ? 'bg-[#221BE7] text-white shadow-sm' : 'bg-white border border-[#E5E5E5] text-[#757575] hover:text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                    @click="activeTab = 'ordenes'"
                >
                    Órdenes Pendientes / Acumuladas ({{ ordenesPendientes.length }})
                </button>
                <button
                    type="button"
                    class="rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === 'facturas' ? 'bg-[#221BE7] text-white shadow-sm' : 'bg-white border border-[#E5E5E5] text-[#757575] hover:text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                    @click="activeTab = 'facturas'"
                >
                    Historial de Facturas ({{ facturas.length }})
                </button>
                <button
                    type="button"
                    class="rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === 'cobros' ? 'bg-[#221BE7] text-white shadow-sm' : 'bg-white border border-[#E5E5E5] text-[#757575] hover:text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                    @click="activeTab = 'cobros'"
                >
                    Historial de Cobros y Recibos ({{ cobros.length }})
                </button>
            </div>

            <!-- ======================================================== -->
            <!-- TAB 1: ÓRDENES PENDIENTES CON ACCIONES POR LOTES        -->
            <!-- ======================================================== -->
            <div v-if="activeTab === 'ordenes'" class="space-y-4">
                <div class="flex items-center justify-between rounded-xl border border-[#E5E5E5] bg-white p-4">
                    <div class="flex items-center gap-3">
                        <label class="flex items-center gap-2 cursor-pointer text-xs font-bold text-[#1A1A1A]">
                            <input
                                type="checkbox"
                                :checked="allSelected"
                                class="rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                @change="toggleSelectAll"
                            />
                            <span>Seleccionar todas ({{ ordenesPendientes.length }})</span>
                        </label>
                        <span v-if="selectedOrderIds.length > 0" class="text-xs font-bold text-[#221BE7]">
                            · {{ selectedOrderIds.length }} seleccionadas ({{ formatGs(totalSelectedOrders) }})
                        </span>
                    </div>
                </div>

                <div class="overflow-hidden rounded-xl border border-[#E5E5E5] bg-white shadow-sm">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#F5F5F5] uppercase text-[#757575] font-semibold">
                            <tr>
                                <th class="w-10 px-4 py-3 text-center">Sel.</th>
                                <th class="px-4 py-3">N° Orden</th>
                                <th class="px-4 py-3">Vehículo</th>
                                <th class="px-4 py-3">Ítems / Servicios</th>
                                <th class="px-4 py-3 text-center">Facturación</th>
                                <th class="px-4 py-3 text-right">Monto Total</th>
                                <th class="px-4 py-3 text-right">Saldo Pendiente</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr
                                v-for="ord in ordenesPendientes"
                                :key="ord.id"
                                class="hover:bg-neutral-50 transition cursor-pointer"
                                :class="selectedOrderIds.includes(ord.id) ? 'bg-[#221BE7]/5' : ''"
                                @click="toggleOrder(ord.id)"
                            >
                                <td class="px-4 py-3 text-center" @click.stop>
                                    <input
                                        type="checkbox"
                                        :checked="selectedOrderIds.includes(ord.id)"
                                        class="rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                        @change="toggleOrder(ord.id)"
                                    />
                                </td>
                                <td class="px-4 py-3 font-mono font-bold text-[#221BE7]">
                                    <Link :href="`/taller/${ord.id}`" class="hover:underline" @click.stop>
                                        #{{ ord.numero_orden }}
                                    </Link>
                                </td>
                                <td class="px-4 py-3 font-medium text-[#1A1A1A]">
                                    {{ ord.vehiculo ? `🚗 ${ord.vehiculo.patente} (${ord.vehiculo.modelo})` : 'Mostrador' }}
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-1">
                                        <span
                                            v-for="it in ord.items"
                                            :key="it.id"
                                            class="rounded bg-neutral-100 px-1.5 py-0.5 text-[10px] text-[#757575]"
                                        >
                                            {{ it.descripcion_historica }} ({{ it.cantidad }}x)
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                                        :class="ord.estado_facturacion === 'facturado_total' ? 'bg-emerald-100 text-emerald-800' : 'bg-neutral-100 text-[#757575]'"
                                    >
                                        {{ ord.estado_facturacion }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-medium text-[#757575]">
                                    {{ formatGs(ord.total_general) }}
                                </td>
                                <td class="px-4 py-3 text-right font-extrabold text-red-600">
                                    {{ formatGs(ord.saldo_pendiente) }}
                                </td>
                            </tr>
                            <tr v-if="ordenesPendientes.length === 0">
                                <td colspan="7" class="py-12 text-center text-[#757575]">
                                    El cliente no tiene órdenes pendientes de pago en este momento. Cuenta al día.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ======================================================== -->
            <!-- TAB 2: HISTORIAL DE FACTURAS EMITIDAS                    -->
            <!-- ======================================================== -->
            <div v-else-if="activeTab === 'facturas'" class="space-y-4">
                <div class="overflow-hidden rounded-xl border border-[#E5E5E5] bg-white shadow-sm">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#F5F5F5] uppercase text-[#757575] font-semibold">
                            <tr>
                                <th class="px-4 py-3">Fecha</th>
                                <th class="px-4 py-3">N° Factura</th>
                                <th class="px-4 py-3">Timbrado</th>
                                <th class="px-4 py-3">Condición</th>
                                <th class="px-4 py-3 text-center">Órdenes</th>
                                <th class="px-4 py-3 text-right">IVA Total</th>
                                <th class="px-4 py-3 text-right">Total Factura</th>
                                <th class="px-4 py-3 text-center">Estado</th>
                                <th class="px-4 py-3 text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr v-for="fac in facturas" :key="fac.id" class="hover:bg-neutral-50 transition">
                                <td class="px-4 py-3 font-medium">{{ formatDate(fac.fecha_emision) }}</td>
                                <td class="px-4 py-3 font-mono font-bold text-[#221BE7]">
                                    {{ fac.nro_completo || fac.numero_factura }}
                                </td>
                                <td class="px-4 py-3 font-mono text-[#757575]">{{ fac.timbrado }}</td>
                                <td class="px-4 py-3 font-bold uppercase text-[10px]">{{ fac.condicion_venta }}</td>
                                <td class="px-4 py-3 text-center font-bold">{{ fac.ordenes_count || 1 }} ord.</td>
                                <td class="px-4 py-3 text-right text-[#757575]">{{ formatGs(fac.total_iva) }}</td>
                                <td class="px-4 py-3 text-right font-extrabold text-[#1A1A1A]">{{ formatGs(fac.total_factura) }}</td>
                                <td class="px-4 py-3 text-center">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                                        :class="fac.estado === 'emitida' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'"
                                    >
                                        {{ fac.estado }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <Link
                                        :href="`/facturas/${fac.id}`"
                                        class="rounded-lg border border-[#E5E5E5] px-2.5 py-1 text-[11px] font-bold text-[#221BE7] hover:bg-[#221BE7]/5 transition"
                                    >
                                        Ver / Imprimir
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="facturas.length === 0">
                                <td colspan="9" class="py-12 text-center text-[#757575]">
                                    No se han emitido facturas para este cliente aún.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ======================================================== -->
            <!-- TAB 3: HISTORIAL DE COBROS Y RECIBOS                     -->
            <!-- ======================================================== -->
            <div v-else class="space-y-4">
                <div class="overflow-hidden rounded-xl border border-[#E5E5E5] bg-white shadow-sm">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#F5F5F5] uppercase text-[#757575] font-semibold">
                            <tr>
                                <th class="px-4 py-3">Fecha</th>
                                <th class="px-4 py-3">N° Recibo</th>
                                <th class="px-4 py-3">Cajero / Operador</th>
                                <th class="px-4 py-3">Formas de Pago</th>
                                <th class="px-4 py-3 text-center">Estado</th>
                                <th class="px-4 py-3 text-right">Monto Total</th>
                                <th class="px-4 py-3 text-center">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr v-for="cob in cobros" :key="cob.id" class="hover:bg-neutral-50 transition">
                                <td class="px-4 py-3 font-medium">{{ formatDate(cob.fecha_cobro) }}</td>
                                <td class="px-4 py-3 font-mono font-bold text-[#221BE7]">{{ cob.numero_recibo }}</td>
                                <td class="px-4 py-3">{{ cob.creator?.name || 'Caja' }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-1">
                                        <span
                                            v-for="m in cob.metodos"
                                            :key="m.id"
                                            class="rounded bg-neutral-100 px-1.5 py-0.5 text-[10px] font-bold uppercase text-[#757575]"
                                        >
                                            {{ m.metodo_pago }} ({{ formatGs(m.monto) }})
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                                        :class="cob.estado === 'anulado' ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700'"
                                    >
                                        {{ cob.estado === 'anulado' ? 'Anulado' : 'Confirmado' }}
                                    </span>
                                </td>
                                <td
                                    class="px-4 py-3 text-right font-extrabold"
                                    :class="cob.estado === 'anulado' ? 'text-red-500 line-through' : 'text-emerald-700'"
                                >
                                    {{ formatGs(cob.monto_total_cobrado) }}
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <Link
                                        :href="`/caja/cobros/${cob.id}/recibo`"
                                        class="rounded-lg border border-[#E5E5E5] px-2.5 py-1 text-[11px] font-bold text-[#221BE7] hover:bg-[#221BE7]/5 transition"
                                    >
                                        Ver Recibo
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="cobros.length === 0">
                                <td colspan="7" class="py-12 text-center text-[#757575]">
                                    No se registran cobros previos en el historial de este cliente.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- MODAL: CONSOLIDAR FACTURA PREIMPRESA                     -->
        <!-- ======================================================== -->
        <Modal :show="isConsolidateModalOpen" max-width="lg" @close="isConsolidateModalOpen = false">
            <div class="p-6 space-y-4">
                <div class="border-b border-[#E5E5E5] pb-3">
                    <h2 class="text-base font-bold text-[#1A1A1A]">
                        Consolidar en Factura Preimpresa
                    </h2>
                    <p class="text-xs text-[#757575] mt-0.5">
                        Generando comprobante oficial para {{ cliente.nombre_razon_social }} con {{ consolidateForm.orden_ids.length }} órdenes seleccionadas.
                    </p>
                </div>

                <form @submit.prevent="submitConsolidate" class="space-y-3.5">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-[#757575]">Timbrado</label>
                            <input
                                v-model="consolidateForm.timbrado"
                                type="text"
                                class="mt-1 w-full rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1.5 text-xs font-mono font-bold text-[#1A1A1A]"
                                required
                            />
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-[#757575]">Fecha Emisión</label>
                            <input
                                v-model="consolidateForm.fecha_emision"
                                type="date"
                                class="mt-1 w-full rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1.5 text-xs font-bold text-[#1A1A1A]"
                                required
                            />
                        </div>
                    </div>

                    <!-- Número de factura: 001 - 001 - 0000001 -->
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-[#757575] mb-1">
                            Número de Factura Preimpresa
                        </label>
                        <div class="grid grid-cols-12 gap-1.5 items-center">
                            <input
                                v-model="consolidateForm.establecimiento"
                                type="text"
                                maxlength="3"
                                placeholder="001"
                                class="col-span-3 rounded-lg border border-[#E5E5E5] bg-white px-2 py-1.5 text-xs text-center font-mono font-bold text-[#1A1A1A]"
                                required
                            />
                            <span class="col-span-1 text-center font-bold text-[#757575]">-</span>
                            <input
                                v-model="consolidateForm.punto_expedicion"
                                type="text"
                                maxlength="3"
                                placeholder="001"
                                class="col-span-3 rounded-lg border border-[#E5E5E5] bg-white px-2 py-1.5 text-xs text-center font-mono font-bold text-[#1A1A1A]"
                                required
                            />
                            <span class="col-span-1 text-center font-bold text-[#757575]">-</span>
                            <input
                                v-model="consolidateForm.numero_factura"
                                type="text"
                                maxlength="7"
                                placeholder="0004501"
                                class="col-span-4 rounded-lg border border-[#E5E5E5] bg-white px-2 py-1.5 text-xs text-center font-mono font-extrabold text-[#221BE7]"
                                required
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-[#757575]">Condición de Venta</label>
                            <select
                                v-model="consolidateForm.condicion_venta"
                                class="mt-1 w-full rounded-lg border border-[#E5E5E5] bg-white px-2 py-1.5 text-xs font-bold text-[#1A1A1A]"
                            >
                                <option value="credito">Crédito (A liquidar)</option>
                                <option value="contado">Contado</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-[#757575]">RUC / Cédula</label>
                            <input
                                v-model="consolidateForm.ruc_ci_impreso"
                                type="text"
                                class="mt-1 w-full rounded-lg border border-[#E5E5E5] bg-white px-2 py-1.5 text-xs font-mono text-[#1A1A1A]"
                            />
                        </div>
                    </div>

                    <!-- Resumen del Comprobante -->
                    <div class="rounded-xl border border-[#221BE7]/20 bg-[#221BE7]/5 p-3 space-y-1 text-xs">
                        <div class="flex justify-between text-[#757575]">
                            <span>Liquidación IVA 10%:</span>
                            <span class="font-bold text-[#1A1A1A]">{{ formatGs(calculatedInvoiceTotals.iva10) }}</span>
                        </div>
                        <div class="flex justify-between border-t border-[#E5E5E5] pt-1 text-sm font-extrabold text-[#1A1A1A]">
                            <span>TOTAL A FACTURAR:</span>
                            <span class="text-[#221BE7]">{{ formatGs(calculatedInvoiceTotals.totalFactura) }}</span>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-2 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5]"
                            @click="isConsolidateModalOpen = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="consolidateForm.processing"
                            class="rounded-xl bg-[#221BE7] px-5 py-2 text-xs font-bold text-white hover:bg-[#1b15be] disabled:opacity-50 transition"
                        >
                            {{ consolidateForm.processing ? 'Emitiendo...' : 'Generar Factura' }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- ======================================================== -->
        <!-- MODAL: COBRAR ÓRDENES EN CAJA ACTIVA                     -->
        <!-- ======================================================== -->
        <Modal :show="isPayModalOpen" max-width="md" @close="isPayModalOpen = false">
            <div class="p-6 space-y-4">
                <div class="border-b border-[#E5E5E5] pb-3">
                    <h2 class="text-base font-bold text-[#1A1A1A]">
                        Cobro en Caja de Órdenes Acumuladas
                    </h2>
                    <p class="text-xs text-[#757575] mt-0.5">
                        Cancelando {{ payForm.orden_ids.length }} órdenes seleccionadas en la sesión activa ({{ sesionActiva?.caja?.nombre }}).
                    </p>
                </div>

                <form @submit.prevent="submitPayment" class="space-y-3.5">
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
                            Referencia de Comprobante
                        </label>
                        <input
                            v-model="payForm.metodos_pago[0].referencia_comprobante"
                            type="text"
                            placeholder="N° de cheque, transferencia o cupón..."
                            class="mt-1 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7]"
                        />
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-2 border-t border-[#E5E5E5]">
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
                            class="rounded-xl bg-[#221BE7] px-5 py-2 text-xs font-bold text-white hover:bg-[#1b15be] disabled:opacity-50 transition"
                        >
                            {{ payForm.processing ? 'Registrando...' : `Confirmar Cobro (${formatGs(totalAbonado)})` }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>
    </AppLayout>
</template>
