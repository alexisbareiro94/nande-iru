<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import {
    accumulateToClient,
    consolidate as consolidateInvoiceRoute,
    removeAccumulation,
} from '@/actions/App/Http/Controllers/FacturacionController';
import ClientBillingSelector, { type BillingClientOption } from '../../components/Facturacion/ClientBillingSelector.vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import Pagination from '../../components/ui/Pagination.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type {
    Cliente,
    Factura,
    GrupoAcumuladoFacturacion,
    Orden,
    PaginatedData,
    ProximaFactura,
    SesionCaja,
} from '../../types';

const page = usePage();
const alertaFinDeMes = computed(() => page.props.alertaFinDeMes as any);

const sendingTestEmail = ref(false);
const sendTestAlertEmail = () => {
    if (sendingTestEmail.value) return;
    sendingTestEmail.value = true;
    router.post('/facturas/alerta-fin-mes/test-email', {}, {
        preserveScroll: true,
        onFinish: () => {
            sendingTestEmail.value = false;
        },
    });
};


const props = defineProps<{
    facturas: PaginatedData<Factura>;
    ordenesPendientes: Orden[];
    gruposAcumulados: GrupoAcumuladoFacturacion[];
    ordenesSinAcumular: Orden[];
    clientes: Cliente[];
    clientesTodos: BillingClientOption[];
    sesionActiva: SesionCaja | null;
    proximaFactura?: ProximaFactura;
    filters: {
        search?: string;
        cliente_id?: number | null;
        estado?: string | null;
        condicion?: string | null;
        fecha_desde?: string | null;
        fecha_hasta?: string | null;
    };
    stats: {
        total_facturado_mes: number;
        facturas_emitidas_mes: number;
        facturas_anuladas_mes: number;
        ordenes_pendientes_facturacion: number;
        clientes_acumulados_count?: number;
        ordenes_acumuladas_count?: number;
        monto_acumulado_total?: number;
        ordenes_sin_acumular_count?: number;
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

const activeTab = ref<'facturas' | 'acumuladas' | 'sin_acumular'>('facturas');

// --- Clientes disponibles para selector (incluye recién creados en sesión) ---
const localCreatedClients = ref<BillingClientOption[]>([]);
const allBillingClients = computed<BillingClientOption[]>(() => {
    const byId = new Map<number, BillingClientOption>();
    for (const c of props.clientesTodos || []) {
        byId.set(c.id, c);
    }
    for (const c of props.clientes || []) {
        if (!byId.has(c.id)) {
            byId.set(c.id, {
                id: c.id,
                nombre_razon_social: c.nombre_razon_social,
                ruc_ci: c.ruc_ci,
                telefono: c.telefono,
            });
        }
    }
    for (const c of localCreatedClients.value) {
        byId.set(c.id, c);
    }
    return Array.from(byId.values());
});

const onClientCreatedInFacturacion = (cliente: BillingClientOption) => {
    localCreatedClients.value.push(cliente);
};

// --- Filtros de Acumuladas y Sin Acumular ---
const searchAcumuladas = ref('');
const filteredGruposAcumulados = computed(() => {
    const q = searchAcumuladas.value.trim().toLowerCase();
    if (!q) return props.gruposAcumulados || [];
    return (props.gruposAcumulados || []).filter((grupo) => {
        const nombre = (grupo.cliente?.nombre_razon_social || '').toLowerCase();
        const ruc = (grupo.cliente?.ruc_ci || '').toLowerCase();
        const matchesOrder = grupo.ordenes.some(
            (o) =>
                o.numero_orden.toLowerCase().includes(q) ||
                (o.cliente?.nombre_razon_social || '').toLowerCase().includes(q) ||
                (o.vehiculo?.patente || '').toLowerCase().includes(q),
        );
        return nombre.includes(q) || ruc.includes(q) || matchesOrder;
    });
});

const searchSinAcumular = ref('');
const filteredOrdenesSinAcumular = computed(() => {
    const q = searchSinAcumular.value.trim().toLowerCase();
    if (!q) return props.ordenesSinAcumular || [];
    return (props.ordenesSinAcumular || []).filter((ord) => {
        const num = ord.numero_orden.toLowerCase();
        const cli = (ord.cliente?.nombre_razon_social || '').toLowerCase();
        const ruc = (ord.cliente?.ruc_ci || '').toLowerCase();
        const pat = (ord.vehiculo?.patente || '').toLowerCase();
        const rec = (ord.imputaciones?.[0]?.cobro?.numero_recibo || '').toLowerCase();
        return num.includes(q) || cli.includes(q) || ruc.includes(q) || pat.includes(q) || rec.includes(q);
    });
});

// --- Selección múltiple en Ventas/Órdenes sin acumular ---
const selectedSinAcumularIds = ref<number[]>([]);
const allFilteredSelected = computed(() => {
    if (filteredOrdenesSinAcumular.value.length === 0) return false;
    return filteredOrdenesSinAcumular.value.every((o) => selectedSinAcumularIds.value.includes(o.id));
});

const toggleSelectAllSinAcumular = () => {
    if (allFilteredSelected.value) {
        const visibleIds = new Set(filteredOrdenesSinAcumular.value.map((o) => o.id));
        selectedSinAcumularIds.value = selectedSinAcumularIds.value.filter((id) => !visibleIds.has(id));
    } else {
        const merged = new Set([
            ...selectedSinAcumularIds.value,
            ...filteredOrdenesSinAcumular.value.map((o) => o.id),
        ]);
        selectedSinAcumularIds.value = Array.from(merged);
    }
};

const toggleSinAcumularOrder = (id: number) => {
    const idx = selectedSinAcumularIds.value.indexOf(id);
    if (idx >= 0) {
        selectedSinAcumularIds.value.splice(idx, 1);
    } else {
        selectedSinAcumularIds.value.push(id);
    }
};

const selectedSinAcumularTotal = computed(() => {
    return (props.ordenesSinAcumular || [])
        .filter((o) => selectedSinAcumularIds.value.includes(o.id))
        .reduce((acc, o) => acc + Number(o.total_general || 0), 0);
});

// --- Modal: Acumular a Cliente (sin emitir factura aún) ---
const isAccumulateModalOpen = ref(false);
const accumulateForm = useForm({
    cliente_id: null as number | null,
    orden_ids: [] as number[],
});

const ordersInAccumulateModal = computed(() => {
    return (props.ordenesPendientes || []).filter((o) => accumulateForm.orden_ids.includes(o.id));
});

const accumulateModalTotal = computed(() => {
    return ordersInAccumulateModal.value.reduce((acc, o) => acc + Number(o.total_general || 0), 0);
});

const openAccumulateModal = (ordenIds: number[], preselectedClienteId?: number | null) => {
    accumulateForm.clearErrors();
    accumulateForm.orden_ids = [...ordenIds];

    if (preselectedClienteId) {
        const cli = allBillingClients.value.find((c) => c.id === preselectedClienteId);
        accumulateForm.cliente_id = cli && cli.ruc_ci !== '44444401-7' ? cli.id : null;
    } else {
        accumulateForm.cliente_id = null;
    }

    isAccumulateModalOpen.value = true;
};

const submitAccumulateToClient = () => {
    if (!accumulateForm.cliente_id) {
        accumulateForm.setError('cliente_id', 'Debe seleccionar o crear un cliente.');
        return;
    }

    accumulateForm.post(accumulateToClient.url(), {
        preserveScroll: true,
        onSuccess: () => {
            isAccumulateModalOpen.value = false;
            selectedSinAcumularIds.value = [];
            activeTab.value = 'acumuladas';
        },
    });
};

const quitarDeAcumulacion = (ordenIds: number[], mensajeConfirm: string) => {
    if (!confirm(mensajeConfirm)) {
        return;
    }
    router.post(
        removeAccumulation.url(),
        { orden_ids: ordenIds },
        {
            preserveScroll: true,
        },
    );
};

// --- Filtros de Facturas ---
const filterSearch = ref(props.filters.search || '');
const filterEstado = ref(props.filters.estado || '');
const filterCondicion = ref(props.filters.condicion || '');

let searchDebounce: ReturnType<typeof setTimeout> | null = null;
watch([filterSearch, filterEstado, filterCondicion], () => {
    if (searchDebounce) clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
        router.get(
            '/facturas',
            {
                search: filterSearch.value || undefined,
                estado: filterEstado.value || undefined,
                condicion: filterCondicion.value || undefined,
            },
            { preserveState: true, replace: true }
        );
    }, 300);
});

// --- Modal de Consolidación de Factura ---
const isConsolidateModalOpen = ref(false);
const consolidateForm = useForm({
    cliente_id: '' as number | string,
    timbrado: '12548900',
    establecimiento: '001',
    punto_expedicion: '001',
    numero_factura: '',
    fecha_emision: new Date().toISOString().slice(0, 10),
    condicion_venta: 'credito' as 'contado' | 'credito',
    razon_social_impresa: '',
    ruc_ci_impreso: '',
    orden_ids: [] as number[],
});

// Buscador de cliente en el modal
const modalClientSearch = ref('');
const filteredModalClients = computed(() => {
    const q = modalClientSearch.value.trim().toLowerCase();
    if (!q) return props.clientes;
    return props.clientes.filter(c =>
        c.nombre_razon_social.toLowerCase().includes(q) ||
        (c.ruc_ci || '').includes(q)
    );
});

const selectedModalClient = computed(() => {
    return props.clientes.find(c => String(c.id) === String(consolidateForm.cliente_id)) || null;
});

// Órdenes disponibles para el cliente seleccionado (por cliente_facturacion_id o cliente_id original)
const availableOrdersForClient = computed(() => {
    if (!consolidateForm.cliente_id) return [];
    return props.ordenesPendientes.filter(
        o => String(o.cliente_facturacion_id ?? o.cliente_id) === String(consolidateForm.cliente_id)
    );
});

const selectAllClientOrders = () => {
    consolidateForm.orden_ids = availableOrdersForClient.value.map(o => o.id);
};

const clearSelectedOrders = () => {
    consolidateForm.orden_ids = [];
};

const toggleOrderSelection = (id: number) => {
    const idx = consolidateForm.orden_ids.indexOf(id);
    if (idx >= 0) {
        consolidateForm.orden_ids.splice(idx, 1);
    } else {
        consolidateForm.orden_ids.push(id);
    }
};

// Totales estimados de la factura a generar
const calculatedTotals = computed(() => {
    const selectedOrders = props.ordenesPendientes.filter(o => consolidateForm.orden_ids.includes(o.id));
    let gravado10 = 0;
    let gravado5 = 0;
    let exento = 0;

    for (const ord of selectedOrders) {
        for (const it of ord.items || []) {
            const subtotal = Number(
                it.subtotal_bruto ?? Number(it.precio_final_unitario || 0) * Number(it.cantidad || 1)
            );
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

const proximoNumeroFacturaVisual = computed(() => {
    const est = String(consolidateForm.establecimiento || '001').padStart(3, '0');
    const pto = String(consolidateForm.punto_expedicion || '001').padStart(3, '0');
    const num = String(consolidateForm.numero_factura || '0000001').padStart(7, '0');
    return `${est}-${pto}-${num}`;
});

const openConsolidateModal = (
    preselectedClienteId?: number,
    singleOrdenId?: number,
    condicionDefault?: 'contado' | 'credito',
) => {
    consolidateForm.reset();
    const pf = props.proximaFactura;
    consolidateForm.timbrado = pf?.timbrado || '12548900';
    consolidateForm.establecimiento = pf?.establecimiento || '001';
    consolidateForm.punto_expedicion = pf?.punto_expedicion || '001';
    consolidateForm.numero_factura = pf?.numero_factura || '0000001';
    consolidateForm.fecha_emision = new Date().toISOString().slice(0, 10);
    consolidateForm.condicion_venta = condicionDefault || 'contado';
    modalClientSearch.value = '';

    if (preselectedClienteId) {
        consolidateForm.cliente_id = preselectedClienteId;
        const cli = props.clientes.find(c => c.id === preselectedClienteId);
        if (cli) {
            consolidateForm.razon_social_impresa = cli.nombre_razon_social;
            consolidateForm.ruc_ci_impreso = cli.ruc_ci || '44444401-7';
            if (singleOrdenId) {
                consolidateForm.orden_ids = [singleOrdenId];
            } else {
                consolidateForm.orden_ids = props.ordenesPendientes
                    .filter(o => (o.cliente_facturacion_id ?? o.cliente_id) === preselectedClienteId)
                    .map(o => o.id);
            }
        }
    } else if (props.clientes.length > 0) {
        const first = props.clientes[0];
        consolidateForm.cliente_id = first.id;
        consolidateForm.razon_social_impresa = first.nombre_razon_social;
        consolidateForm.ruc_ci_impreso = first.ruc_ci || '44444401-7';
        consolidateForm.orden_ids = props.ordenesPendientes
            .filter(o => (o.cliente_facturacion_id ?? o.cliente_id) === first.id)
            .map(o => o.id);
    }

    isConsolidateModalOpen.value = true;
};

const openConsolidateForGroup = (grupo: GrupoAcumuladoFacturacion) => {
    openConsolidateModal(grupo.cliente_id, undefined, grupo.condicion_sugerida);
};

const onClientChanged = (clienteId: number | string) => {
    consolidateForm.cliente_id = clienteId;
    const cli = props.clientes.find(c => String(c.id) === String(clienteId));
    if (cli) {
        consolidateForm.razon_social_impresa = cli.nombre_razon_social;
        consolidateForm.ruc_ci_impreso = cli.ruc_ci || '44444401-7';
        consolidateForm.orden_ids = props.ordenesPendientes
            .filter(o => String(o.cliente_facturacion_id ?? o.cliente_id) === String(clienteId))
            .map(o => o.id);
    }
};

const submitConsolidate = () => {
    if (consolidateForm.orden_ids.length === 0) {
        alert('Debe seleccionar al menos una orden para consolidar en la factura.');
        return;
    }
    if (!consolidateForm.numero_factura.trim()) {
        alert('Debe ingresar el número de factura preimpresa.');
        return;
    }
    consolidateForm.post(consolidateInvoiceRoute.url(), {
        onSuccess: () => {
            isConsolidateModalOpen.value = false;
        },
    });
};

const anularFactura = (factura: Factura) => {
    if (!confirm(`¿Confirma la anulación de la Factura N° ${factura.nro_completo || factura.numero_factura}? Las órdenes asociadas volverán a quedar pendientes de facturación.`)) {
        return;
    }
    router.post(`/facturas/${factura.id}/anular`, {}, {
        preserveScroll: true,
    });
};
</script>

<template>
    <AppLayout title="Facturación Tradicional Preimpresa">
        <Head title="Módulo de Facturación" />

        <div class="space-y-6">
            <!-- Banner de Alerta DNIT de Timbrado -->
            <div
                v-if="proximaFactura && (proximaFactura.alerta_vencimiento || proximaFactura.alerta_agotamiento || proximaFactura.is_vencido || proximaFactura.is_agotado)"
                class="flex items-start justify-between gap-3 rounded-2xl border p-4 shadow-sm"
                :class="(proximaFactura.is_vencido || proximaFactura.is_agotado) ? 'border-red-200 bg-red-50 text-red-900' : 'border-amber-200 bg-amber-50 text-amber-900'"
            >
                <div class="flex items-center gap-3">
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl" :class="(proximaFactura.is_vencido || proximaFactura.is_agotado) ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700'">
                        <AppIcon name="alert-triangle" class-name="h-4 w-4" />
                    </div>
                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider">
                            <span v-if="proximaFactura.is_vencido">¡Timbrado Vencido!</span>
                            <span v-else-if="proximaFactura.is_agotado">¡Talonario Agotado!</span>
                            <span v-else-if="proximaFactura.alerta_vencimiento">Aviso de Vencimiento de Timbrado</span>
                            <span v-else>Alerta de Consumo de Talonario</span>
                        </h4>
                        <p class="text-xs mt-0.5">
                            Timbrado N° {{ proximaFactura.timbrado }} ({{ proximaFactura.establecimiento }}-{{ proximaFactura.punto_expedicion }}).
                            <template v-if="proximaFactura.dias_para_vencer !== null && proximaFactura.dias_para_vencer !== undefined && proximaFactura.dias_para_vencer <= 30">
                                Vence en {{ proximaFactura.dias_para_vencer }} días ({{ proximaFactura.vigencia_hasta }}).
                            </template>
                            <template v-if="proximaFactura.porcentaje_utilizado !== undefined">
                                Rango consumido al {{ proximaFactura.porcentaje_utilizado }}% (quedan {{ proximaFactura.numeros_restantes }} números).
                            </template>
                        </p>
                    </div>
                </div>
                <Link
                    href="/configuracion"
                    class="rounded-xl border border-current px-3 py-1.5 text-xs font-semibold hover:bg-white/50 transition-colors shrink-0"
                >
                    Gestionar Timbrados
                </Link>
            </div>

            <!-- Header Card -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm">
                <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div>
                        <div class="flex items-center gap-3">
                            <h1 class="text-xl font-bold tracking-tight text-[#1A1A1A]">
                                Facturación Tradicional y Consolidada
                            </h1>
                            <span class="rounded-full bg-[#221BE7]/10 px-3 py-1 text-xs font-semibold text-[#221BE7]">
                                Preimpresa / SET
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-[#757575]">
                            Consolidación de órdenes de trabajo en facturas legales preimpresas, liquidación de IVA (10%, 5%, Exenta) y cobranzas diferidas.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <button
                            type="button"
                            class="inline-flex items-center gap-2 rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-4 py-2.5 text-xs font-bold text-[#1A1A1A] shadow-xs hover:bg-white hover:border-[#221BE7] hover:text-[#221BE7] transition"
                            :disabled="sendingTestEmail"
                            title="Enviar correo de prueba con el resumen de facturación de fin de mes"
                            @click="sendTestAlertEmail()"
                        >
                            <AppIcon name="mail" class-name="h-4 w-4" />
                            <span>{{ sendingTestEmail ? 'Enviando...' : 'Probar Email Fin de Mes' }}</span>
                        </button>

                        <button
                            type="button"
                            class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-[#1b15be] transition"
                            @click="openConsolidateModal()"
                        >
                            <AppIcon name="plus" class-name="h-4 w-4" />
                            <span>Consolidar Factura Preimpresa</span>
                        </button>
                    </div>

                </div>

                <!-- KPI Metric Cards -->
                <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Facturado Este Mes</p>
                        <p class="mt-1 text-lg font-extrabold text-[#221BE7]">
                            {{ formatGs(stats.total_facturado_mes) }}
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">Suma total de facturas emitidas</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Facturas Emitidas</p>
                        <p class="mt-1 text-lg font-extrabold text-[#1A1A1A]">
                            {{ stats.facturas_emitidas_mes }} comprobantes
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">Emitidas en el mes en curso</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Facturas Anuladas</p>
                        <p class="mt-1 text-lg font-extrabold text-red-600">
                            {{ stats.facturas_anuladas_mes }} comprobantes
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">Comprobantes invalidados</p>
                    </div>

                    <div
                        class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4 cursor-pointer hover:border-blue-400 hover:bg-blue-50/30 transition"
                        @click="activeTab = (gruposAcumulados.length > 0 ? 'acumuladas' : 'sin_acumular')"
                    >
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Por Facturar / Acumuladas</p>
                        <p class="mt-1 text-lg font-extrabold text-blue-700">
                            {{ stats.clientes_acumulados_count ?? gruposAcumulados.length }} cli. &bull; {{ stats.ordenes_pendientes_facturacion }} órd.
                        </p>
                        <p class="mt-1 text-[10px] text-[#757575]">
                            Acumulado: {{ formatGs(stats.monto_acumulado_total ?? 0) }} (clic para ver)
                        </p>
                    </div>
                </div>
            </div>

            <!-- Tabs Navigation -->
            <div class="flex flex-wrap items-center gap-2 border-b border-[#E5E5E5] pb-2">
                <button
                    type="button"
                    class="rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === 'facturas' ? 'bg-[#221BE7] text-white shadow-sm' : 'bg-white border border-[#E5E5E5] text-[#757575] hover:text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                    @click="activeTab = 'facturas'"
                >
                    Historial de Facturas Emitidas ({{ facturas.total }})
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === 'acumuladas' ? 'bg-[#221BE7] text-white shadow-sm' : 'bg-white border border-[#E5E5E5] text-[#757575] hover:text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                    @click="activeTab = 'acumuladas'"
                >
                    <span>Facturas Acumuladas por Cliente</span>
                    <span
                        class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                        :class="activeTab === 'acumuladas' ? 'bg-white text-[#221BE7]' : 'bg-blue-100 text-blue-800 border border-blue-200'"
                    >
                        {{ gruposAcumulados.length }} clientes
                    </span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === 'sin_acumular' ? 'bg-[#221BE7] text-white shadow-sm' : 'bg-white border border-[#E5E5E5] text-[#757575] hover:text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                    @click="activeTab = 'sin_acumular'"
                >
                    <span>Ventas y Órdenes sin Acumular</span>
                    <span
                        class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                        :class="activeTab === 'sin_acumular' ? 'bg-white text-[#221BE7]' : 'bg-amber-100 text-amber-800 border border-amber-300'"
                    >
                        {{ ordenesSinAcumular.length }} sin asignar
                    </span>
                </button>
            </div>

            <!-- ========================================== -->
            <!-- TAB 1: HISTORIAL DE FACTURAS EMITIDAS      -->
            <!-- ========================================== -->
            <div v-if="activeTab === 'facturas'" class="space-y-4">
                <!-- Filters Bar -->
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-4 rounded-xl border border-[#E5E5E5] bg-white p-4">
                    <div class="sm:col-span-2">
                        <label class="block text-[10px] font-bold uppercase text-[#757575] mb-1">Buscar Comprobante</label>
                        <div class="relative">
                            <input
                                v-model="filterSearch"
                                type="text"
                                placeholder="Buscar por N° Factura, Timbrado, Cliente o RUC..."
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase text-[#757575] mb-1">Estado</label>
                        <select
                            v-model="filterEstado"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                        >
                            <option value="">Todos los estados</option>
                            <option value="emitida">Emitida</option>
                            <option value="anulada">Anulada</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase text-[#757575] mb-1">Condición</label>
                        <select
                            v-model="filterCondicion"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                        >
                            <option value="">Todas las condiciones</option>
                            <option value="contado">Contado</option>
                            <option value="credito">Crédito</option>
                        </select>
                    </div>
                </div>

                <!-- Facturas Table -->
                <div class="overflow-hidden rounded-xl border border-[#E5E5E5] bg-white shadow-sm">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-[#F5F5F5] uppercase text-[#757575] font-semibold tracking-wider">
                                <tr>
                                    <th class="px-4 py-3">Fecha</th>
                                    <th class="px-4 py-3">N° Factura</th>
                                    <th class="px-4 py-3">Timbrado</th>
                                    <th class="px-4 py-3">Cliente / Razón Social</th>
                                    <th class="px-4 py-3">Condición</th>
                                    <th class="px-4 py-3 text-center">Órdenes</th>
                                    <th class="px-4 py-3 text-right">IVA Total</th>
                                    <th class="px-4 py-3 text-right">Total Factura</th>
                                    <th class="px-4 py-3 text-center">Estado</th>
                                    <th class="px-4 py-3 text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="fac in facturas.data"
                                    :key="fac.id"
                                    class="hover:bg-neutral-50 transition"
                                >
                                    <td class="px-4 py-3 font-medium text-[#1A1A1A]">
                                        {{ formatDate(fac.fecha_emision) }}
                                    </td>
                                    <td class="px-4 py-3 font-mono font-bold text-[#221BE7]">
                                        {{ fac.nro_completo || fac.numero_factura }}
                                    </td>
                                    <td class="px-4 py-3 font-mono text-[#757575]">
                                        {{ fac.timbrado }}
                                    </td>
                                    <td class="px-4 py-3">
                                        <p class="font-bold text-[#1A1A1A]">{{ fac.razon_social_impresa }}</p>
                                        <p class="text-[10px] text-[#757575]">RUC/CI: {{ fac.ruc_ci_impreso }}</p>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span
                                            class="rounded px-2 py-0.5 text-[10px] font-bold uppercase"
                                            :class="fac.condicion_venta === 'contado' ? 'bg-emerald-100 text-emerald-800' : 'bg-blue-100 text-blue-800'"
                                        >
                                            {{ fac.condicion_venta }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-center font-bold text-[#1A1A1A]">
                                        {{ fac.ordenes_count || 1 }} ord.
                                    </td>
                                    <td class="px-4 py-3 text-right font-medium text-[#757575]">
                                        {{ formatGs(fac.total_iva) }}
                                    </td>
                                    <td class="px-4 py-3 text-right font-extrabold text-[#1A1A1A]">
                                        {{ formatGs(fac.total_factura) }}
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <span
                                            class="rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase"
                                            :class="fac.estado === 'emitida' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'"
                                        >
                                            {{ fac.estado }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <div class="flex items-center justify-center gap-1.5">
                                            <Link
                                                :href="`/facturas/${fac.id}`"
                                                class="rounded-lg border border-[#E5E5E5] px-2.5 py-1 text-[11px] font-bold text-[#1A1A1A] hover:bg-[#F5F5F5] transition"
                                                title="Ver detalle"
                                            >
                                                Ver
                                            </Link>
                                            <Link
                                                :href="`/facturas/${fac.id}/imprimir`"
                                                class="inline-flex items-center gap-1 rounded-lg border border-[#E5E5E5] bg-white px-2 py-1 text-[11px] font-bold text-[#221BE7] hover:bg-indigo-50 transition"
                                                title="Imprimir formato legal"
                                            >
                                                <AppIcon name="printer" class-name="h-3 w-3" />
                                                <span>Imprimir</span>
                                            </Link>
                                            <button
                                                v-if="fac.estado === 'emitida'"
                                                type="button"
                                                class="rounded-lg border border-red-200 px-2 py-1 text-[11px] font-bold text-red-600 hover:bg-red-50 transition"
                                                title="Anular factura"
                                                @click="anularFactura(fac)"
                                            >
                                                Anular
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="facturas.data.length === 0">
                                    <td colspan="10" class="py-12 text-center text-[#757575]">
                                        No se encontraron facturas emitidas bajo los filtros seleccionados.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="border-t border-[#E5E5E5] p-3">
                        <Pagination :links="facturas.links" />
                    </div>
                </div>
            </div>

            <!-- ========================================== -->
            <!-- TAB 2: FACTURAS ACUMULADAS POR CLIENTE     -->
            <!-- ========================================== -->
            <div v-else-if="activeTab === 'acumuladas'" class="space-y-4">
                <!-- Banner de Alerta de Cierre de Mes -->
                <div
                    v-if="alertaFinDeMes?.activo"
                    class="rounded-xl border-2 border-amber-400 bg-amber-50 p-4 shadow-xs"
                >
                    <div class="flex items-start gap-3">
                        <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-xl bg-amber-500 text-xs font-extrabold text-white shadow-xs">
                            !
                        </span>
                        <div class="flex-1">
                            <div class="flex items-center gap-2">
                                <h4 class="text-xs font-bold uppercase tracking-wider text-amber-950">
                                    Aviso de Cierre Fiscal ({{ alertaFinDeMes.fecha_fin_mes }}) &bull; Quedan {{ alertaFinDeMes.dias_texto }}
                                </h4>
                                <span class="rounded-full bg-amber-200 px-2 py-0.5 text-[10px] font-bold text-amber-900">
                                    {{ alertaFinDeMes.ordenes_count }} órdenes pendientes
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-amber-900">
                                {{ alertaFinDeMes.mensaje }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Header / Buscador Tab Acumuladas -->
                <div class="flex flex-col gap-3 rounded-xl border border-blue-200 bg-blue-50/60 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="text-sm font-extrabold text-blue-950">
                                📁 Facturas Acumuladas Listas para Emitir
                            </h3>
                            <span class="rounded-full bg-blue-200 px-2.5 py-0.5 text-xs font-bold text-blue-900">
                                {{ gruposAcumulados.length }} clientes &bull; {{ formatGs(stats.monto_acumulado_total ?? 0) }}
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-blue-900/80">
                            Cada tarjeta agrupa las ventas y servicios de taller acumulados a un cliente. Presioná <strong>Facturar</strong> para revisar todo el detalle y confirmar la factura.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative w-full sm:w-64">
                            <AppIcon name="search" class-name="absolute left-3 top-2.5 h-3.5 w-3.5 text-[#757575]" />
                            <input
                                v-model="searchAcumuladas"
                                type="text"
                                placeholder="Filtrar cliente, RUC o N° orden..."
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white py-2 pr-3 pl-8 text-xs text-[#1A1A1A] focus:border-[#221BE7]"
                            />
                        </div>
                        <button
                            v-if="ordenesSinAcumular.length > 0"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-[#221BE7]/30 bg-white px-3.5 py-2 text-xs font-bold text-[#221BE7] hover:bg-[#221BE7]/5 transition"
                            @click="activeTab = 'sin_acumular'"
                        >
                            <AppIcon name="plus" class-name="h-3.5 w-3.5" />
                            <span>Acumular Ventas Existentes ({{ ordenesSinAcumular.length }})</span>
                        </button>
                    </div>
                </div>

                <!-- Tarjetas Agrupadas por Cliente -->
                <div class="space-y-4">
                    <div
                        v-for="grupo in filteredGruposAcumulados"
                        :key="grupo.cliente_id"
                        class="overflow-hidden rounded-xl border border-[#E5E5E5] bg-white shadow-sm"
                    >
                        <!-- Cabecera del Cliente -->
                        <div class="flex flex-col gap-3 border-b border-[#E5E5E5] bg-[#FAFAFA] p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h4 class="text-sm font-extrabold text-[#1A1A1A]">
                                        {{ grupo.cliente?.nombre_razon_social || 'Cliente sin nombre' }}
                                    </h4>
                                    <span class="rounded-md border border-[#E5E5E5] bg-white px-2 py-0.5 font-mono text-[11px] font-bold text-[#757575]">
                                        RUC/CI: {{ grupo.cliente?.ruc_ci || 'S/N' }}
                                    </span>
                                    <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-[10px] font-bold text-blue-800">
                                        {{ grupo.ordenes_count }} {{ grupo.ordenes_count === 1 ? 'operación acumulada' : 'operaciones acumuladas' }}
                                    </span>
                                    <span
                                        class="rounded-full px-2.5 py-0.5 text-[10px] font-bold"
                                        :class="grupo.todas_pagadas ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                    >
                                        {{ grupo.todas_pagadas ? '✓ Todo cobrado (Sugerido: Contado)' : '⏳ Incluye Cta. Cte./Pendiente (Sugerido: Crédito)' }}
                                    </span>
                                </div>
                                <div class="flex flex-wrap items-center gap-4 text-[11px] text-[#757575]">
                                    <span>Grav. 10%: <strong class="text-[#1A1A1A]">{{ formatGs(grupo.total_gravado_10) }}</strong></span>
                                    <span v-if="grupo.total_gravado_5 > 0">Grav. 5%: <strong class="text-[#1A1A1A]">{{ formatGs(grupo.total_gravado_5) }}</strong></span>
                                    <span v-if="grupo.total_exento > 0">Exento: <strong class="text-[#1A1A1A]">{{ formatGs(grupo.total_exento) }}</strong></span>
                                    <span>IVA Total: <strong class="text-[#221BE7]">{{ formatGs(grupo.total_iva) }}</strong></span>
                                </div>
                            </div>

                            <div class="flex items-center gap-3 self-end sm:self-center">
                                <div class="text-right">
                                    <span class="block text-[10px] font-bold uppercase tracking-wider text-[#757575]">Total a Facturar</span>
                                    <span class="text-lg font-extrabold text-[#221BE7]">{{ formatGs(grupo.total_monto) }}</span>
                                </div>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-[#1b15be]"
                                    @click="openConsolidateForGroup(grupo)"
                                >
                                    <AppIcon name="file-text" class-name="h-4 w-4" />
                                    <span>Facturar ({{ grupo.ordenes_count }})</span>
                                </button>
                            </div>
                        </div>

                        <!-- Detalle de Órdenes Acumuladas para este Cliente -->
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-[#F5F5F5]/70 text-[10px] font-bold uppercase text-[#757575]">
                                    <tr>
                                        <th class="px-4 py-2.5">Orden / Fecha</th>
                                        <th class="px-4 py-2.5">Origen en Taller / Caja</th>
                                        <th class="px-4 py-2.5">Detalle de Productos / Servicios</th>
                                        <th class="px-4 py-2.5">Cobro / Estado</th>
                                        <th class="px-4 py-2.5 text-right">Subtotal</th>
                                        <th class="px-4 py-2.5 text-center">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#E5E5E5]">
                                    <tr v-for="ord in grupo.ordenes" :key="ord.id" class="hover:bg-neutral-50/70">
                                        <td class="px-4 py-3 align-top">
                                            <p class="font-mono font-bold text-[#221BE7]">#{{ ord.numero_orden }}</p>
                                            <p class="text-[10px] text-[#757575]">{{ formatDate(ord.fecha_emision) }}</p>
                                        </td>
                                        <td class="px-4 py-3 align-top">
                                            <p class="font-semibold text-[#1A1A1A]">
                                                {{ ord.vehiculo ? `🚗 ${ord.vehiculo.patente} (${ord.vehiculo.modelo})` : 'Mostrador / Venta Directa' }}
                                            </p>
                                            <p
                                                v-if="ord.cliente && ord.cliente.id !== grupo.cliente_id"
                                                class="mt-0.5 inline-flex items-center gap-1 rounded bg-neutral-100 px-1.5 py-0.5 text-[10px] font-medium text-[#757575]"
                                            >
                                                Cliente original: {{ ord.cliente.nombre_razon_social }}
                                            </p>
                                        </td>
                                        <td class="px-4 py-3 align-top">
                                            <div class="flex flex-wrap gap-1">
                                                <span
                                                    v-for="it in ord.items"
                                                    :key="it.id"
                                                    class="rounded bg-[#F5F5F5] px-2 py-0.5 text-[11px] text-[#1A1A1A]"
                                                >
                                                    {{ it.cantidad }}x {{ it.descripcion_historica }} ({{ formatGs(it.subtotal_bruto ?? Number(it.precio_final_unitario) * Number(it.cantidad)) }})
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 align-top">
                                            <span
                                                v-if="ord.imputaciones && ord.imputaciones.length > 0"
                                                class="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-100 px-2.5 py-0.5 text-[10px] font-bold text-emerald-800"
                                            >
                                                ✓ Recibo #{{ ord.imputaciones[0]?.cobro?.numero_recibo }}
                                            </span>
                                            <span
                                                v-else-if="ord.estado_pago === 'acumulado_cuenta'"
                                                class="inline-flex items-center gap-1 rounded-full border border-blue-200 bg-blue-100 px-2.5 py-0.5 text-[10px] font-bold text-blue-800"
                                            >
                                                📁 A Cta. Cte.
                                            </span>
                                            <span
                                                v-else
                                                class="inline-flex items-center gap-1 rounded-full bg-neutral-100 px-2.5 py-0.5 text-[10px] font-bold text-[#757575]"
                                            >
                                                ⏳ Pendiente de Pago
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-right align-top font-extrabold text-[#1A1A1A]">
                                            {{ formatGs(ord.total_general) }}
                                        </td>
                                        <td class="px-4 py-3 text-center align-top">
                                            <div class="flex items-center justify-center gap-1.5">
                                                <button
                                                    type="button"
                                                    class="rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1 text-[11px] font-bold text-[#1A1A1A] transition hover:bg-[#F5F5F5]"
                                                    title="Reasignar esta orden a otro cliente"
                                                    @click="openAccumulateModal([ord.id], grupo.cliente_id)"
                                                >
                                                    Cambiar cliente
                                                </button>
                                                <button
                                                    type="button"
                                                    class="rounded-lg border border-red-200 bg-white px-2.5 py-1 text-[11px] font-bold text-red-600 transition hover:bg-red-50"
                                                    title="Quitar de este grupo y volver a Sin Acumular"
                                                    @click="quitarDeAcumulacion([ord.id], `¿Quitar la orden #${ord.numero_orden} de las acumuladas de ${grupo.cliente?.nombre_razon_social || 'este cliente'}?`)"
                                                >
                                                    Quitar
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div
                        v-if="filteredGruposAcumulados.length === 0"
                        class="rounded-xl border border-[#E5E5E5] bg-white py-12 text-center text-xs text-[#757575]"
                    >
                        <p class="font-semibold text-[#1A1A1A]">No hay facturas acumuladas por cliente en este momento.</p>
                        <p class="mt-1">
                            Podés acumular ventas desde <strong>Caja</strong> o asignar órdenes existentes desde la pestaña
                            <button
                                type="button"
                                class="font-bold text-[#221BE7] hover:underline"
                                @click="activeTab = 'sin_acumular'"
                            >
                                Ventas y Órdenes sin Acumular
                            </button>.
                        </p>
                    </div>
                </div>
            </div>

            <!-- =================================================== -->
            <!-- TAB 3: VENTAS Y ÓRDENES EXISTENTES SIN ACUMULAR     -->
            <!-- =================================================== -->
            <div v-else class="space-y-4">
                <div class="flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50/60 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="text-sm font-extrabold text-amber-950">
                                ⚠️ Ventas y Servicios de Taller sin Cliente de Facturación Acumulado
                            </h3>
                            <span class="rounded-full bg-amber-200 px-2.5 py-0.5 text-xs font-bold text-amber-900">
                                {{ ordenesSinAcumular.length }} disponibles
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-amber-900/80">
                            Seleccioná una o varias ventas existentes y elegí a qué cliente acumularlas (sin emitir factura todavía), o facturalas directamente.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative w-full sm:w-64">
                            <AppIcon name="search" class-name="absolute left-3 top-2.5 h-3.5 w-3.5 text-[#757575]" />
                            <input
                                v-model="searchSinAcumular"
                                type="text"
                                placeholder="Buscar orden, cliente, chapa o recibo..."
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white py-2 pr-3 pl-8 text-xs text-[#1A1A1A] focus:border-[#221BE7]"
                            />
                        </div>
                        <button
                            v-if="ordenesPendientes.length > 0"
                            type="button"
                            class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-[#1b15be]"
                            @click="openConsolidateModal()"
                        >
                            <AppIcon name="file-text" class-name="h-4 w-4" />
                            <span>Consolidar Directo</span>
                        </button>
                    </div>
                </div>

                <!-- Barra de Acción Múltiple al seleccionar órdenes -->
                <div
                    v-if="selectedSinAcumularIds.length > 0"
                    class="flex flex-col gap-3 rounded-xl border-2 border-blue-500 bg-blue-50 p-3.5 shadow-xs sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="flex items-center gap-3 text-xs">
                        <span class="rounded-lg bg-blue-600 px-2.5 py-1 font-extrabold text-white">
                            {{ selectedSinAcumularIds.length }} seleccionada(s)
                        </span>
                        <span class="font-bold text-blue-950">
                            Total acumulado seleccionado: {{ formatGs(selectedSinAcumularTotal) }}
                        </span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="rounded-xl border border-blue-300 bg-white px-3 py-1.5 text-xs font-bold text-blue-900 hover:bg-blue-100 transition"
                            @click="selectedSinAcumularIds = []"
                        >
                            Limpiar selección
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-blue-700 transition"
                            @click="openAccumulateModal(selectedSinAcumularIds)"
                        >
                            <AppIcon name="clipboard-list" class-name="h-4 w-4" />
                            <span>Acumular a Cliente (sin emitir)</span>
                        </button>
                    </div>
                </div>

                <div class="overflow-hidden rounded-xl border border-[#E5E5E5] bg-white shadow-sm">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-[#F5F5F5] font-semibold uppercase text-[#757575]">
                                <tr>
                                    <th class="w-10 px-4 py-3 text-center">
                                        <input
                                            type="checkbox"
                                            :checked="allFilteredSelected"
                                            class="rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                            title="Seleccionar todas las visibles"
                                            @change="toggleSelectAllSinAcumular"
                                        />
                                    </th>
                                    <th class="px-4 py-3">N° Orden / Fecha</th>
                                    <th class="px-4 py-3">Cliente Original / RUC</th>
                                    <th class="px-4 py-3">Vehículo</th>
                                    <th class="px-4 py-3">Ítems / Servicios</th>
                                    <th class="px-4 py-3">Origen / Estado Cobro</th>
                                    <th class="px-4 py-3 text-right">Monto Total</th>
                                    <th class="px-4 py-3 text-center">Acción</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="ord in filteredOrdenesSinAcumular"
                                    :key="ord.id"
                                    class="transition hover:bg-amber-50/20"
                                    :class="selectedSinAcumularIds.includes(ord.id) ? 'bg-blue-50/40' : ''"
                                >
                                    <td class="px-4 py-3 text-center">
                                        <input
                                            type="checkbox"
                                            :checked="selectedSinAcumularIds.includes(ord.id)"
                                            class="rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                            @change="toggleSinAcumularOrder(ord.id)"
                                        />
                                    </td>
                                    <td class="px-4 py-3">
                                        <p class="font-mono font-bold text-[#221BE7]">#{{ ord.numero_orden }}</p>
                                        <p class="text-[10px] text-[#757575]">{{ formatDate(ord.fecha_emision) }}</p>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-bold text-[#1A1A1A]">
                                            {{ ord.cliente?.nombre_razon_social || 'Consumidor Final' }}
                                        </div>
                                        <div class="font-mono text-[11px] text-[#757575]">
                                            RUC/CI: {{ ord.cliente?.ruc_ci || 'S/N' }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 font-medium text-[#757575]">
                                        {{ ord.vehiculo ? `${ord.vehiculo.patente} (${ord.vehiculo.modelo})` : 'Mostrador / Sin vehículo' }}
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex flex-wrap gap-1">
                                            <span
                                                v-for="it in (ord.items || []).slice(0, 2)"
                                                :key="it.id"
                                                class="rounded bg-neutral-100 px-1.5 py-0.5 text-[10px] text-[#1A1A1A]"
                                            >
                                                {{ it.cantidad }}x {{ it.descripcion_historica }}
                                            </span>
                                            <span
                                                v-if="(ord.items?.length || 0) > 2"
                                                class="rounded bg-neutral-100 px-1.5 py-0.5 text-[10px] font-bold text-[#757575]"
                                            >
                                                +{{ (ord.items?.length || 0) - 2 }} más
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 font-semibold">
                                        <span
                                            v-if="ord.imputaciones && ord.imputaciones.length > 0"
                                            class="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-100 px-2.5 py-0.5 text-[10px] font-bold text-emerald-800"
                                        >
                                            ✓ Cobrado (Recibo #{{ ord.imputaciones[0]?.cobro?.numero_recibo }})
                                        </span>
                                        <span
                                            v-else-if="ord.estado_pago === 'acumulado_cuenta'"
                                            class="inline-flex items-center gap-1 rounded-full border border-blue-200 bg-blue-100 px-2.5 py-0.5 text-[10px] font-bold text-blue-800"
                                        >
                                            📁 Acumulado a Cta. Cte.
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1 rounded-full bg-neutral-100 px-2.5 py-0.5 text-[10px] font-bold text-[#757575]"
                                        >
                                            ⏳ Pendiente de Pago
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right font-extrabold text-[#1A1A1A]">
                                        {{ formatGs(ord.total_general) }}
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <div class="flex items-center justify-center gap-1.5">
                                            <button
                                                type="button"
                                                class="rounded-lg border border-blue-300 bg-blue-50 px-2.5 py-1.5 text-[11px] font-bold text-blue-800 transition hover:bg-blue-100"
                                                @click="openAccumulateModal([ord.id], ord.cliente_id)"
                                            >
                                                📁 Acumular a cliente
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded-lg bg-[#221BE7] px-2.5 py-1.5 text-[11px] font-bold text-white shadow-xs transition hover:bg-[#1b15be]"
                                                @click="openConsolidateModal(ord.cliente_id, ord.id)"
                                            >
                                                Facturar
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="filteredOrdenesSinAcumular.length === 0">
                                    <td colspan="8" class="py-12 text-center text-[#757575]">
                                        🎉 No hay órdenes o ventas sin acumular pendientes de asignación.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- MODAL: CONSOLIDAR FACTURA PREIMPRESA (1 FACTURA -> N ORD) -->
        <!-- ======================================================== -->
        <Modal :show="isConsolidateModalOpen" max-width="full" @close="isConsolidateModalOpen = false">
            <div class="p-6 space-y-4">
                <div class="border-b border-[#E5E5E5] pb-3 flex items-center justify-between">
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-base font-bold text-[#1A1A1A]">
                                Consolidar Órdenes en Factura Preimpresa
                            </h2>
                            <span class="rounded-full bg-[#221BE7]/10 px-2.5 py-0.5 text-xs font-bold text-[#221BE7]">
                                1 Factura ↔ N Órdenes
                            </span>
                        </div>
                        <p class="text-xs text-[#757575] mt-0.5">
                            Selecciona las órdenes del cliente, numera el comprobante físico oficial y liquida el IVA.
                        </p>
                    </div>
                </div>

                <!-- Banner Próximo Número Preimpreso Sugerido -->
                <div class="rounded-xl border border-[#221BE7]/20 bg-[#221BE7]/5 p-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-[#757575]">
                            Próximo Comprobante Preimpreso a Emitir
                        </span>
                        <p class="font-mono text-base font-extrabold text-[#221BE7]">
                            {{ proximoNumeroFacturaVisual }}
                        </p>
                    </div>
                    <div class="text-xs text-[#757575] sm:text-right">
                        <span>Timbrado Oficial: <strong class="text-[#1A1A1A]">{{ consolidateForm.timbrado }}</strong></span>
                        <span class="block text-[11px] text-[#757575]">Asegúrate de que coincida con el número preimpreso de tu talonario físico.</span>
                    </div>
                </div>

                <form @submit.prevent="submitConsolidate" class="space-y-4">
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                        <!-- COLUMNA IZQUIERDA: DATOS FISCALES DEL TALONARIO PREIMPRESO (5 cols) -->
                        <div class="lg:col-span-5 space-y-3.5 rounded-xl border border-[#E5E5E5] bg-[#FAFAFA] p-4">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-[#1A1A1A] border-b border-[#E5E5E5] pb-2">
                                1. Datos del Comprobante Físico
                            </h3>

                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    Cliente / Titular
                                </label>
                                <select
                                    v-model="consolidateForm.cliente_id"
                                    class="mt-1 w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs font-bold text-[#1A1A1A] focus:border-[#221BE7]"
                                    @change="onClientChanged(consolidateForm.cliente_id)"
                                >
                                    <option v-for="c in clientes" :key="c.id" :value="c.id">
                                        {{ c.nombre_razon_social }} (RUC: {{ c.ruc_ci || 'S/N' }})
                                    </option>
                                </select>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-[#757575]">Timbrado</label>
                                    <input
                                        v-model="consolidateForm.timbrado"
                                        type="text"
                                        maxlength="20"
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

                            <!-- Numeración Preimpresa: 001 - 001 - 0000001 -->
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-[#757575] mb-1">
                                    Número de Factura Preimpresa (Est - Pto - N°)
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

                            <div>
                                <label class="block text-[10px] font-bold uppercase text-[#757575]">Razón Social Impresa</label>
                                <input
                                    v-model="consolidateForm.razon_social_impresa"
                                    type="text"
                                    class="mt-1 w-full rounded-lg border border-[#E5E5E5] bg-white px-2 py-1.5 text-xs font-bold text-[#1A1A1A]"
                                />
                            </div>

                            <!-- Totales de la Factura -->
                            <div class="space-y-1.5 rounded-xl border border-[#221BE7]/20 bg-[#221BE7]/5 p-3 text-xs">
                                <div class="flex justify-between text-[#757575]">
                                    <span>Gravadas 10%:</span>
                                    <span class="font-bold text-[#1A1A1A]">{{ formatGs(calculatedTotals.gravado10) }}</span>
                                </div>
                                <div class="flex justify-between text-[#757575]">
                                    <span>Gravadas 5%:</span>
                                    <span class="font-bold text-[#1A1A1A]">{{ formatGs(calculatedTotals.gravado5) }}</span>
                                </div>
                                <div class="flex justify-between text-[#757575]">
                                    <span>Exentas:</span>
                                    <span class="font-bold text-[#1A1A1A]">{{ formatGs(calculatedTotals.exento) }}</span>
                                </div>
                                <div class="flex justify-between border-t border-[#E5E5E5] pt-1 text-[#221BE7]">
                                    <span class="font-bold">Liquidación IVA Total:</span>
                                    <span class="font-bold">{{ formatGs(calculatedTotals.totalIva) }}</span>
                                </div>
                                <div class="flex justify-between border-t border-[#221BE7]/20 pt-1 text-sm font-extrabold text-[#1A1A1A]">
                                    <span>TOTAL FACTURA:</span>
                                    <span class="text-[#221BE7]">{{ formatGs(calculatedTotals.totalFactura) }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- COLUMNA DERECHA: SELECTOR DE ÓRDENES A CONSOLIDAR (7 cols) -->
                        <div class="lg:col-span-7 space-y-3 rounded-xl border border-[#E5E5E5] bg-white p-4">
                            <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-2">
                                <span class="text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    2. Órdenes a Consolidar ({{ consolidateForm.orden_ids.length }} seleccionadas)
                                </span>
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        class="text-[11px] font-bold text-[#221BE7] hover:underline"
                                        @click="selectAllClientOrders"
                                    >
                                        Seleccionar Todas
                                    </button>
                                    <span class="text-[#E5E5E5]">|</span>
                                    <button
                                        type="button"
                                        class="text-[11px] font-bold text-[#757575] hover:underline"
                                        @click="clearSelectedOrders"
                                    >
                                        Limpiar
                                    </button>
                                </div>
                            </div>

                            <!-- Listado de Órdenes del Cliente -->
                            <div class="h-[460px] overflow-y-auto space-y-2 pr-1">
                                <div
                                    v-for="orden in availableOrdersForClient"
                                    :key="orden.id"
                                    class="flex items-start gap-3 rounded-xl border p-3 transition cursor-pointer"
                                    :class="consolidateForm.orden_ids.includes(orden.id) ? 'border-[#221BE7] bg-[#221BE7]/5' : 'border-[#E5E5E5] bg-white hover:bg-[#F5F5F5]'"
                                    @click="toggleOrderSelection(orden.id)"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="consolidateForm.orden_ids.includes(orden.id)"
                                        class="mt-1 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                        @click.stop="toggleOrderSelection(orden.id)"
                                    />
                                    <div class="flex-1 min-w-0">
                                        <div class="flex items-center justify-between">
                                            <p class="font-mono font-bold text-xs text-[#221BE7]">
                                                #{{ orden.numero_orden }}
                                            </p>
                                            <span class="text-xs font-extrabold text-[#1A1A1A]">
                                                {{ formatGs(orden.total_general) }}
                                            </span>
                                        </div>
                                        <p class="text-[11px] text-[#757575] mt-0.5">
                                            {{ orden.vehiculo ? `🚗 ${orden.vehiculo.patente} (${orden.vehiculo.modelo})` : 'Mostrador' }}
                                            <span
                                                v-if="orden.cliente && orden.cliente_facturacion_id && orden.cliente.id !== orden.cliente_facturacion_id"
                                                class="ml-2 rounded bg-neutral-100 px-1.5 py-0.5 text-[10px] text-[#757575]"
                                            >
                                                Original: {{ orden.cliente.nombre_razon_social }}
                                            </span>
                                        </p>
                                        <div class="mt-1.5 flex flex-wrap gap-1">
                                            <span
                                                v-for="it in orden.items"
                                                :key="it.id"
                                                class="rounded bg-neutral-100 px-1.5 py-0.5 text-[10px] text-[#757575]"
                                            >
                                                {{ it.descripcion_historica }} ({{ it.cantidad }}x &bull; {{ formatGs(it.subtotal_bruto ?? Number(it.precio_final_unitario) * Number(it.cantidad)) }})
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div v-if="availableOrdersForClient.length === 0" class="py-12 text-center text-[#757575]">
                                    El cliente seleccionado no posee órdenes pendientes de facturación en este momento.
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] px-4 py-2.5 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5]"
                            @click="isConsolidateModalOpen = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="consolidateForm.processing || consolidateForm.orden_ids.length === 0"
                            class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-6 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-[#1b15be] disabled:opacity-50 transition"
                        >
                            <AppIcon name="check" class-name="h-4 w-4" />
                            <span>
                                {{ consolidateForm.processing ? 'Emitiendo Factura...' : `Confirmar y Emitir Factura (${formatGs(calculatedTotals.totalFactura)})` }}
                            </span>
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- ======================================================== -->
        <!-- MODAL: ACUMULAR ÓRDENES A CLIENTE (SIN EMITIR AÚN)       -->
        <!-- ======================================================== -->
        <Modal :show="isAccumulateModalOpen" max-width="2xl" @close="isAccumulateModalOpen = false">
            <div class="p-6 space-y-5">
                <div class="flex items-start justify-between border-b border-[#E5E5E5] pb-3">
                    <div>
                        <h2 class="text-base font-extrabold text-[#1A1A1A]">
                            Acumular Factura a un Cliente
                        </h2>
                        <p class="mt-0.5 text-xs text-[#757575]">
                            Las ventas u órdenes seleccionadas quedarán agrupadas para este cliente sin emitir comprobante fiscal todavía.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-xl p-1 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#1A1A1A]"
                        @click="isAccumulateModalOpen = false"
                    >
                        <AppIcon name="x" class-name="h-5 w-5" />
                    </button>
                </div>

                <!-- Resumen de órdenes a acumular -->
                <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3.5 text-xs space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-[#1A1A1A]">
                            {{ ordersInAccumulateModal.length }} {{ ordersInAccumulateModal.length === 1 ? 'operación seleccionada' : 'operaciones seleccionadas' }}
                        </span>
                        <span class="text-sm font-extrabold text-[#221BE7]">
                            {{ formatGs(accumulateModalTotal) }}
                        </span>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <span
                            v-for="ord in ordersInAccumulateModal"
                            :key="ord.id"
                            class="rounded-lg border border-[#E5E5E5] bg-white px-2 py-0.5 font-mono text-[11px] font-bold text-[#1A1A1A]"
                        >
                            #{{ ord.numero_orden }} ({{ formatGs(ord.total_general) }})
                        </span>
                    </div>
                </div>

                <!-- Selector de Cliente con creación rápida -->
                <div class="rounded-xl border border-blue-200 bg-blue-50/50 p-4">
                    <ClientBillingSelector
                        v-model="accumulateForm.cliente_id"
                        :clientes="allBillingClients"
                        label="Seleccioná o creá el cliente para acumular *"
                        @client-created="onClientCreatedInFacturacion"
                    />
                    <p v-if="accumulateForm.errors.cliente_id" class="mt-2 text-xs font-bold text-red-600">
                        {{ accumulateForm.errors.cliente_id }}
                    </p>
                    <p v-if="accumulateForm.errors.orden_ids" class="mt-2 text-xs font-bold text-red-600">
                        {{ accumulateForm.errors.orden_ids }}
                    </p>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-[#E5E5E5] pt-3">
                    <button
                        type="button"
                        class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5]"
                        @click="isAccumulateModalOpen = false"
                    >
                        Cancelar
                    </button>
                    <button
                        type="button"
                        :disabled="accumulateForm.processing || !accumulateForm.cliente_id || accumulateForm.orden_ids.length === 0"
                        class="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-5 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-blue-700 disabled:opacity-50"
                        @click="submitAccumulateToClient"
                    >
                        <AppIcon name="check" class-name="h-4 w-4" />
                        <span>{{ accumulateForm.processing ? 'Acumulando...' : 'Confirmar Acumulación (sin emitir)' }}</span>
                    </button>
                </div>
            </div>
        </Modal>
    </AppLayout>
</template>
