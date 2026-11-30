<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { Compra, PagoProveedor, Proveedor, SesionCaja } from '../../types';

interface CompraPendienteConSemaforo extends Compra {
    dias_diferencia: number;
    semaforo: 'al_dia' | 'por_vencer' | 'vencida';
    items_count?: number;
}

const props = defineProps<{
    proveedor: Proveedor;
    comprasPendientes: CompraPendienteConSemaforo[];
    pagos: PagoProveedor[];
    todasLasCompras: Compra[];
    sesionActiva: SesionCaja | null;
    metodosPago: Array<{ value: string; label: string }>;
    metrics: {
        saldo_pendiente: number;
        limite_credito: number;
        credito_disponible: number;
        porcentaje_uso: number;
        facturas_pendientes_count: number;
        facturas_vencidas_count: number;
        total_pagado_historico: number;
    };
}>();

const formatGs = (val: number | string | null | undefined): string => {
    return new Intl.NumberFormat('es-PY', {
        style: 'currency',
        currency: 'PYG',
        maximumFractionDigits: 0,
    }).format(Number(val || 0));
};

const formatDate = (isoStr: string | null | undefined): string => {
    if (!isoStr) return '-';
    return new Date(isoStr).toLocaleDateString('es-PY', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    });
};

const activeTab = ref<'pendientes' | 'pagos' | 'todas'>('pendientes');

// Modal State
const isPaymentModalOpen = ref(false);

const paymentForm = useForm({
    compra_id: null as number | null,
    monto: 0,
    fecha_pago: new Date().toISOString().substring(0, 10),
    metodo_pago: 'transferencia',
    referencia: '',
    banco_origen: '',
    cuenta_origen: '',
    numero_recibo: '',
    observaciones: '',
    pagar_con_caja: false,
    sesion_caja_id: props.sesionActiva?.id || null,
});

const openPaymentModal = (compra?: CompraPendienteConSemaforo) => {
    paymentForm.reset();
    paymentForm.clearErrors();
    paymentForm.fecha_pago = new Date().toISOString().substring(0, 10);
    paymentForm.metodo_pago = 'transferencia';
    paymentForm.sesion_caja_id = props.sesionActiva?.id || null;
    paymentForm.pagar_con_caja = false;

    if (compra) {
        paymentForm.compra_id = compra.id;
        paymentForm.monto = Number(compra.saldo_pendiente || 0);
    } else {
        paymentForm.compra_id = null;
        paymentForm.monto = Number(props.metrics.saldo_pendiente || 0);
    }

    // Auto-fill bank origin if available in provider banking data
    if (props.proveedor.datos_bancarios?.banco) {
        paymentForm.banco_origen = props.proveedor.datos_bancarios.banco;
    }

    isPaymentModalOpen.value = true;
};

const onPurchaseSelectionChange = () => {
    if (paymentForm.compra_id) {
        const selected = props.comprasPendientes.find(c => c.id === Number(paymentForm.compra_id));
        if (selected) {
            paymentForm.monto = Number(selected.saldo_pendiente || 0);
        }
    } else {
        paymentForm.monto = Number(props.metrics.saldo_pendiente || 0);
    }
};

const maxAllowedPayment = computed(() => {
    if (paymentForm.compra_id) {
        const selected = props.comprasPendientes.find(c => c.id === Number(paymentForm.compra_id));
        return selected ? Number(selected.saldo_pendiente || 0) : Number(props.metrics.saldo_pendiente || 0);
    }
    return Number(props.metrics.saldo_pendiente || 0);
});

const submitPayment = () => {
    if (paymentForm.monto <= 0) {
        alert('El monto del pago debe ser mayor a cero.');
        return;
    }

    paymentForm.post(`/cuentas-pagar/${props.proveedor.id}/pagos`, {
        preserveScroll: true,
        onSuccess: () => {
            isPaymentModalOpen.value = false;
        },
    });
};
</script>

<template>
    <AppLayout :title="`Estado de Cuenta - ${proveedor.razon_social}`">
        <Head :title="`Cuenta por Pagar - ${proveedor.razon_social}`" />

        <div class="space-y-6">
            <!-- Header Section -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <div class="flex items-center gap-2 mb-1">
                            <Link
                                href="/cuentas-pagar"
                                class="inline-flex items-center gap-1 text-xs font-semibold text-[#757575] hover:text-[#221BE7] transition"
                            >
                                <AppIcon name="arrow-left" class-name="h-3.5 w-3.5" />
                                <span>Volver a Cuentas por Pagar</span>
                            </Link>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <h1 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                                {{ proveedor.razon_social }}
                            </h1>
                            <span class="rounded bg-neutral-100 px-2.5 py-0.5 text-xs font-mono font-bold text-[#1A1A1A]">
                                RUC: {{ proveedor.ruc }}
                            </span>
                            <span
                                class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                :class="metrics.saldo_pendiente > 0 ? 'bg-red-50 text-red-700' : 'bg-emerald-50 text-emerald-700'"
                            >
                                {{ metrics.saldo_pendiente > 0 ? 'Con Saldo Deudor' : 'Al Día / Sin Deuda' }}
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-[#757575]">
                            {{ proveedor.direccion || 'Sin dirección registrada' }}
                            <span v-if="proveedor.telefono"> • Tel: {{ proveedor.telefono }}</span>
                            <span v-if="proveedor.email"> • Email: {{ proveedor.email }}</span>
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <Link
                            href="/compras/crear"
                            class="inline-flex items-center gap-2 rounded-xl border border-[#E5E5E5] px-4 py-2.5 text-xs font-bold text-[#1A1A1A] hover:bg-[#F5F5F5] transition"
                        >
                            <AppIcon name="shopping-cart" class-name="h-4 w-4 text-[#221BE7]" />
                            <span>Nueva Compra</span>
                        </Link>
                        <button
                            type="button"
                            :disabled="metrics.saldo_pendiente <= 0"
                            class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-bold text-white hover:bg-[#1b15be] transition disabled:opacity-50 disabled:cursor-not-allowed shadow-sm"
                            @click="openPaymentModal()"
                        >
                            <AppIcon name="dollar-sign" class-name="h-4 w-4" />
                            <span>Registrar Pago a Proveedor</span>
                        </button>
                    </div>
                </div>

                <!-- Banking details preview banner if available -->
                <div
                    v-if="proveedor.datos_bancarios?.banco || proveedor.datos_bancarios?.numero_cuenta"
                    class="mt-4 rounded-xl border border-blue-100 bg-blue-50/50 p-3 text-xs text-[#1A1A1A] flex flex-wrap items-center justify-between gap-3"
                >
                    <div class="flex items-center gap-2">
                        <AppIcon name="credit-card" class-name="h-4 w-4 text-[#221BE7]" />
                        <span class="font-bold text-[#221BE7]">Datos Bancarios para Transferencias:</span>
                        <span>{{ proveedor.datos_bancarios.banco }} ({{ proveedor.datos_bancarios.tipo_cuenta || 'Cta' }}: {{ proveedor.datos_bancarios.numero_cuenta }})</span>
                        <span v-if="proveedor.datos_bancarios.titular" class="text-[#757575]">• Titular: {{ proveedor.datos_bancarios.titular }}</span>
                    </div>
                    <div v-if="proveedor.datos_bancarios.alias_cbu" class="font-mono text-[11px] text-[#757575]">
                        Alias/CBU: {{ proveedor.datos_bancarios.alias_cbu }}
                    </div>
                </div>

                <!-- KPI Metric Cards -->
                <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <div class="flex items-center justify-between">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Saldo Pendiente</p>
                            <AppIcon name="wallet" class-name="h-4 w-4 text-red-600" />
                        </div>
                        <p class="mt-1 text-xl font-extrabold" :class="metrics.saldo_pendiente > 0 ? 'text-red-600' : 'text-emerald-600'">
                            {{ formatGs(metrics.saldo_pendiente) }}
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">Deuda exigible actual</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <div class="flex items-center justify-between">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Facturas Impagas</p>
                            <span
                                v-if="metrics.facturas_vencidas_count > 0"
                                class="rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-bold text-rose-700"
                            >
                                {{ metrics.facturas_vencidas_count }} vencidas
                            </span>
                        </div>
                        <p class="mt-1 text-xl font-extrabold text-[#1A1A1A]">
                            {{ metrics.facturas_pendientes_count }} facturas
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">Compras a crédito abiertas</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <div class="flex items-center justify-between">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Línea de Crédito</p>
                            <span v-if="metrics.limite_credito > 0" class="text-[10px] font-bold text-[#221BE7]">
                                {{ metrics.porcentaje_uso }}% uso
                            </span>
                        </div>
                        <p class="mt-1 text-xl font-extrabold text-[#1A1A1A]">
                            {{ metrics.limite_credito > 0 ? formatGs(metrics.limite_credito) : 'Sin límite' }}
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">
                            {{ metrics.limite_credito > 0 ? `Disponible: ${formatGs(metrics.credito_disponible)}` : 'Límite no restringido' }}
                        </p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <div class="flex items-center justify-between">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Total Pagado Histórico</p>
                            <AppIcon name="check" class-name="h-4 w-4 text-emerald-600" />
                        </div>
                        <p class="mt-1 text-xl font-extrabold text-emerald-600">
                            {{ formatGs(metrics.total_pagado_historico) }}
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">Pagos acumulados confirmados</p>
                    </div>
                </div>
            </div>

            <!-- Tab Navigation & Content -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white shadow-sm overflow-hidden">
                <div class="flex border-b border-[#E5E5E5] bg-[#F5F5F5]">
                    <button
                        type="button"
                        class="px-5 py-3 text-xs font-bold transition border-b-2"
                        :class="activeTab === 'pendientes' ? 'border-[#221BE7] text-[#221BE7] bg-white' : 'border-transparent text-[#757575] hover:text-[#1A1A1A]'"
                        @click="activeTab = 'pendientes'"
                    >
                        Facturas Pendientes ({{ comprasPendientes.length }})
                    </button>
                    <button
                        type="button"
                        class="px-5 py-3 text-xs font-bold transition border-b-2"
                        :class="activeTab === 'pagos' ? 'border-[#221BE7] text-[#221BE7] bg-white' : 'border-transparent text-[#757575] hover:text-[#1A1A1A]'"
                        @click="activeTab = 'pagos'"
                    >
                        Historial de Pagos Emitidos ({{ pagos.length }})
                    </button>
                    <button
                        type="button"
                        class="px-5 py-3 text-xs font-bold transition border-b-2"
                        :class="activeTab === 'todas' ? 'border-[#221BE7] text-[#221BE7] bg-white' : 'border-transparent text-[#757575] hover:text-[#1A1A1A]'"
                        @click="activeTab = 'todas'"
                    >
                        Todas las Compras ({{ todasLasCompras.length }})
                    </button>
                </div>

                <!-- Tab 1: Facturas Pendientes -->
                <div v-if="activeTab === 'pendientes'">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#F5F5F5] uppercase text-[#757575] font-semibold border-b border-[#E5E5E5]">
                            <tr>
                                <th class="px-4 py-3">Factura Legal</th>
                                <th class="px-4 py-3">Fecha Compra</th>
                                <th class="px-4 py-3">Vencimiento</th>
                                <th class="px-4 py-3 text-center">Estado Pago</th>
                                <th class="px-4 py-3 text-right">Total Factura</th>
                                <th class="px-4 py-3 text-right">Monto Pagado</th>
                                <th class="px-4 py-3 text-right">Saldo Pendiente</th>
                                <th class="px-4 py-3 text-center">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr v-for="c in comprasPendientes" :key="c.id" class="hover:bg-neutral-50 transition">
                                <td class="px-4 py-3">
                                    <Link
                                        :href="`/compras/${c.id}`"
                                        class="font-bold text-[#1A1A1A] hover:text-[#221BE7] hover:underline"
                                    >
                                        {{ c.nro_factura_compra }}
                                    </Link>
                                    <p class="text-[10px] text-[#757575]">{{ c.items_count || 0 }} productos ingresados</p>
                                </td>
                                <td class="px-4 py-3 text-[#1A1A1A]">
                                    {{ formatDate(c.fecha_compra) }}
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-medium text-[#1A1A1A]">{{ formatDate(c.fecha_vencimiento) }}</span>
                                        <span
                                            v-if="c.semaforo === 'vencida'"
                                            class="rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-bold text-rose-700"
                                            :title="`Venció hace ${Math.abs(c.dias_diferencia)} días`"
                                        >
                                            Vencida (-{{ Math.abs(c.dias_diferencia) }}d)
                                        </span>
                                        <span
                                            v-else-if="c.semaforo === 'por_vencer'"
                                            class="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-700"
                                            :title="`Vence en ${c.dias_diferencia} días`"
                                        >
                                            Por vencer ({{ c.dias_diferencia }}d)
                                        </span>
                                        <span
                                            v-else
                                            class="rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700"
                                        >
                                            Al día
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                                        :class="c.estado_pago === 'parcial' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800'"
                                    >
                                        {{ c.estado_pago }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-medium text-[#1A1A1A]">
                                    {{ formatGs(c.total) }}
                                </td>
                                <td class="px-4 py-3 text-right font-medium text-[#757575]">
                                    {{ formatGs(c.monto_pagado) }}
                                </td>
                                <td class="px-4 py-3 text-right font-extrabold text-red-600">
                                    {{ formatGs(c.saldo_pendiente) }}
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg bg-[#221BE7] px-2.5 py-1 text-[11px] font-bold text-white hover:bg-[#1b15be] transition shadow-sm"
                                        @click="openPaymentModal(c)"
                                    >
                                        <AppIcon name="dollar-sign" class-name="h-3 w-3" />
                                        <span>Pagar</span>
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="comprasPendientes.length === 0">
                                <td colspan="8" class="py-12 text-center text-[#757575]">
                                    <AppIcon name="check" class-name="mx-auto h-8 w-8 text-emerald-600 mb-2" />
                                    <p class="font-medium text-[#1A1A1A]">¡No hay facturas pendientes de pago!</p>
                                    <p class="text-[11px] mt-0.5">Todas las compras a crédito de este proveedor se encuentran completamente canceladas.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Tab 2: Historial de Pagos -->
                <div v-if="activeTab === 'pagos'">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#F5F5F5] uppercase text-[#757575] font-semibold border-b border-[#E5E5E5]">
                            <tr>
                                <th class="px-4 py-3">Comprobante / OP</th>
                                <th class="px-4 py-3">Fecha Pago</th>
                                <th class="px-4 py-3">Método</th>
                                <th class="px-4 py-3">Referencia / Banco</th>
                                <th class="px-4 py-3">Factura Aplicada</th>
                                <th class="px-4 py-3 text-right">Monto</th>
                                <th class="px-4 py-3">Registrado Por</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr v-for="p in pagos" :key="p.id" class="hover:bg-neutral-50 transition">
                                <td class="px-4 py-3 font-mono font-bold text-[#221BE7]">
                                    {{ p.numero_recibo }}
                                    <span v-if="p.sesion_caja_id" class="ml-1 rounded bg-blue-50 px-1.5 py-0.5 text-[9px] font-sans font-semibold text-blue-700">
                                        Caja Chica
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-[#1A1A1A]">
                                    {{ formatDate(p.fecha_pago) }}
                                </td>
                                <td class="px-4 py-3 capitalize font-medium text-[#1A1A1A]">
                                    {{ p.metodo_pago }}
                                </td>
                                <td class="px-4 py-3 text-[#757575]">
                                    <span v-if="p.referencia" class="font-medium text-[#1A1A1A]">Ref: {{ p.referencia }}</span>
                                    <span v-if="p.banco_origen" class="block text-[10px]">{{ p.banco_origen }}</span>
                                    <span v-if="!p.referencia && !p.banco_origen">-</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span v-if="p.compra" class="font-bold text-[#1A1A1A]">
                                        {{ p.compra.nro_factura_compra }}
                                    </span>
                                    <span v-else class="rounded bg-neutral-100 px-2 py-0.5 text-[10px] font-semibold text-[#757575]">
                                        Saldo General (FIFO)
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-extrabold text-emerald-600">
                                    {{ formatGs(p.monto) }}
                                </td>
                                <td class="px-4 py-3 text-[#757575]">
                                    {{ p.creator?.name || 'Sistema' }}
                                </td>
                            </tr>
                            <tr v-if="pagos.length === 0">
                                <td colspan="7" class="py-12 text-center text-[#757575]">
                                    No se han registrado pagos para este proveedor aún.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Tab 3: Todas las Compras -->
                <div v-if="activeTab === 'todas'">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#F5F5F5] uppercase text-[#757575] font-semibold border-b border-[#E5E5E5]">
                            <tr>
                                <th class="px-4 py-3">N° Factura</th>
                                <th class="px-4 py-3">Fecha Compra</th>
                                <th class="px-4 py-3">Condición</th>
                                <th class="px-4 py-3 text-center">Estado Factura</th>
                                <th class="px-4 py-3 text-center">Estado Pago</th>
                                <th class="px-4 py-3 text-right">Total Factura</th>
                                <th class="px-4 py-3 text-right">Saldo Pendiente</th>
                                <th class="px-4 py-3 text-center">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr v-for="tc in todasLasCompras" :key="tc.id" class="hover:bg-neutral-50 transition">
                                <td class="px-4 py-3 font-bold text-[#1A1A1A]">
                                    <Link :href="`/compras/${tc.id}`" class="hover:text-[#221BE7] hover:underline">
                                        {{ tc.nro_factura_compra }}
                                    </Link>
                                </td>
                                <td class="px-4 py-3 text-[#1A1A1A]">
                                    {{ formatDate(tc.fecha_compra) }}
                                </td>
                                <td class="px-4 py-3 capitalize font-medium text-[#1A1A1A]">
                                    {{ tc.condicion_compra }}
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                                        :class="tc.estado === 'anulada' ? 'bg-rose-700 text-white' : 'bg-emerald-50 text-emerald-700'"
                                    >
                                        {{ tc.estado }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                                        :class="(tc.estado_pago === 'pagada' || tc.estado_pago === 'pagado') ? 'bg-emerald-100 text-emerald-800' : (tc.estado_pago === 'parcial' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800')"
                                    >
                                        {{ tc.estado_pago }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-medium text-[#1A1A1A]">
                                    {{ formatGs(tc.total) }}
                                </td>
                                <td class="px-4 py-3 text-right font-extrabold" :class="Number(tc.saldo_pendiente || 0) > 0 ? 'text-red-600' : 'text-[#757575]'">
                                    {{ formatGs(tc.saldo_pendiente) }}
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <Link
                                        :href="`/compras/${tc.id}`"
                                        class="rounded-lg border border-[#E5E5E5] px-2.5 py-1 text-[11px] font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition"
                                    >
                                        Ver
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="todasLasCompras.length === 0">
                                <td colspan="8" class="py-12 text-center text-[#757575]">
                                    No hay registros de compras para este proveedor.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Modal: Registrar Pago a Proveedor -->
            <Modal
                :show="isPaymentModalOpen"
                :title="`Registrar Pago - ${proveedor.razon_social}`"
                max-width="2xl"
                @close="isPaymentModalOpen = false"
            >
                <form @submit.prevent="submitPayment" class="space-y-4">
                    <div class="rounded-xl border border-blue-100 bg-blue-50/60 p-3 text-xs text-[#1A1A1A]">
                        <p class="font-bold text-[#221BE7]">Deuda Total Acumulada: {{ formatGs(metrics.saldo_pendiente) }}</p>
                        <p class="text-[11px] text-[#757575] mt-0.5">
                            Puede asignar el pago directamente a una factura específica o aplicar como pago a cuenta general (distribución FIFO automática).
                        </p>
                    </div>

                    <!-- Factura Imputada -->
                    <div>
                        <label for="pago-compra" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                            Factura a Imputar
                        </label>
                        <select
                            id="pago-compra"
                            v-model="paymentForm.compra_id"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            @change="onPurchaseSelectionChange"
                        >
                            <option :value="null">Distribución FIFO Automática (A las más antiguas primero)</option>
                            <option v-for="c in comprasPendientes" :key="c.id" :value="c.id">
                                Factura {{ c.nro_factura_compra }} (Saldo Pendiente: {{ formatGs(c.saldo_pendiente) }})
                            </option>
                        </select>
                        <p v-if="paymentForm.errors.compra_id" class="mt-1 text-xs text-red-600 font-medium">
                            {{ paymentForm.errors.compra_id }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Monto -->
                        <div>
                            <label for="pago-monto" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Monto a Pagar (Gs.) *
                            </label>
                            <input
                                id="pago-monto"
                                v-model.number="paymentForm.monto"
                                type="number"
                                min="1"
                                :max="maxAllowedPayment"
                                required
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs font-bold text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            />
                            <p class="mt-0.5 text-[10px] text-[#757575]">Máximo permitido: {{ formatGs(maxAllowedPayment) }}</p>
                            <p v-if="paymentForm.errors.monto" class="mt-1 text-xs text-red-600 font-medium">
                                {{ paymentForm.errors.monto }}
                            </p>
                        </div>

                        <!-- Fecha Pago -->
                        <div>
                            <label for="pago-fecha" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Fecha de Pago *
                            </label>
                            <input
                                id="pago-fecha"
                                v-model="paymentForm.fecha_pago"
                                type="date"
                                required
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            />
                            <p v-if="paymentForm.errors.fecha_pago" class="mt-1 text-xs text-red-600 font-medium">
                                {{ paymentForm.errors.fecha_pago }}
                            </p>
                        </div>

                        <!-- Método de Pago -->
                        <div>
                            <label for="pago-metodo" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Método de Pago *
                            </label>
                            <select
                                id="pago-metodo"
                                v-model="paymentForm.metodo_pago"
                                required
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            >
                                <option v-for="m in metodosPago" :key="m.value" :value="m.value">
                                    {{ m.label }}
                                </option>
                            </select>
                            <p v-if="paymentForm.errors.metodo_pago" class="mt-1 text-xs text-red-600 font-medium">
                                {{ paymentForm.errors.metodo_pago }}
                            </p>
                        </div>

                        <!-- N° Comprobante / Recibo de Pago -->
                        <div>
                            <label for="pago-recibo" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                N° Comprobante / Recibo Proveedor
                            </label>
                            <input
                                id="pago-recibo"
                                v-model="paymentForm.numero_recibo"
                                type="text"
                                placeholder="OP-2026-0001 o Recibo N°"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            />
                            <p v-if="paymentForm.errors.numero_recibo" class="mt-1 text-xs text-red-600 font-medium">
                                {{ paymentForm.errors.numero_recibo }}
                            </p>
                        </div>
                    </div>

                    <!-- Datos bancarios / cheque si no es efectivo -->
                    <div v-if="paymentForm.metodo_pago !== 'efectivo'" class="grid grid-cols-1 md:grid-cols-2 gap-4 rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3">
                        <div>
                            <label for="pago-banco" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Banco Origen / Cheque
                            </label>
                            <input
                                id="pago-banco"
                                v-model="paymentForm.banco_origen"
                                type="text"
                                placeholder="Ej: Banco Itaú, Banco Continental"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            />
                        </div>
                        <div>
                            <label for="pago-ref" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                N° Transferencia / Cheque
                            </label>
                            <input
                                id="pago-ref"
                                v-model="paymentForm.referencia"
                                type="text"
                                placeholder="Ej: TR-894726 / CHQ-10492"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            />
                        </div>
                    </div>

                    <!-- Pagar con Caja Chica Activa si es efectivo -->
                    <div
                        v-if="paymentForm.metodo_pago === 'efectivo' && sesionActiva"
                        class="rounded-xl border border-emerald-200 bg-emerald-50 p-3"
                    >
                        <label class="flex items-start gap-2.5 cursor-pointer">
                            <input
                                v-model="paymentForm.pagar_con_caja"
                                type="checkbox"
                                class="mt-0.5 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                            />
                            <div>
                                <span class="text-xs font-bold text-emerald-900 block">
                                    Debitar automáticamente de Caja Chica Activa
                                </span>
                                <span class="text-[11px] text-emerald-700 block">
                                    Se registrará un egreso en la sesión abierta de "{{ sesionActiva.caja?.nombre }}" a cargo de {{ sesionActiva.cajero?.name }}.
                                </span>
                            </div>
                        </label>
                    </div>

                    <!-- Observaciones -->
                    <div>
                        <label for="pago-obs" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                            Observaciones (Opcional)
                        </label>
                        <textarea
                            id="pago-obs"
                            v-model="paymentForm.observaciones"
                            rows="2"
                            placeholder="Detalles adicionales del pago, acuerdo comercial, etc."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                        ></textarea>
                    </div>

                    <!-- Actions -->
                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition"
                            @click="isPaymentModalOpen = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="paymentForm.processing"
                            class="rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-bold text-white hover:bg-[#1b15be] transition disabled:opacity-50"
                        >
                            {{ paymentForm.processing ? 'Registrando...' : 'Confirmar Pago' }}
                        </button>
                    </div>
                </form>
            </Modal>
        </div>
    </AppLayout>
</template>
