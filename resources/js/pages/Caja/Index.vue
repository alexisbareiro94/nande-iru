<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { cancelSale, destroySaleWithoutTrace } from '@/actions/App/Http/Controllers/CajaController';
import { accumulateToClient } from '@/actions/App/Http/Controllers/FacturacionController';
import { matchesSearch } from '@/lib/utils';
import ClientBillingSelector, { type BillingClientOption } from '../../components/Facturacion/ClientBillingSelector.vue';
import MovementDetailsModal from '../../components/Caja/MovementDetailsModal.vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import { usePermissions } from '../../composables/usePermissions';
import AppLayout from '../../layouts/AppLayout.vue';
import type {
    Caja,
    CatalogoServicio,
    Cliente,
    Cobro,
    MovimientoCaja,
    MovimientoCajaItemResumen,
    Orden,
    Producto,
    ProximaFactura,
    SesionCaja,
    Vehiculo,
} from '../../types';

export interface PostCobroData {
    cobro_id: number;
    numero_recibo: string;
    monto_total: number;
    cliente_id: number;
    cliente_nombre: string;
    cliente_ruc: string;
    orden_ids: number[];
    numero_orden: string;
    ya_facturado?: boolean;
}

const page = usePage();
const { isAdmin } = usePermissions();

const props = defineProps<{
    sesionActiva: SesionCaja | null;
    otraSesionAbierta: SesionCaja | null;
    cajasDisponibles: Caja[];
    ordenesPendientes: Orden[];
    cobrosRecientes: Cobro[];
    movimientosRecientes: MovimientoCaja[];
    historialSesiones: SesionCaja[];
    clientes: Cliente[];
    vehiculos: Vehiculo[];
    servicios: CatalogoServicio[];
    productos: Producto[];
    proximaFactura?: ProximaFactura;
    flash?: {
        success?: string;
        error?: string;
        postCobro?: PostCobroData;
    };
}>();

// --- Formatting Helpers ---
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

// Tabs navigation
const activeTab = ref<'pendientes' | 'recibos' | 'movimientos' | 'historial'>('pendientes');

// Search filter for pending orders
const searchPending = ref('');
const filteredPendingOrders = computed(() => {
    if (!searchPending.value.trim()) {
        return props.ordenesPendientes;
    }
    return props.ordenesPendientes.filter(o =>
        matchesSearch(
            searchPending.value,
            o.numero_orden,
            o.cliente?.nombre_razon_social,
            o.cliente?.ruc_ci,
            o.vehiculo?.patente,
        )
    );
});

// ==========================================
// 1. APERTURA DE CAJA
// ==========================================
const isOpenSessionModalOpen = ref(false);
const openSessionForm = useForm({
    caja_id: props.cajasDisponibles[0]?.id || '',
    monto_apertura_efectivo: 200000,
    observaciones: '',
});

const submitOpenSession = () => {
    openSessionForm.post('/caja/apertura', {
        onSuccess: () => {
            isOpenSessionModalOpen.value = false;
            openSessionForm.reset();
        },
    });
};

// ==========================================
// 2. ARQUEO Y CIERRE DE CAJA
// ==========================================
const isCloseSessionModalOpen = ref(false);
const closeSessionForm = useForm({
    saldo_declarado_cierre: 0,
    observaciones: '',
});

const openCloseModal = () => {
    if (!props.sesionActiva) return;
    closeSessionForm.saldo_declarado_cierre = Number(props.sesionActiva.saldo_esperado_efectivo);
    closeSessionForm.observaciones = '';
    isCloseSessionModalOpen.value = true;
};

const diferenciaArqueoCalculada = computed(() => {
    if (!props.sesionActiva) return 0;
    const esperado = Number(props.sesionActiva.saldo_esperado_efectivo);
    const declarado = Number(closeSessionForm.saldo_declarado_cierre || 0);
    return declarado - esperado;
});

const submitCloseSession = () => {
    if (!props.sesionActiva) return;
    closeSessionForm.post(`/caja/${props.sesionActiva.id}/cierre`, {
        onSuccess: () => {
            isCloseSessionModalOpen.value = false;
        },
    });
};

// ==========================================
// ==========================================
// 3. COBRO DE ÓRDENES Y GESTIÓN DE DESCUENTOS
// ==========================================
const isPaymentModalOpen = ref(false);
const selectedOrderToPay = ref<Orden | null>(null);
const showPaymentDiscountDetails = ref(false);

const isDiscountModalOpen = ref(false);
const discountModalOrder = ref<Orden | null>(null);
const isSavingOrderDiscount = ref(false);

interface OrderDraftItem {
    id: number;
    descripcion: string;
    cantidad: number;
    precio_unitario: number;
    descuento_monto: number;
    tasa_iva: number;
    is_editing_price?: boolean;
    temp_nuevo_precio?: number | '';
}

const orderDraftItems = ref<OrderDraftItem[]>([]);
const orderTotalDiscountInput = ref<number | ''>('');
const isEditingOrderModalTotal = ref(false);
const tempOrderModalTotalInput = ref<number | ''>('');

const startEditOrderDraftItemPrice = (item: OrderDraftItem) => {
    item.temp_nuevo_precio = item.precio_unitario - (item.descuento_monto || 0);
    item.is_editing_price = true;
    nextTick(() => {
        const el = document.getElementById(`order-item-price-input-${item.id}`) as HTMLInputElement | null;
        el?.focus();
        el?.select();
    });
};

const saveOrderDraftItemPrice = (item: OrderDraftItem) => {
    if (item.temp_nuevo_precio !== '' && item.temp_nuevo_precio !== null && !isNaN(Number(item.temp_nuevo_precio))) {
        const val = Number(item.temp_nuevo_precio);
        const nuevoPrecio = Math.max(0, Math.min(item.precio_unitario, val));
        item.descuento_monto = Math.round(item.precio_unitario - nuevoPrecio);
    }
    item.is_editing_price = false;
    onOrderDraftItemDiscountChange();
};

const cancelEditOrderDraftItemPrice = (item: OrderDraftItem) => {
    item.is_editing_price = false;
};

const resetOrderDraftItemPrice = (item: OrderDraftItem) => {
    item.descuento_monto = 0;
    item.is_editing_price = false;
    onOrderDraftItemDiscountChange();
};

const startEditOrderModalTotal = () => {
    tempOrderModalTotalInput.value = modalTotalGeneral.value;
    isEditingOrderModalTotal.value = true;
    nextTick(() => {
        const el = document.getElementById('order-modal-total-input') as HTMLInputElement | null;
        el?.focus();
        el?.select();
    });
};

const saveOrderModalTotal = () => {
    if (tempOrderModalTotalInput.value !== '' && tempOrderModalTotalInput.value !== null && !isNaN(Number(tempOrderModalTotalInput.value))) {
        const nuevoTotal = Math.max(0, Math.min(modalSubtotalBruto.value, Number(tempOrderModalTotalInput.value)));
        const nuevoDescuento = Math.round(modalSubtotalBruto.value - nuevoTotal);
        applyOrderTotalDiscount(nuevoDescuento, false);
    }
    isEditingOrderModalTotal.value = false;
};

const currentOrderToDiscount = computed(() => {
    return selectedOrderToPay.value || discountModalOrder.value;
});

const modalSubtotalBruto = computed(() => {
    return orderDraftItems.value.reduce((acc, it) => acc + (it.cantidad * it.precio_unitario), 0);
});

const modalTotalDescuento = computed(() => {
    return orderDraftItems.value.reduce((acc, it) => acc + (it.cantidad * (it.descuento_monto || 0)), 0);
});

const modalTotalGeneral = computed(() => {
    return Math.max(0, modalSubtotalBruto.value - modalTotalDescuento.value);
});

const modalSaldoPendiente = computed(() => {
    const pagado = Number(currentOrderToDiscount.value?.monto_pagado || 0);
    return Math.max(0, modalTotalGeneral.value - pagado);
});

interface MetodoPagoDraft {
    metodo_pago: 'efectivo' | 'transferencia' | 'pos_debito' | 'pos_credito' | 'qr' | 'cheque';
    monto: number;
    referencia_comprobante: string;
}

const paymentForm = useForm({
    sesion_caja_id: 0,
    cliente_id: 0,
    orden_ids: [] as number[],
    metodos_pago: [] as MetodoPagoDraft[],
    observaciones: '',
    descuento: null as any,
});

const syncPaymentMethodsWithSaldo = () => {
    if (paymentForm.metodos_pago.length === 1 && selectedOrderToPay.value) {
        paymentForm.metodos_pago[0].monto = modalSaldoPendiente.value;
    }
};

const applyOrderTotalDiscount = (amountOrPercent: number, isPercent = false) => {
    const G = modalSubtotalBruto.value;
    if (G <= 0) return;

    let totalDesc = 0;
    if (isPercent) {
        totalDesc = Math.round(G * (amountOrPercent / 100));
    } else {
        totalDesc = Math.min(G, Math.max(0, amountOrPercent));
    }

    let accumulated = 0;
    const len = orderDraftItems.value.length;
    orderDraftItems.value.forEach((it, idx) => {
        const itemBruto = it.cantidad * it.precio_unitario;
        let itemDesc = 0;
        if (idx === len - 1) {
            itemDesc = Math.max(0, totalDesc - accumulated);
        } else {
            const weight = G > 0 ? (itemBruto / G) : 0;
            itemDesc = Math.round(totalDesc * weight);
            accumulated += itemDesc;
        }
        it.descuento_monto = it.cantidad > 0 ? Math.min(it.precio_unitario, Math.round(itemDesc / it.cantidad)) : 0;
    });

    orderTotalDiscountInput.value = modalTotalDescuento.value > 0 ? modalTotalDescuento.value : '';
    syncPaymentMethodsWithSaldo();
};

const onOrderDraftItemDiscountChange = () => {
    orderTotalDiscountInput.value = modalTotalDescuento.value > 0 ? modalTotalDescuento.value : '';
    syncPaymentMethodsWithSaldo();
};

const initOrderDraftItems = (order: Orden) => {
    orderDraftItems.value = (order.items || []).map(it => {
        const cant = Number(it.cantidad || 1);
        const precioBase = Number(it.precio_unitario_con_iva || (Number(it.precio_final_unitario || 0) + Number(it.descuento_monto || 0)));
        const descUnit = Number(it.descuento_monto || 0);
        return {
            id: it.id,
            descripcion: it.descripcion_historica,
            cantidad: cant,
            precio_unitario: precioBase,
            descuento_monto: descUnit,
            tasa_iva: Number(it.tasa_iva || 10),
        };
    });
    orderTotalDiscountInput.value = modalTotalDescuento.value > 0 ? modalTotalDescuento.value : '';
};

const openDiscountModal = (order: Orden) => {
    discountModalOrder.value = order;
    initOrderDraftItems(order);
    isDiscountModalOpen.value = true;
};

const openPaymentModal = (order: Orden) => {
    selectedOrderToPay.value = order;
    initOrderDraftItems(order);

    paymentForm.clearErrors();
    paymentForm.sesion_caja_id = props.sesionActiva?.id || 0;
    paymentForm.cliente_id = order.cliente_id || 0;
    paymentForm.orden_ids = [order.id];
    paymentForm.observaciones = '';
    paymentForm.descuento = null;

    // Inicializar con efectivo por el total pendiente con los descuentos ya calculados
    paymentForm.metodos_pago = [
        {
            metodo_pago: 'efectivo',
            monto: modalSaldoPendiente.value,
            referencia_comprobante: '',
        },
    ];
    showPaymentDiscountDetails.value = modalTotalDescuento.value > 0;
    isPaymentModalOpen.value = true;
};

const saveStandaloneOrderDiscount = (thenPay = false) => {
    const order = currentOrderToDiscount.value;
    if (!order) return;

    isSavingOrderDiscount.value = true;
    router.post(`/caja/ordenes/${order.id}/descuento`, {
        tipo_descuento: 'items',
        items: orderDraftItems.value.map(it => ({
            id: it.id,
            descuento_monto: it.descuento_monto || 0,
        })),
    }, {
        preserveScroll: true,
        onSuccess: () => {
            isSavingOrderDiscount.value = false;
            isDiscountModalOpen.value = false;
            if (thenPay) {
                const refreshedOrder = props.ordenesPendientes.find(o => o.id === order.id) || order;
                openPaymentModal(refreshedOrder);
            }
        },
        onError: () => {
            isSavingOrderDiscount.value = false;
        },
    });
};

const addPaymentMethodRow = () => {
    paymentForm.metodos_pago.push({
        metodo_pago: 'transferencia',
        monto: 0,
        referencia_comprobante: '',
    });
};

const removePaymentMethodRow = (index: number) => {
    if (paymentForm.metodos_pago.length <= 1) return;
    paymentForm.metodos_pago.splice(index, 1);
};

const totalAbonadoEnFormulario = computed(() => {
    return paymentForm.metodos_pago.reduce((acc, m) => acc + Number(m.monto || 0), 0);
});

const diferenciaCobro = computed(() => {
    if (!selectedOrderToPay.value) return 0;
    const pendiente = modalSaldoPendiente.value;
    return totalAbonadoEnFormulario.value - pendiente;
});

// ==========================================
// RESUMEN POST-COBRO (FACTURAR / ACUMULAR / NO FACTURAR)
// ==========================================
const isPostCobroModalOpen = ref(false);
const postCobroInfo = ref<PostCobroData | null>(null);
const postCobroActionChoice = ref<'facturar' | 'acumular' | 'nada'>('facturar');

const postCobroInvoiceForm = useForm({
    cliente_id: 0,
    orden_ids: [] as number[],
    timbrado: '',
    establecimiento: '001',
    punto_expedicion: '001',
    numero_factura: '',
    razon_social_impresa: '',
    ruc_ci_impreso: '',
    condicion_venta: 'contado',
});

const postCobroAccumulateForm = useForm({
    cliente_id: null as number | null,
    orden_ids: [] as number[],
});

const postCobroCreatedClients = ref<BillingClientOption[]>([]);

const availableBillingClients = computed<BillingClientOption[]>(() => {
    const byId = new Map<number, BillingClientOption>();
    for (const c of props.clientes) {
        byId.set(c.id, {
            id: c.id,
            nombre_razon_social: c.nombre_razon_social,
            ruc_ci: c.ruc_ci,
            telefono: c.telefono,
        });
    }
    for (const c of postCobroCreatedClients.value) {
        byId.set(c.id, c);
    }
    return Array.from(byId.values());
});

const onPostCobroClientCreated = (cliente: BillingClientOption) => {
    postCobroCreatedClients.value.push(cliente);
};

const postCobroNumeroFacturaVisual = computed(() => {
    const est = String(postCobroInvoiceForm.establecimiento || '001').padStart(3, '0');
    const pto = String(postCobroInvoiceForm.punto_expedicion || '001').padStart(3, '0');
    const num = String(postCobroInvoiceForm.numero_factura || '0000001').padStart(7, '0');
    return `${est}-${pto}-${num}`;
});

const setupPostCobroModal = (data: PostCobroData) => {
    postCobroInfo.value = data;
    postCobroActionChoice.value = data.ya_facturado ? 'nada' : 'facturar';

    const pf = props.proximaFactura;
    postCobroInvoiceForm.cliente_id = data.cliente_id;
    postCobroInvoiceForm.orden_ids = data.orden_ids || [];
    postCobroInvoiceForm.timbrado = pf?.timbrado || '12345678';
    postCobroInvoiceForm.establecimiento = pf?.establecimiento || '001';
    postCobroInvoiceForm.punto_expedicion = pf?.punto_expedicion || '001';
    postCobroInvoiceForm.numero_factura = pf?.numero_factura || '0000001';
    postCobroInvoiceForm.razon_social_impresa = data.cliente_nombre || '';
    postCobroInvoiceForm.ruc_ci_impreso = data.cliente_ruc || '44444401-7';
    postCobroInvoiceForm.condicion_venta = 'contado';

    const esConsumidorFinal = !data.cliente_id || data.cliente_ruc === '44444401-7';
    postCobroAccumulateForm.clearErrors();
    postCobroAccumulateForm.cliente_id = esConsumidorFinal ? null : data.cliente_id;
    postCobroAccumulateForm.orden_ids = data.orden_ids || [];

    isPostCobroModalOpen.value = true;
};

// Escucha reactiva por si la sesión flash trae datos de postCobro
watch(
    () => (page.props as any).flash?.postCobro || props.flash?.postCobro,
    (newVal: PostCobroData | undefined) => {
        if (newVal) {
            setupPostCobroModal(newVal);
        }
    },
    { immediate: true, deep: true }
);

const submitPayment = () => {
    paymentForm.descuento = {
        tipo_descuento: 'items',
        items: orderDraftItems.value.map(it => ({
            id: it.id,
            descuento_monto: it.descuento_monto || 0,
        })),
    };

    const payloadClienteId = selectedOrderToPay.value?.cliente_id || null;
    paymentForm.transform(data => ({
        ...data,
        cliente_id: payloadClienteId,
    })).post('/caja/cobros', {
        onSuccess: (pageResp: any) => {
            isPaymentModalOpen.value = false;
            selectedOrderToPay.value = null;
            const postCobro = pageResp.props?.flash?.postCobro || (page.props as any).flash?.postCobro;
            if (postCobro) {
                setupPostCobroModal(postCobro);
            }
        },
    });
};

const submitPostCobroFactura = () => {
    if (!postCobroInvoiceForm.numero_factura.trim()) {
        alert('Debe ingresar el número de factura preimpresa.');
        return;
    }
    postCobroInvoiceForm.post('/facturas/consolidar', {
        onSuccess: () => {
            isPostCobroModalOpen.value = false;
            postCobroInfo.value = null;
        },
    });
};

const confirmPostCobroAcumulado = () => {
    if (!postCobroAccumulateForm.cliente_id) {
        postCobroAccumulateForm.setError('cliente_id', 'Debe seleccionar o crear un cliente para acumular la factura.');
        return;
    }

    postCobroAccumulateForm.post(accumulateToClient.url(), {
        preserveScroll: true,
        onSuccess: () => {
            isPostCobroModalOpen.value = false;
            postCobroInfo.value = null;
        },
    });
};

const closePostCobroModal = () => {
    isPostCobroModalOpen.value = false;
    postCobroInfo.value = null;
};

const printReceipt = (cobroId: number) => {
    window.open(`/caja/cobros/${cobroId}/recibo`, '_blank');
};

// ==========================================
// 4. PASE A CUENTA CORRIENTE
// ==========================================
const accumulateOrder = (order: Orden) => {
    if (!confirm(`¿Confirma devengar la orden #${order.numero_orden} (${formatGs(order.saldo_pendiente)}) a la cuenta corriente del cliente "${order.cliente?.nombre_razon_social}"?`)) {
        return;
    }
    router.post(`/caja/ordenes/${order.id}/acumular`, {}, {
        preserveScroll: true,
    });
};

// ==========================================
// 5. MOVIMIENTO MANUAL (INGRESO / EGRESO)
// ==========================================
const isManualMovementModalOpen = ref(false);
const manualMovementForm = useForm({
    sesion_caja_id: 0,
    tipo: 'egreso' as 'ingreso' | 'egreso',
    categoria_movimiento: 'gasto_menor',
    monto: 0,
    concepto: '',
    metodo_pago: 'efectivo',
});

const openManualMovementModal = (tipo: 'ingreso' | 'egreso') => {
    manualMovementForm.sesion_caja_id = props.sesionActiva?.id || 0;
    manualMovementForm.tipo = tipo;
    manualMovementForm.categoria_movimiento = tipo === 'egreso' ? 'gasto_menor' : 'aporte_caja';
    manualMovementForm.monto = 0;
    manualMovementForm.concepto = '';
    manualMovementForm.metodo_pago = 'efectivo';
    isManualMovementModalOpen.value = true;
};

const submitManualMovement = () => {
    manualMovementForm.post('/caja/movimientos', {
        onSuccess: () => {
            isManualMovementModalOpen.value = false;
            manualMovementForm.reset();
        },
    });
};

// ==========================================
// ==========================================
// 6. SERVICIO RÁPIDO / VENTA DE MOSTRADOR (TERMINAL POS)
// ==========================================
const isQuickServiceModalOpen = ref(false);

interface QuickItemDraft {
    tipo_item: 'servicio' | 'producto';
    id: string;
    cantidad: number;
    precio: number;
    descuento_monto: number;
    nombre: string;
    subtitulo?: string;
    codigo?: string;
    stock_actual?: number;
    is_editing_price?: boolean;
    temp_nuevo_precio?: number | '';
}

const quickServiceForm = useForm({
    cliente_id: '' as string | number,
    vehiculo_id: '' as string | number,
    observaciones: '',
    items: [] as any[],
    descuento_total: 0 as number,
    sesion_caja_id: props.sesionActiva?.id || 0,
    tipo_facturacion: 'no_facturar' as 'facturar_ahora' | 'no_facturar' | 'acumular',
    factura_timbrado: '',
    factura_establecimiento: '001',
    factura_punto_expedicion: '001',
    factura_numero: '',
    factura_razon_social: 'Consumidor Final',
    factura_ruc_ci: '44444401-7',
    metodos_pago: [] as any[],
});

const quickProximoNumeroFacturaVisual = computed(() => {
    const est = String(quickServiceForm.factura_establecimiento || '001').padStart(3, '0');
    const pto = String(quickServiceForm.factura_punto_expedicion || '001').padStart(3, '0');
    const num = String(quickServiceForm.factura_numero || '0000001').padStart(7, '0');
    return `${est}-${pto}-${num}`;
});

const quickCobrarAhora = ref(true);
const quickMetodoPago = ref<'efectivo' | 'pos_debito' | 'pos_credito' | 'transferencia' | 'qr'>('efectivo');
const quickDraftItems = ref<QuickItemDraft[]>([]);

// Catálogo y Buscador Izquierdo
const catalogSearch = ref('');
const catalogFilter = ref<'todos' | 'servicios' | 'productos'>('todos');

interface CatalogItemUnified {
    tipo: 'servicio' | 'producto';
    id: number;
    nombre: string;
    codigo: string;
    subtitulo: string;
    precio: number;
    stock?: number;
}

const catalogItems = computed<CatalogItemUnified[]>(() => {
    const list: CatalogItemUnified[] = [];

    for (const s of props.servicios) {
        list.push({
            tipo: 'servicio',
            id: s.id,
            nombre: s.nombre,
            codigo: s.codigo || '',
            subtitulo: s.categoria?.nombre || 'Servicio de Taller',
            precio: Number(s.precio_base || 0),
        });
    }

    for (const p of props.productos) {
        const brand = p.marca?.nombre || '';
        const size = p.medida_cubierta || '';
        const category = p.categoria?.nombre || '';
        const parts = [brand, size, category].filter(Boolean);
        list.push({
            tipo: 'producto',
            id: p.id,
            nombre: p.nombre,
            codigo: p.codigo_sku || '',
            subtitulo: parts.join(' · ') || 'Producto de Almacén',
            precio: Number(p.precio_venta_sugerido || 0),
            stock: Number(p.stock_actual || 0),
        });
    }

    return list;
});

const filteredCatalog = computed(() => {
    let items = catalogItems.value;

    if (catalogFilter.value === 'servicios') {
        items = items.filter(it => it.tipo === 'servicio');
    } else if (catalogFilter.value === 'productos') {
        items = items.filter(it => it.tipo === 'producto');
    }

    if (!catalogSearch.value.trim()) {
        return items;
    }

    return items.filter(it => matchesSearch(catalogSearch.value, it.nombre, it.codigo, it.subtitulo));
});

const getDraftItemQty = (tipo: 'servicio' | 'producto', id: number) => {
    const found = quickDraftItems.value.find(it => it.tipo_item === tipo && it.id === String(id));
    return found ? found.cantidad : 0;
};

const addItemToDraft = (item: CatalogItemUnified) => {
    const existing = quickDraftItems.value.find(it => it.tipo_item === item.tipo && it.id === String(item.id));
    if (existing) {
        if (item.tipo === 'producto' && item.stock !== undefined && existing.cantidad >= item.stock) {
            alert(`Stock máximo disponible alcanzado (${item.stock} unids).`);
            return;
        }
        existing.cantidad += 1;
    } else {
        quickDraftItems.value.push({
            tipo_item: item.tipo,
            id: String(item.id),
            cantidad: 1,
            precio: item.precio,
            descuento_monto: 0,
            nombre: item.nombre,
            subtitulo: item.subtitulo,
            codigo: item.codigo,
            stock_actual: item.stock,
        });
    }
};

const updateDraftQty = (index: number, delta: number) => {
    const item = quickDraftItems.value[index];
    if (!item) return;

    const newQty = item.cantidad + delta;
    if (newQty <= 0) {
        removeQuickDraftItem(index);
        return;
    }

    if (item.tipo_item === 'producto' && item.stock_actual !== undefined && newQty > item.stock_actual) {
        alert(`Stock máximo disponible alcanzado (${item.stock_actual} unids).`);
        return;
    }

    item.cantidad = newQty;
};

const removeQuickDraftItem = (index: number) => {
    quickDraftItems.value.splice(index, 1);
};

const quickSubtotalBruto = computed(() => {
    return quickDraftItems.value.reduce((acc, it) => acc + (it.cantidad * it.precio), 0);
});

const quickTotalDescuento = computed(() => {
    return quickDraftItems.value.reduce((acc, it) => acc + (it.cantidad * (it.descuento_monto || 0)), 0);
});

const quickTotalDraft = computed(() => {
    return Math.max(0, quickSubtotalBruto.value - quickTotalDescuento.value);
});

const quickTotalDiscountInput = ref<number | ''>('');

const applyQuickTotalDiscount = (amountOrPercent: number, isPercent = false) => {
    const G = quickSubtotalBruto.value;
    if (G <= 0) return;

    let totalDesc = 0;
    if (isPercent) {
        totalDesc = Math.round(G * (amountOrPercent / 100));
    } else {
        totalDesc = Math.min(G, Math.max(0, amountOrPercent));
    }

    let accumulated = 0;
    const len = quickDraftItems.value.length;
    quickDraftItems.value.forEach((it, idx) => {
        const itemBruto = it.cantidad * it.precio;
        let itemDesc = 0;
        if (idx === len - 1) {
            itemDesc = Math.max(0, totalDesc - accumulated);
        } else {
            const weight = G > 0 ? (itemBruto / G) : 0;
            itemDesc = Math.round(totalDesc * weight);
            accumulated += itemDesc;
        }
        it.descuento_monto = it.cantidad > 0 ? Math.min(it.precio, Math.round(itemDesc / it.cantidad)) : 0;
    });

    quickTotalDiscountInput.value = quickTotalDescuento.value > 0 ? quickTotalDescuento.value : '';
};

const onQuickItemDiscountChange = () => {
    quickTotalDiscountInput.value = quickTotalDescuento.value > 0 ? quickTotalDescuento.value : '';
};

const isEditingQuickTotal = ref(false);
const tempQuickTotalInput = ref<number | ''>('');

const startEditQuickItemPrice = (item: QuickItemDraft) => {
    item.temp_nuevo_precio = item.precio - (item.descuento_monto || 0);
    item.is_editing_price = true;
    nextTick(() => {
        const el = document.getElementById(`quick-price-input-${item.tipo_item}-${item.id}`) as HTMLInputElement | null;
        el?.focus();
        el?.select();
    });
};

const saveQuickItemPrice = (item: QuickItemDraft) => {
    if (item.temp_nuevo_precio !== '' && item.temp_nuevo_precio !== null && !isNaN(Number(item.temp_nuevo_precio))) {
        const val = Number(item.temp_nuevo_precio);
        const nuevoPrecio = Math.max(0, Math.min(item.precio, val));
        item.descuento_monto = Math.round(item.precio - nuevoPrecio);
    }
    item.is_editing_price = false;
    onQuickItemDiscountChange();
};

const cancelEditQuickItemPrice = (item: QuickItemDraft) => {
    item.is_editing_price = false;
};

const resetQuickItemPrice = (item: QuickItemDraft) => {
    item.descuento_monto = 0;
    item.is_editing_price = false;
    onQuickItemDiscountChange();
};

const startEditQuickTotal = () => {
    tempQuickTotalInput.value = quickTotalDraft.value;
    isEditingQuickTotal.value = true;
    nextTick(() => {
        const el = document.getElementById('quick-total-input') as HTMLInputElement | null;
        el?.focus();
        el?.select();
    });
};

const saveQuickTotal = () => {
    if (tempQuickTotalInput.value !== '' && tempQuickTotalInput.value !== null && !isNaN(Number(tempQuickTotalInput.value))) {
        const nuevoTotal = Math.max(0, Math.min(quickSubtotalBruto.value, Number(tempQuickTotalInput.value)));
        const nuevoDescuento = Math.round(quickSubtotalBruto.value - nuevoTotal);
        applyQuickTotalDiscount(nuevoDescuento, false);
    }
    isEditingQuickTotal.value = false;
};

// Búsqueda y Selección de Cliente (Columna Derecha Arriba)
const clientSearchQuery = ref('');
const showClientDropdown = ref(false);
const selectedClient = ref<Cliente | null>(null);
const isWalkIn = ref(true); // default Consumidor Final

const filteredClientOptions = computed(() => {
    if (!clientSearchQuery.value.trim()) return [];
    return props.clientes
        .filter(c => matchesSearch(clientSearchQuery.value, c.nombre_razon_social, c.ruc_ci, c.telefono))
        .slice(0, 6);
});

const selectClient = (c: Cliente | null) => {
    if (c === null) {
        selectedClient.value = null;
        isWalkIn.value = true;
        quickServiceForm.cliente_id = '';
        quickServiceForm.factura_razon_social = 'Consumidor Final';
        quickServiceForm.factura_ruc_ci = '44444401-7';
        selectedVehicle.value = null;
        quickServiceForm.vehiculo_id = '';
        if (quickServiceForm.tipo_facturacion === 'acumular') {
            quickServiceForm.tipo_facturacion = 'no_facturar';
        }
    } else {
        selectedClient.value = c;
        isWalkIn.value = false;
        quickServiceForm.cliente_id = c.id;
        quickServiceForm.factura_razon_social = c.nombre_razon_social;
        quickServiceForm.factura_ruc_ci = c.ruc_ci || '44444401-7';
        const clientVehicles = props.vehiculos.filter(v => v.cliente_id === c.id);
        if (clientVehicles.length === 1) {
            selectVehicle(clientVehicles[0]);
        } else {
            selectedVehicle.value = null;
            quickServiceForm.vehiculo_id = '';
        }
    }
    clientSearchQuery.value = '';
    showClientDropdown.value = false;
};

const registerClientUrl = computed(() => {
    const q = clientSearchQuery.value.trim();
    if (!q) {
        return '/clientes?crear=1';
    }
    return `/clientes?crear=1&busqueda=${encodeURIComponent(q)}`;
});

const goToRegisterClient = () => {
    window.open(registerClientUrl.value, '_blank');
};

const isRefreshingClients = ref(false);
const refreshClients = () => {
    isRefreshingClients.value = true;
    router.reload({
        only: ['clientes', 'vehiculos'],
        onFinish: () => {
            isRefreshingClients.value = false;
        },
    });
};

onMounted(() => {
    const handleFocus = () => {
        if (isQuickServiceModalOpen.value) {
            router.reload({ only: ['clientes', 'vehiculos'] });
        }
    };
    window.addEventListener('focus', handleFocus);
    onUnmounted(() => {
        window.removeEventListener('focus', handleFocus);
    });
});

// Vehículo (Opcional)
const vehicleSearchQuery = ref('');
const showVehicleDropdown = ref(false);
const selectedVehicle = ref<Vehiculo | null>(null);

const clientVehicles = computed(() => {
    if (selectedClient.value) {
        return props.vehiculos.filter(v => v.cliente_id === selectedClient.value!.id);
    }
    return [];
});

const filteredVehicleOptions = computed(() => {
    if (!vehicleSearchQuery.value.trim()) return [];
    return props.vehiculos
        .filter(v => matchesSearch(vehicleSearchQuery.value, v.patente, v.modelo))
        .slice(0, 5);
});

const selectVehicle = (v: Vehiculo | null) => {
    if (v === null) {
        selectedVehicle.value = null;
        quickServiceForm.vehiculo_id = '';
    } else {
        selectedVehicle.value = v;
        quickServiceForm.vehiculo_id = v.id;
    }
    vehicleSearchQuery.value = '';
    showVehicleDropdown.value = false;
};

const onClientBlur = () => {
    setTimeout(() => {
        showClientDropdown.value = false;
    }, 250);
};

const onVehicleBlur = () => {
    setTimeout(() => {
        showVehicleDropdown.value = false;
    }, 250);
};

const openQuickServiceModal = () => {
    quickDraftItems.value = [];
    quickServiceForm.reset();
    quickServiceForm.sesion_caja_id = props.sesionActiva?.id || 0;
    quickCobrarAhora.value = Boolean(props.sesionActiva);
    quickMetodoPago.value = 'efectivo';
    quickServiceForm.tipo_facturacion = 'no_facturar';

    const pf = props.proximaFactura;
    quickServiceForm.factura_timbrado = pf?.timbrado || '12345678';
    quickServiceForm.factura_establecimiento = pf?.establecimiento || '001';
    quickServiceForm.factura_punto_expedicion = pf?.punto_expedicion || '001';
    quickServiceForm.factura_numero = pf?.numero_factura || '0000001';
    quickServiceForm.factura_razon_social = 'Consumidor Final';
    quickServiceForm.factura_ruc_ci = '44444401-7';

    catalogSearch.value = '';
    catalogFilter.value = 'todos';
    clientSearchQuery.value = '';
    selectedClient.value = null;
    isWalkIn.value = true;
    selectedVehicle.value = null;
    vehicleSearchQuery.value = '';
    quickTotalDiscountInput.value = '';
    isQuickServiceModalOpen.value = true;
};

const submitQuickService = () => {
    if (quickDraftItems.value.length === 0) {
        alert('Debe cargar al menos un servicio o producto.');
        return;
    }

    quickServiceForm.items = quickDraftItems.value.map(it => ({
        tipo_item: it.tipo_item,
        producto_id: it.tipo_item === 'producto' ? Number(it.id) : null,
        catalogo_servicio_id: it.tipo_item === 'servicio' ? Number(it.id) : null,
        cantidad: it.cantidad,
        precio_unitario_con_iva: it.precio,
        descuento_monto: it.descuento_monto || 0,
    }));
    quickServiceForm.descuento_total = quickTotalDescuento.value;

    if (quickCobrarAhora.value && props.sesionActiva) {
        quickServiceForm.sesion_caja_id = props.sesionActiva.id;
        if (quickServiceForm.tipo_facturacion === 'acumular') {
            quickServiceForm.metodos_pago = [];
        } else {
            quickServiceForm.metodos_pago = [
                {
                    metodo_pago: quickMetodoPago.value,
                    monto: quickTotalDraft.value,
                },
            ];
        }
    } else {
        quickServiceForm.metodos_pago = [];
        quickServiceForm.tipo_facturacion = 'no_facturar';
    }

    quickServiceForm.post('/caja/servicios-rapidos', {
        onSuccess: (pageResp: any) => {
            isQuickServiceModalOpen.value = false;
            quickDraftItems.value = [];
            quickTotalDiscountInput.value = '';
            const postCobro = pageResp.props?.flash?.postCobro || (page.props as any).flash?.postCobro;
            if (postCobro) {
                setupPostCobroModal(postCobro);
            }
        },
    });
};

// ==========================================
// 7. ANULAR VENTA (DEVOLUCIÓN EN CAJA) Y BORRADO SIN RASTRO
// ==========================================
const metodoPagoLabel = (metodo: string | null | undefined): string => {
    switch (metodo) {
        case 'efectivo':
            return 'Efectivo';
        case 'transferencia':
            return 'Transferencia Bancaria';
        case 'pos_debito':
            return 'POS Débito';
        case 'pos_credito':
            return 'POS Crédito';
        case 'qr':
            return 'Pago QR';
        case 'cheque':
            return 'Cheque';
        case 'mixto':
            return 'Mixto';
        default:
            return metodo ? metodo.replace(/_/g, ' ') : '-';
    }
};

const searchCobros = ref('');
const soloSesionActualCobros = ref(Boolean(props.sesionActiva));

const filteredCobros = computed(() => {
    let lista = props.cobrosRecientes;

    if (soloSesionActualCobros.value && props.sesionActiva) {
        lista = lista.filter(c => Number(c.sesion_caja_id) === Number(props.sesionActiva!.id));
    }

    if (!searchCobros.value.trim()) {
        return lista;
    }

    return lista.filter(c => {
        const ordenes = (c.imputaciones || []).map(i => i.orden?.numero_orden || '').join(' ');
        return matchesSearch(
            searchCobros.value,
            c.numero_recibo,
            c.cliente?.nombre_razon_social,
            c.cliente?.ruc_ci,
            ordenes,
        );
    });
});

const isCancelSaleModalOpen = ref(false);
const selectedCobroForCancel = ref<Cobro | null>(null);
const cancelSaleForm = useForm({
    sesion_caja_id: props.sesionActiva?.id || 0,
    metodo_devolucion: 'efectivo' as 'efectivo' | 'transferencia' | 'pos_debito' | 'pos_credito' | 'qr' | 'cheque',
    referencia_devolucion: '',
    motivo: '',
    devolver_stock: true,
});

const devolucionMetodos = [
    { value: 'efectivo', label: 'Efectivo (Gaveta)', desc: 'Descuenta del efectivo físico en caja' },
    { value: 'transferencia', label: 'Transferencia Bancaria', desc: 'Registra salida bancaria sin tocar gaveta' },
    { value: 'qr', label: 'Pago QR', desc: 'Devolución vía billetera/QR' },
    { value: 'pos_debito', label: 'POS Débito', desc: 'Reverso o devolución a tarjeta débito' },
    { value: 'pos_credito', label: 'POS Crédito', desc: 'Reverso o devolución a tarjeta crédito' },
    { value: 'cheque', label: 'Cheque', desc: 'Devolución con cheque emitido' },
] as const;

const openCancelSaleModal = (cobro: Cobro) => {
    if (!props.sesionActiva) {
        alert('Debe tener una sesión de caja abierta para registrar una devolución.');
        return;
    }
    selectedCobroForCancel.value = cobro;
    cancelSaleForm.reset();
    cancelSaleForm.clearErrors();
    cancelSaleForm.sesion_caja_id = props.sesionActiva.id;

    // Preseleccionar el método principal original si fue único y no mixto
    const primerMetodo = cobro.metodos && cobro.metodos.length === 1 ? cobro.metodos[0].metodo_pago : 'efectivo';
    cancelSaleForm.metodo_devolucion = (
        ['efectivo', 'transferencia', 'pos_debito', 'pos_credito', 'qr', 'cheque'].includes(primerMetodo)
            ? primerMetodo
            : 'efectivo'
    ) as typeof cancelSaleForm.metodo_devolucion;
    cancelSaleForm.referencia_devolucion = '';
    cancelSaleForm.motivo = '';
    cancelSaleForm.devolver_stock = true;
    isCancelSaleModalOpen.value = true;
};

const efectivoInsuficienteDevolucion = computed(() => {
    if (!selectedCobroForCancel.value || !props.sesionActiva || cancelSaleForm.metodo_devolucion !== 'efectivo') {
        return false;
    }
    return Number(selectedCobroForCancel.value.monto_total_cobrado) > Number(props.sesionActiva.saldo_esperado_efectivo);
});

const submitCancelSale = () => {
    if (!selectedCobroForCancel.value || !props.sesionActiva) return;
    cancelSaleForm.sesion_caja_id = props.sesionActiva.id;
    cancelSaleForm.post(cancelSale.url(selectedCobroForCancel.value.id), {
        preserveScroll: true,
        onSuccess: (pageResp: any) => {
            const err = pageResp?.props?.flash?.error;
            if (!err) {
                isCancelSaleModalOpen.value = false;
                selectedCobroForCancel.value = null;
                cancelSaleForm.reset();
            }
        },
    });
};

const isDeleteSaleModalOpen = ref(false);
const selectedCobroForDelete = ref<Cobro | null>(null);
const isDeletingSale = ref(false);

const openDeleteSaleModal = (cobro: Cobro) => {
    if (!isAdmin.value) return;
    selectedCobroForDelete.value = cobro;
    isDeleteSaleModalOpen.value = true;
};

const submitDeleteSaleWithoutTrace = () => {
    if (!selectedCobroForDelete.value || !isAdmin.value || isDeletingSale.value) return;
    isDeletingSale.value = true;
    router.delete(destroySaleWithoutTrace.url(selectedCobroForDelete.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            isDeleteSaleModalOpen.value = false;
            selectedCobroForDelete.value = null;
        },
        onFinish: () => {
            isDeletingSale.value = false;
        },
    });
};

// =========================================================
// MOVIMIENTOS DE CAJA: FILTROS, HOVER DE ÍTEMS Y DETALLES
// =========================================================
const searchMovimientos = ref('');
const soloSesionActualMovimientos = ref(Boolean(props.sesionActiva));
const selectedSesionFiltroId = ref<number | null>(null);

const selectedSesionFiltroInfo = computed(() => {
    if (selectedSesionFiltroId.value === null) return null;
    return props.historialSesiones.find(s => Number(s.id) === Number(selectedSesionFiltroId.value)) || null;
});

const filteredMovimientos = computed(() => {
    let lista = props.movimientosRecientes;

    if (selectedSesionFiltroId.value !== null) {
        lista = lista.filter(m => Number(m.sesion_caja_id) === Number(selectedSesionFiltroId.value));
    } else if (soloSesionActualMovimientos.value && props.sesionActiva) {
        lista = lista.filter(m => Number(m.sesion_caja_id) === Number(props.sesionActiva!.id));
    }

    if (!searchMovimientos.value.trim()) {
        return lista;
    }

    return lista.filter(m => {
        const itemsText = (m.cobro_referencia?.items || []).map(i => i.descripcion).join(' ');
        const ordenesText = (m.cobro_referencia?.numeros_orden || []).join(' ');
        return matchesSearch(
            searchMovimientos.value,
            m.concepto,
            m.categoria_movimiento.replace(/_/g, ' '),
            m.cobro_referencia?.numero_recibo,
            m.cobro_referencia?.cliente_nombre,
            ordenesText,
            itemsText,
        );
    });
});

const formatItemsSummary = (items: MovimientoCajaItemResumen[] | undefined): string => {
    if (!items || items.length === 0) return '';
    const preview = items
        .slice(0, 2)
        .map(item => `${Number(item.cantidad)}x ${item.descripcion}`)
        .join(', ');
    if (items.length > 2) {
        return `${preview} (+${items.length - 2} más)`;
    }
    return preview;
};

const activeHoverPopover = ref<{
    movId: number;
    recibo: string;
    items: MovimientoCajaItemResumen[];
    top: number;
    left: number;
} | null>(null);

const showItemsPopover = (event: MouseEvent, mov: MovimientoCaja) => {
    const items = mov.cobro_referencia?.items;
    if (!items || items.length === 0) return;

    const target = event.currentTarget as HTMLElement | null;
    if (!target) return;

    const rect = target.getBoundingClientRect();
    const estimatedHeight = Math.min(260, 56 + items.length * 32);
    const spaceBelow = window.innerHeight - rect.bottom;
    const top = spaceBelow >= estimatedHeight + 12 ? rect.bottom + 6 : Math.max(12, rect.top - estimatedHeight - 6);
    const left = Math.min(Math.max(12, rect.left), Math.max(12, window.innerWidth - 360));

    activeHoverPopover.value = {
        movId: mov.id,
        recibo: mov.cobro_referencia?.numero_recibo || '',
        items,
        top,
        left,
    };
};

const hideItemsPopover = () => {
    activeHoverPopover.value = null;
};

const toggleItemsPopover = (event: MouseEvent, mov: MovimientoCaja) => {
    if (activeHoverPopover.value?.movId === mov.id) {
        hideItemsPopover();
        return;
    }
    showItemsPopover(event, mov);
};

const isDetailsModalOpen = ref(false);
const selectedMovimientoForDetails = ref<MovimientoCaja | null>(null);
const selectedCobroForDetails = ref<Cobro | null>(null);

const openMovementDetailsModal = (mov: MovimientoCaja) => {
    hideItemsPopover();
    selectedMovimientoForDetails.value = mov;
    selectedCobroForDetails.value = null;
    isDetailsModalOpen.value = true;
};

const openCobroDetailsModal = (cobro: Cobro) => {
    hideItemsPopover();
    selectedCobroForDetails.value = cobro;
    selectedMovimientoForDetails.value = null;
    isDetailsModalOpen.value = true;
};

const closeDetailsModal = () => {
    isDetailsModalOpen.value = false;
    selectedMovimientoForDetails.value = null;
    selectedCobroForDetails.value = null;
};

const verMovimientosDeSesion = (sesionId: number) => {
    selectedSesionFiltroId.value = sesionId;
    soloSesionActualMovimientos.value = false;
    activeTab.value = 'movimientos';
};
</script>

<template>
    <AppLayout title="Módulo de Caja y Tesorería">
        <Head title="Caja y Cobranzas" />

        <div class="space-y-6">
            <!-- Header Card & Quick Terminal Overview -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm">
                <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div>
                        <div class="flex items-center gap-3">
                            <h1 class="text-xl font-bold tracking-tight text-[#1A1A1A]">
                                Terminal de Caja y Cobranzas
                            </h1>
                            <span
                                v-if="sesionActiva"
                                class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800"
                            >
                                <span class="h-2 w-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                Sesión Abierta ({{ sesionActiva.caja?.nombre }})
                            </span>
                            <span
                                v-else
                                class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800"
                            >
                                Caja Cerrada
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-[#757575]">
                            Cobro de órdenes de taller, ventas al paso, arqueos en tiempo real y libro mayor de tesorería.
                        </p>
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex flex-wrap items-center gap-2">
                        <template v-if="sesionActiva">
                            <button
                                type="button"
                                class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-[#1b15be] transition-colors"
                                @click="openQuickServiceModal"
                            >
                                <AppIcon name="plus" class-name="h-4 w-4" />
                                <span>Servicio Rápido</span>
                            </button>

                            <button
                                type="button"
                                class="inline-flex items-center gap-2 rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2.5 text-xs font-bold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                                @click="openManualMovementModal('egreso')"
                            >
                                <AppIcon name="arrow-up" class-name="h-4 w-4 text-red-600" />
                                <span>Retiro / Gasto Menor</span>
                            </button>

                            <button
                                type="button"
                                class="inline-flex items-center gap-2 rounded-xl border border-red-200 bg-red-50 px-4 py-2.5 text-xs font-bold text-red-700 hover:bg-red-100 transition-colors"
                                @click="openCloseModal"
                            >
                                <AppIcon name="log-out" class-name="h-4 w-4" />
                                <span>Arqueo y Cierre</span>
                            </button>
                        </template>

                        <template v-else>
                            <button
                                type="button"
                                class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-5 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-[#1b15be] transition-colors"
                                @click="isOpenSessionModalOpen = true"
                            >
                                <AppIcon name="check" class-name="h-4 w-4" />
                                <span>Abrir Sesión de Caja</span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>

            <!-- Notice banner if cashier has no open session -->
            <div
                v-if="!sesionActiva"
                class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4"
            >
                <div class="flex items-start gap-3">
                    <AppIcon name="alert-triangle" class-name="h-6 w-6 text-amber-600 shrink-0 mt-0.5" />
                    <div>
                        <h3 class="font-bold">No tienes una sesión de caja abierta en este momento</h3>
                        <p class="text-xs text-amber-800 mt-0.5">
                            Debes abrir sesión especificando el fondo fijo inicial para procesar cobros y registrar operaciones.
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    class="self-start sm:self-auto rounded-xl bg-amber-600 px-4 py-2 text-xs font-bold text-white hover:bg-amber-700 transition-colors"
                    @click="isOpenSessionModalOpen = true"
                >
                    Abrir Caja Ahora
                </button>
            </div>

            <!-- Financial Metrics Cards (When session is active) -->
            <div v-if="sesionActiva" class="grid grid-cols-2 gap-4 lg:grid-cols-5">
                <!-- 1. Fondo Apertura -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-4 shadow-sm">
                    <div class="flex items-center justify-between text-[#757575]">
                        <span class="text-[11px] font-bold uppercase tracking-wider">Fondo Inicial</span>
                        <AppIcon name="home" class-name="h-4 w-4 text-[#757575]" />
                    </div>
                    <p class="mt-2 text-xl font-bold text-[#1A1A1A]">
                        {{ formatGs(sesionActiva.monto_apertura_efectivo) }}
                    </p>
                    <p class="mt-1 text-[11px] text-[#757575]">
                        {{ formatDate(sesionActiva.fecha_apertura) }}
                    </p>
                </div>

                <!-- 2. Cobros Efectivo -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-4 shadow-sm">
                    <div class="flex items-center justify-between text-[#757575]">
                        <span class="text-[11px] font-bold uppercase tracking-wider">Ingresos Efectivo</span>
                        <AppIcon name="arrow-down" class-name="h-4 w-4 text-emerald-600" />
                    </div>
                    <p class="mt-2 text-xl font-bold text-emerald-600">
                        + {{ formatGs(sesionActiva.total_ingresos_efectivo) }}
                    </p>
                    <p class="mt-1 text-[11px] text-[#757575]">
                        Cobros en mostrador
                    </p>
                </div>

                <!-- 3. Cobros Digitales / Otros -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-4 shadow-sm">
                    <div class="flex items-center justify-between text-[#757575]">
                        <span class="text-[11px] font-bold uppercase tracking-wider">POS / Transferencia</span>
                        <AppIcon name="credit-card" class-name="h-4 w-4 text-blue-600" />
                    </div>
                    <p class="mt-2 text-xl font-bold text-blue-600">
                        {{ formatGs(sesionActiva.total_ingresos_otros) }}
                    </p>
                    <p class="mt-1 text-[11px] text-[#757575]">
                        Bancos y tarjetas
                    </p>
                </div>

                <!-- 4. Egresos Efectivo -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-4 shadow-sm">
                    <div class="flex items-center justify-between text-[#757575]">
                        <span class="text-[11px] font-bold uppercase tracking-wider">Retiros / Devoluciones</span>
                        <AppIcon name="arrow-up" class-name="h-4 w-4 text-red-600" />
                    </div>
                    <p class="mt-2 text-xl font-bold text-red-600">
                        - {{ formatGs(sesionActiva.total_egresos_efectivo) }}
                    </p>
                    <p class="mt-1 text-[11px] text-[#757575]">
                        Salidas de gaveta
                    </p>
                    <p
                        v-if="Number(sesionActiva.total_egresos_otros || 0) > 0"
                        class="mt-0.5 text-[11px] font-semibold text-amber-700"
                    >
                        Transf./Otros: - {{ formatGs(sesionActiva.total_egresos_otros) }}
                    </p>
                </div>

                <!-- 5. Saldo Esperado en Gaveta (Highlight) -->
                <div class="col-span-2 lg:col-span-1 rounded-xl border border-[#221BE7]/30 bg-[#221BE7]/5 p-4 shadow-sm">
                    <div class="flex items-center justify-between text-[#221BE7]">
                        <span class="text-[11px] font-bold uppercase tracking-wider">Efectivo en Gaveta</span>
                        <AppIcon name="check" class-name="h-4 w-4" />
                    </div>
                    <p class="mt-2 text-2xl font-extrabold text-[#221BE7]">
                        {{ formatGs(sesionActiva.saldo_esperado_efectivo) }}
                    </p>
                    <p class="mt-1 text-[11px] font-medium text-neutral-600">
                        Saldo Físico Esperado
                    </p>
                </div>
            </div>

            <!-- Tab Navigation Header -->
            <div class="border-b border-[#E5E5E5] flex items-center gap-6 text-sm font-semibold">
                <button
                    type="button"
                    class="pb-3 border-b-2 flex items-center gap-2 transition-colors"
                    :class="[
                        activeTab === 'pendientes'
                            ? 'border-[#221BE7] text-[#221BE7]'
                            : 'border-transparent text-[#757575] hover:text-[#1A1A1A]'
                    ]"
                    @click="activeTab = 'pendientes'"
                >
                    <span>Órdenes a Cobrar</span>
                    <span
                        class="rounded-full px-2 py-0.5 text-xs font-bold"
                        :class="ordenesPendientes.length > 0 ? 'bg-[#221BE7] text-white' : 'bg-neutral-200 text-neutral-700'"
                    >
                        {{ ordenesPendientes.length }}
                    </span>
                </button>

                <button
                    type="button"
                    class="pb-3 border-b-2 flex items-center gap-2 transition-colors"
                    :class="[
                        activeTab === 'recibos'
                            ? 'border-[#221BE7] text-[#221BE7]'
                            : 'border-transparent text-[#757575] hover:text-[#1A1A1A]'
                    ]"
                    @click="activeTab = 'recibos'"
                >
                    <span>Recibos Emitidos</span>
                    <span class="rounded-full bg-neutral-200 px-2 py-0.5 text-xs text-neutral-700">
                        {{ cobrosRecientes.length }}
                    </span>
                </button>

                <button
                    type="button"
                    class="pb-3 border-b-2 flex items-center gap-2 transition-colors"
                    :class="[
                        activeTab === 'movimientos'
                            ? 'border-[#221BE7] text-[#221BE7]'
                            : 'border-transparent text-[#757575] hover:text-[#1A1A1A]'
                    ]"
                    @click="activeTab = 'movimientos'"
                >
                    <span>Movimientos de Caja</span>
                </button>

                <button
                    type="button"
                    class="pb-3 border-b-2 flex items-center gap-2 transition-colors"
                    :class="[
                        activeTab === 'historial'
                            ? 'border-[#221BE7] text-[#221BE7]'
                            : 'border-transparent text-[#757575] hover:text-[#1A1A1A]'
                    ]"
                    @click="activeTab = 'historial'"
                >
                    <span>Historial de Arqueos</span>
                </button>
            </div>

            <!-- TAB 1: BANDEJA DE ÓRDENES A COBRAR -->
            <div v-if="activeTab === 'pendientes'" class="space-y-4">
                <!-- Search bar -->
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="relative w-full sm:w-96">
                        <AppIcon name="search" class-name="absolute left-3.5 top-3 h-4 w-4 text-[#757575]" />
                        <input
                            v-model="searchPending"
                            type="text"
                            placeholder="Buscar por Nro Orden, Cliente o Chapa..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white pl-10 pr-4 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>
                    <span class="text-xs text-[#757575]">
                        Mostrando {{ filteredPendingOrders.length }} órdenes pendientes
                    </span>
                </div>

                <!-- Orders Table -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-[#1A1A1A]">
                            <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                <tr>
                                    <th class="px-5 py-3">Orden</th>
                                    <th class="px-5 py-3">Cliente / Titular</th>
                                    <th class="px-5 py-3">Vehículo</th>
                                    <th class="px-5 py-3">Ítems Imputados</th>
                                    <th class="px-5 py-3 text-right">Total General</th>
                                    <th class="px-5 py-3 text-right">Saldo a Cobrar</th>
                                    <th class="px-5 py-3 text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="orden in filteredPendingOrders"
                                    :key="orden.id"
                                    class="hover:bg-[#F5F5F5]/60 transition-colors"
                                >
                                    <td class="whitespace-nowrap px-5 py-4 font-mono font-bold text-xs text-[#1A1A1A]">
                                        <div class="flex items-center gap-2">
                                            <Link :href="`/taller/${orden.id}`" class="text-[#221BE7] hover:underline">
                                                {{ orden.numero_orden }}
                                            </Link>
                                            <span
                                                :class="[
                                                    'rounded px-1.5 py-0.5 text-[10px] font-bold uppercase',
                                                    orden.origen === 'taller' ? 'bg-purple-100 text-purple-800' : 'bg-blue-100 text-blue-800'
                                                ]"
                                            >
                                                {{ orden.origen }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="font-semibold text-[#1A1A1A]">
                                            {{ orden.cliente?.nombre_razon_social || 'Consumidor Final' }}
                                        </div>
                                        <div class="text-xs text-[#757575]">
                                            RUC: {{ orden.cliente?.ruc_ci || 'S/D' }}
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-xs">
                                        <div v-if="orden.vehiculo" class="flex items-center gap-1.5">
                                            <span class="rounded bg-black px-1.5 py-0.5 font-mono text-[10px] font-bold uppercase text-white">
                                                {{ orden.vehiculo.patente }}
                                            </span>
                                            <span class="text-[#757575]">{{ orden.vehiculo.modelo }}</span>
                                        </div>
                                        <span v-else class="text-[#757575]">Mostrador / S/V</span>
                                    </td>
                                    <td class="px-5 py-4 text-xs text-[#757575] max-w-xs truncate">
                                        <span v-if="orden.items && orden.items.length > 0">
                                            {{ orden.items.map(it => `${it.cantidad}x ${it.descripcion_historica}`).join(', ') }}
                                        </span>
                                        <span v-else class="italic">Sin ítems</span>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right font-medium text-xs text-[#757575]">
                                        <div>{{ formatGs(orden.total_general) }}</div>
                                        <div v-if="Number(orden.descuento_total || 0) > 0" class="text-[10px] text-red-600 font-bold font-mono">
                                            Desc: -{{ formatGs(orden.descuento_total) }}
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right font-bold text-sm text-[#221BE7]">
                                        {{ formatGs(orden.saldo_pendiente) }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-center">
                                        <div class="flex items-center justify-center gap-2">
                                            <!-- Cobrar Button (abre el modal con las opciones Facturar, Acumular o Nada) -->
                                            <button
                                                v-if="sesionActiva"
                                                type="button"
                                                class="inline-flex items-center gap-1.5 rounded-xl bg-[#221BE7] px-3.5 py-1.5 text-xs font-bold text-white shadow-sm hover:bg-[#1b15be] transition-colors"
                                                @click="openPaymentModal(orden)"
                                            >
                                                <AppIcon name="credit-card" class-name="h-3.5 w-3.5" />
                                                <span>Cobrar</span>
                                            </button>

                                            <!-- Aplicar Descuento Button -->
                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-1 rounded-xl border border-[#E5E5E5] bg-white px-2.5 py-1.5 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] hover:text-[#221BE7] transition-colors"
                                                title="Aplicar descuentos por producto o al total"
                                                @click="openDiscountModal(orden)"
                                            >
                                                <AppIcon name="tag" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                                                <span>Descuento</span>
                                            </button>

                                            <!-- Pase a Cuenta Corriente (A Cta. Cte.) -->
                                            <button
                                                v-if="orden.cliente?.permite_cuenta_corriente && orden.estado_pago !== 'acumulado_cuenta'"
                                                type="button"
                                                class="inline-flex items-center gap-1 rounded-xl border border-neutral-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-neutral-700 hover:bg-neutral-100 transition-colors"
                                                title="Pase a Cuenta Corriente (Crédito)"
                                                @click="accumulateOrder(orden)"
                                            >
                                                <AppIcon name="clipboard-list" class-name="h-3.5 w-3.5" />
                                                <span>A Cta. Cte.</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="filteredPendingOrders.length === 0">
                                    <td colspan="7" class="px-5 py-10 text-center text-xs text-[#757575]">
                                        No hay órdenes pendientes de cobro en este momento.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 2: RECIBOS EMITIDOS -->
            <div v-if="activeTab === 'recibos'" class="space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="relative w-full sm:w-96">
                        <AppIcon name="search" class-name="absolute left-3.5 top-3 h-4 w-4 text-[#757575]" />
                        <input
                            v-model="searchCobros"
                            type="text"
                            placeholder="Buscar por Nro. Recibo, Orden o Cliente..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white pl-10 pr-4 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>

                    <div v-if="sesionActiva" class="inline-flex rounded-xl border border-[#E5E5E5] bg-white p-1 text-xs font-semibold">
                        <button
                            type="button"
                            class="rounded-lg px-3 py-1.5 transition-colors"
                            :class="soloSesionActualCobros ? 'bg-[#221BE7] text-white' : 'text-[#757575] hover:text-[#1A1A1A]'"
                            @click="soloSesionActualCobros = true"
                        >
                            Sesión Actual
                        </button>
                        <button
                            type="button"
                            class="rounded-lg px-3 py-1.5 transition-colors"
                            :class="!soloSesionActualCobros ? 'bg-[#221BE7] text-white' : 'text-[#757575] hover:text-[#1A1A1A]'"
                            @click="soloSesionActualCobros = false"
                        >
                            Últimas Ventas ({{ cobrosRecientes.length }})
                        </button>
                    </div>
                </div>

                <div class="rounded-xl border border-[#E5E5E5] bg-white shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-[#1A1A1A]">
                            <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                <tr>
                                    <th class="px-5 py-3">Nro. Recibo</th>
                                    <th class="px-5 py-3">Fecha y Hora</th>
                                    <th class="px-5 py-3">Cliente</th>
                                    <th class="px-5 py-3">Desglose Métodos de Pago</th>
                                    <th class="px-5 py-3">Órdenes / Estado</th>
                                    <th class="px-5 py-3 text-right">Monto Total</th>
                                    <th class="px-5 py-3 text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="cobro in filteredCobros"
                                    :key="cobro.id"
                                    class="hover:bg-[#F5F5F5]/60 transition-colors"
                                    :class="cobro.estado === 'anulado' ? 'bg-red-50/30' : ''"
                                >
                                    <td class="whitespace-nowrap px-5 py-3.5 font-mono font-bold text-xs">
                                        <span :class="cobro.estado === 'anulado' ? 'text-red-600 line-through' : 'text-[#221BE7]'">
                                            {{ cobro.numero_recibo }}
                                        </span>
                                        <span
                                            v-if="cobro.sesion_caja?.caja?.nombre"
                                            class="block font-sans text-[10px] font-normal text-[#757575]"
                                        >
                                            {{ cobro.sesion_caja.caja.nombre }}
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-xs text-[#757575]">
                                        {{ formatDate(cobro.fecha_cobro) }}
                                    </td>
                                    <td class="px-5 py-3.5 font-medium text-xs text-[#1A1A1A]">
                                        {{ cobro.cliente?.nombre_razon_social || 'Consumidor Final' }}
                                    </td>
                                    <td class="px-5 py-3.5 text-xs">
                                        <div class="flex flex-wrap gap-1">
                                            <span
                                                v-for="m in cobro.metodos"
                                                :key="m.id"
                                                class="rounded bg-neutral-100 px-2 py-0.5 text-[11px] font-semibold text-neutral-800"
                                            >
                                                {{ metodoPagoLabel(m.metodo_pago) }}: {{ formatGs(m.monto) }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3.5 text-xs text-[#757575] space-y-1">
                                        <div>
                                            <span v-for="imp in cobro.imputaciones" :key="imp.id" class="mr-1.5 font-mono font-semibold text-[#1A1A1A]">
                                                #{{ imp.orden?.numero_orden }}
                                            </span>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span
                                                class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                                                :class="cobro.estado === 'anulado' ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700'"
                                            >
                                                {{ cobro.estado === 'anulado' ? 'Anulado' : 'Confirmado' }}
                                            </span>
                                            <span
                                                v-if="cobro.estado === 'anulado' && cobro.metodo_devolucion"
                                                class="rounded bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800"
                                            >
                                                Devuelto vía {{ metodoPagoLabel(cobro.metodo_devolucion) }}
                                                <template v-if="cobro.referencia_devolucion"> ({{ cobro.referencia_devolucion }})</template>
                                            </span>
                                        </div>
                                        <p v-if="cobro.estado === 'anulado' && cobro.anulacion_motivo" class="text-[11px] text-red-700 italic">
                                            Motivo: {{ cobro.anulacion_motivo }}
                                        </p>
                                    </td>
                                    <td
                                        class="whitespace-nowrap px-5 py-3.5 text-right font-bold"
                                        :class="cobro.estado === 'anulado' ? 'text-red-500 line-through' : 'text-[#1A1A1A]'"
                                    >
                                        {{ formatGs(cobro.monto_total_cobrado) }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-center">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-1 rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                                                title="Ver detalles de la venta"
                                                @click="openCobroDetailsModal(cobro)"
                                            >
                                                <AppIcon name="eye" class-name="h-3.5 w-3.5 text-[#757575]" />
                                                <span>Detalles</span>
                                            </button>

                                            <Link
                                                :href="`/caja/cobros/${cobro.id}/recibo`"
                                                class="inline-flex items-center gap-1 rounded-lg border border-[#E5E5E5] px-2.5 py-1 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                                                target="_blank"
                                            >
                                                <AppIcon name="file-text" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                                                <span>Imprimir</span>
                                            </Link>

                                            <button
                                                v-if="cobro.estado === 'confirmado' && sesionActiva"
                                                type="button"
                                                class="inline-flex items-center gap-1 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800 hover:bg-amber-100 transition-colors"
                                                title="Anular venta y registrar devolución en caja"
                                                @click="openCancelSaleModal(cobro)"
                                            >
                                                <AppIcon name="refresh-cw" class-name="h-3.5 w-3.5" />
                                                <span>Anular</span>
                                            </button>

                                            <button
                                                v-if="isAdmin"
                                                type="button"
                                                class="inline-flex items-center gap-1 rounded-lg border border-red-200 bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700 hover:bg-red-100 transition-colors"
                                                title="Eliminar venta completamente sin dejar rastro (Solo Admin)"
                                                @click="openDeleteSaleModal(cobro)"
                                            >
                                                <AppIcon name="trash" class-name="h-3.5 w-3.5" />
                                                <span>Borrar</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="filteredCobros.length === 0">
                                    <td colspan="7" class="px-5 py-10 text-center text-xs text-[#757575]">
                                        No se encontraron cobros o ventas registradas para este filtro.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 3: MOVIMIENTOS DE CAJA (LIBRO MAYOR) -->
            <div v-if="activeTab === 'movimientos'" class="space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="relative w-full sm:w-96">
                        <AppIcon name="search" class-name="absolute left-3.5 top-3 h-4 w-4 text-[#757575]" />
                        <input
                            v-model="searchMovimientos"
                            type="text"
                            placeholder="Buscar por concepto, recibo, cliente o producto/servicio..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white pl-10 pr-4 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div
                            v-if="selectedSesionFiltroId !== null"
                            class="inline-flex items-center gap-2 rounded-xl border border-[#221BE7]/30 bg-[#221BE7]/10 px-3 py-1.5 text-xs font-semibold text-[#221BE7]"
                        >
                            <span>
                                Sesión: {{ selectedSesionFiltroInfo?.caja?.nombre || `#${selectedSesionFiltroId}` }}
                                <template v-if="selectedSesionFiltroInfo?.fecha_apertura">
                                    ({{ formatDate(selectedSesionFiltroInfo.fecha_apertura) }})
                                </template>
                            </span>
                            <button
                                type="button"
                                class="rounded p-0.5 hover:bg-[#221BE7]/20"
                                title="Quitar filtro de sesión"
                                @click="selectedSesionFiltroId = null"
                            >
                                <AppIcon name="x" class-name="h-3.5 w-3.5" />
                            </button>
                        </div>

                        <div v-else-if="sesionActiva" class="inline-flex rounded-xl border border-[#E5E5E5] bg-white p-1 text-xs font-semibold">
                            <button
                                type="button"
                                class="rounded-lg px-3 py-1.5 transition-colors"
                                :class="soloSesionActualMovimientos ? 'bg-[#221BE7] text-white' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                @click="soloSesionActualMovimientos = true"
                            >
                                Sesión Actual
                            </button>
                            <button
                                type="button"
                                class="rounded-lg px-3 py-1.5 transition-colors"
                                :class="!soloSesionActualMovimientos ? 'bg-[#221BE7] text-white' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                @click="soloSesionActualMovimientos = false"
                            >
                                Todos ({{ movimientosRecientes.length }})
                            </button>
                        </div>
                    </div>
                </div>

                <div class="rounded-xl border border-[#E5E5E5] bg-white shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-[#1A1A1A]">
                            <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                <tr>
                                    <th class="px-5 py-3">Tipo</th>
                                    <th class="px-5 py-3">Concepto / Qué se vendió</th>
                                    <th class="px-5 py-3">Categoría</th>
                                    <th class="px-5 py-3">Medio / Devolución</th>
                                    <th class="px-5 py-3">Fecha y Hora</th>
                                    <th class="px-5 py-3 text-right">Monto</th>
                                    <th class="px-5 py-3 text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="mov in filteredMovimientos"
                                    :key="mov.id"
                                    class="hover:bg-[#F5F5F5]/60 transition-colors"
                                    :class="mov.categoria_movimiento === 'devolucion_venta' ? 'bg-red-50/30' : ''"
                                >
                                    <td class="whitespace-nowrap px-5 py-3 font-semibold text-xs">
                                        <span
                                            :class="[
                                                'rounded px-2 py-0.5 text-[10px] font-bold uppercase',
                                                mov.tipo === 'ingreso' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
                                            ]"
                                        >
                                            {{ mov.tipo === 'ingreso' ? 'Ingreso' : 'Salida' }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3 text-xs font-medium text-[#1A1A1A] space-y-1.5">
                                        <p>{{ mov.concepto }}</p>
                                        <div v-if="mov.cobro_referencia" class="flex flex-wrap items-center gap-1.5">
                                            <span class="rounded bg-[#221BE7]/10 px-2 py-0.5 font-mono text-[10px] font-bold text-[#221BE7]">
                                                Recibo {{ mov.cobro_referencia.numero_recibo }}
                                            </span>
                                            <span
                                                v-for="numOrd in mov.cobro_referencia.numeros_orden"
                                                :key="numOrd"
                                                class="rounded bg-neutral-100 px-2 py-0.5 font-mono text-[10px] font-semibold text-[#1A1A1A]"
                                            >
                                                Orden #{{ numOrd }}
                                            </span>
                                            <span
                                                v-if="mov.cobro_referencia.referencia_devolucion && mov.categoria_movimiento === 'devolucion_venta'"
                                                class="rounded bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800"
                                            >
                                                Ref. Dev: {{ mov.cobro_referencia.referencia_devolucion }}
                                            </span>
                                        </div>
                                        <!-- Qué se vendió: resumen directo + hover/clic para detalle -->
                                        <div v-if="mov.cobro_referencia?.items?.length" class="pt-0.5">
                                            <button
                                                type="button"
                                                class="inline-flex max-w-md items-center gap-1.5 rounded-lg border border-[#E5E5E5] bg-[#FAFAFA] px-2.5 py-1 text-left text-[11px] font-medium text-[#1A1A1A] hover:border-[#221BE7]/40 hover:bg-[#221BE7]/[0.04] transition-colors"
                                                @mouseenter="showItemsPopover($event, mov)"
                                                @mouseleave="hideItemsPopover"
                                                @click="toggleItemsPopover($event, mov)"
                                            >
                                                <AppIcon name="package" class-name="h-3.5 w-3.5 shrink-0 text-[#221BE7]" />
                                                <span class="truncate">{{ formatItemsSummary(mov.cobro_referencia.items) }}</span>
                                            </button>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3 text-xs">
                                        <span
                                            v-if="mov.categoria_movimiento === 'devolucion_venta'"
                                            class="inline-flex items-center rounded-full bg-red-100 px-2.5 py-0.5 text-[10px] font-bold uppercase text-red-700"
                                        >
                                            Devolución Venta
                                        </span>
                                        <span v-else class="text-[#757575] capitalize">
                                            {{ mov.categoria_movimiento.replace(/_/g, ' ') }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3 text-xs text-neutral-700">
                                        <span class="font-semibold">{{ metodoPagoLabel(mov.metodo_pago) }}</span>
                                        <span v-if="mov.sesion_caja?.caja?.nombre" class="block text-[10px] text-[#757575]">
                                            {{ mov.sesion_caja.caja.nombre }}
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3 text-xs text-[#757575]">
                                        {{ formatDate(mov.created_at) }}
                                    </td>
                                    <td
                                        class="whitespace-nowrap px-5 py-3 text-right font-bold text-xs"
                                        :class="mov.tipo === 'ingreso' ? 'text-emerald-600' : 'text-red-600'"
                                    >
                                        {{ mov.tipo === 'ingreso' ? '+' : '-' }} {{ formatGs(mov.monto) }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3 text-center">
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                                            title="Ver detalles y editar fecha/hora (Admin)"
                                            @click="openMovementDetailsModal(mov)"
                                        >
                                            <AppIcon name="eye" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                                            <span>Ver detalles</span>
                                        </button>
                                    </td>
                                </tr>

                                <tr v-if="filteredMovimientos.length === 0">
                                    <td colspan="7" class="px-5 py-8 text-center text-xs text-[#757575]">
                                        No hay movimientos de caja para el filtro seleccionado.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 4: HISTORIAL DE SESIONES -->
            <div v-if="activeTab === 'historial'" class="space-y-4">
                <div class="rounded-xl border border-[#E5E5E5] bg-white shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-[#1A1A1A]">
                            <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                <tr>
                                    <th class="px-5 py-3">Caja</th>
                                    <th class="px-5 py-3">Cajero</th>
                                    <th class="px-5 py-3">Apertura</th>
                                    <th class="px-5 py-3">Cierre</th>
                                    <th class="px-5 py-3 text-right">Monto Inicial</th>
                                    <th class="px-5 py-3 text-right">Saldo Esperado</th>
                                    <th class="px-5 py-3 text-right">Saldo Declarado</th>
                                    <th class="px-5 py-3 text-right">Diferencia</th>
                                    <th class="px-5 py-3 text-center">Estado</th>
                                    <th class="px-5 py-3 text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="ses in historialSesiones"
                                    :key="ses.id"
                                    class="hover:bg-[#F5F5F5]/60 transition-colors"
                                >
                                    <td class="px-5 py-3.5 font-bold text-xs text-[#1A1A1A]">
                                        {{ ses.caja?.nombre }}
                                    </td>
                                    <td class="px-5 py-3.5 text-xs text-[#757575]">
                                        {{ ses.cajero?.name }}
                                    </td>
                                    <td class="px-5 py-3.5 text-xs text-[#757575]">
                                        {{ formatDate(ses.fecha_apertura) }}
                                    </td>
                                    <td class="px-5 py-3.5 text-xs text-[#757575]">
                                        {{ formatDate(ses.fecha_cierre) }}
                                    </td>
                                    <td class="px-5 py-3.5 text-right font-medium text-xs">
                                        {{ formatGs(ses.monto_apertura_efectivo) }}
                                    </td>
                                    <td class="px-5 py-3.5 text-right font-medium text-xs">
                                        {{ formatGs(ses.saldo_esperado_efectivo) }}
                                    </td>
                                    <td class="px-5 py-3.5 text-right font-medium text-xs">
                                        {{ ses.saldo_declarado_cierre !== null ? formatGs(ses.saldo_declarado_cierre) : '-' }}
                                    </td>
                                    <td
                                        class="px-5 py-3.5 text-right font-bold text-xs"
                                        :class="[
                                            Number(ses.diferencia_arqueo) === 0
                                                ? 'text-emerald-600'
                                                : (Number(ses.diferencia_arqueo) > 0 ? 'text-amber-600' : 'text-red-600')
                                        ]"
                                    >
                                        {{ ses.diferencia_arqueo !== null ? formatGs(ses.diferencia_arqueo) : '-' }}
                                    </td>
                                    <td class="px-5 py-3.5 text-center">
                                        <span
                                            :class="[
                                                'rounded px-2 py-0.5 text-[10px] font-bold uppercase',
                                                ses.estado === 'abierta' ? 'bg-emerald-100 text-emerald-800' : 'bg-neutral-100 text-neutral-700'
                                            ]"
                                        >
                                            {{ ses.estado }}
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-center">
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                                            @click="verMovimientosDeSesion(ses.id)"
                                        >
                                            <AppIcon name="eye" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                                            <span>Ver movimientos</span>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- MODAL: APERTURA DE SESIÓN DE CAJA          -->
        <!-- ========================================== -->
        <Modal :show="isOpenSessionModalOpen" max-width="md" @close="isOpenSessionModalOpen = false">
            <div class="p-6 space-y-4">
                <div class="border-b border-[#E5E5E5] pb-3">
                    <h2 class="text-base font-bold text-[#1A1A1A]">
                        Apertura de Sesión de Caja
                    </h2>
                    <p class="text-xs text-[#757575] mt-1">
                        Selecciona el punto de cobro e ingresa el fondo físico inicial disponible en gaveta.
                    </p>
                </div>

                <form @submit.prevent="submitOpenSession" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Punto de Cobro (Caja Física)
                        </label>
                        <select
                            v-model="openSessionForm.caja_id"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                            required
                        >
                            <option
                                v-for="caja in cajasDisponibles"
                                :key="caja.id"
                                :value="caja.id"
                            >
                                {{ caja.nombre }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Fondo Inicial en Efectivo (Gs.)
                        </label>
                        <input
                            v-model.number="openSessionForm.monto_apertura_efectivo"
                            type="number"
                            min="0"
                            step="any"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-base font-bold text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                            required
                        />

                        <!-- Quick chips -->
                        <div class="mt-2 flex flex-wrap gap-2">
                            <button
                                v-for="val in [100000, 200000, 300000, 500000]"
                                :key="val"
                                type="button"
                                class="rounded-lg border border-[#E5E5E5] bg-white px-2 py-1 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5]"
                                @click="openSessionForm.monto_apertura_efectivo = val"
                            >
                                {{ formatGs(val) }}
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Observaciones de Apertura
                        </label>
                        <textarea
                            v-model="openSessionForm.observaciones"
                            rows="2"
                            placeholder="Opcional: turno mañana, cambio recibido, etc."
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5]"
                            @click="isOpenSessionModalOpen = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="openSessionForm.processing"
                            class="rounded-xl bg-[#221BE7] px-5 py-2 text-xs font-bold text-white hover:bg-[#1b15be] disabled:opacity-50"
                        >
                            {{ openSessionForm.processing ? 'Abriendo...' : 'Confirmar Apertura' }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- ========================================== -->
        <!-- ========================================== -->
        <!-- MODAL: COBRO DE ORDEN (PAGO SIMPLE O MIXTO)-->
        <!-- ========================================== -->
        <Modal :show="isPaymentModalOpen" max-width="xl" @close="isPaymentModalOpen = false">
            <div v-if="selectedOrderToPay" class="p-6 space-y-4">
                <!-- Header simple y directo -->
                <div class="flex items-start justify-between border-b border-[#E5E5E5] pb-3">
                    <div>
                        <h2 class="text-base font-bold text-[#1A1A1A]">
                            Cobro — Orden #{{ selectedOrderToPay.numero_orden }}
                        </h2>
                        <p class="text-xs text-[#757575] mt-0.5">
                            Cliente: <strong>{{ selectedOrderToPay.cliente?.nombre_razon_social }}</strong>
                            <span v-if="selectedOrderToPay.vehiculo"> · {{ selectedOrderToPay.vehiculo.patente }} ({{ selectedOrderToPay.vehiculo.modelo }})</span>
                        </p>
                    </div>
                    <button
                        type="button"
                        class="text-neutral-400 hover:text-neutral-600 transition"
                        @click="isPaymentModalOpen = false"
                    >
                        <AppIcon name="x" class-name="h-5 w-5" />
                    </button>
                </div>

                <form @submit.prevent="submitPayment" class="space-y-4">
                    <!-- Servicios y Productos de la Orden (Visible directamente) -->
                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-[#757575] flex items-center gap-1.5">
                                <AppIcon name="shopping-bag" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                                Servicios y Productos
                            </span>
                            <span class="text-[10px] text-[#757575]">
                                Clic en el precio para modificar
                            </span>
                        </div>

                        <!-- Lista de productos y servicios -->
                        <div class="space-y-1.5 max-h-48 overflow-y-auto pr-1">
                            <div
                                v-for="it in orderDraftItems"
                                :key="it.id"
                                class="flex items-center justify-between rounded-lg bg-white border border-[#E5E5E5] px-3 py-2 text-xs"
                            >
                                <div class="min-w-0 pr-2 flex-1">
                                    <p class="font-bold text-[#1A1A1A] truncate">{{ it.descripcion }}</p>
                                    <p class="text-[10px] text-[#757575]">
                                        {{ it.cantidad }} {{ it.cantidad === 1 ? 'unidad' : 'unidades' }}
                                    </p>
                                </div>

                                <div class="w-32 text-right shrink-0">
                                    <!-- Modo Lectura / Botón editable -->
                                    <template v-if="!it.is_editing_price">
                                        <button
                                            v-if="(it.descuento_monto || 0) === 0"
                                            type="button"
                                            class="group inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-xs font-bold text-[#1A1A1A] hover:bg-neutral-100 hover:text-[#221BE7] border border-transparent transition"
                                            title="Clic para cambiar precio"
                                            @click="startEditOrderDraftItemPrice(it)"
                                        >
                                            <span>{{ formatGs(it.cantidad * it.precio_unitario) }}</span>
                                            <AppIcon name="edit" class-name="h-2.5 w-2.5 text-neutral-400 group-hover:text-[#221BE7] opacity-60 group-hover:opacity-100 transition" />
                                        </button>

                                        <div v-else class="flex flex-col items-end">
                                            <button
                                                type="button"
                                                class="group inline-flex items-center gap-1 rounded-md bg-emerald-50 border border-emerald-300 px-1.5 py-0.5 text-xs font-extrabold text-emerald-700 hover:bg-emerald-100 transition"
                                                title="Clic para modificar nuevo precio"
                                                @click="startEditOrderDraftItemPrice(it)"
                                            >
                                                <span>{{ formatGs(it.cantidad * (it.precio_unitario - it.descuento_monto)) }}</span>
                                                <AppIcon name="edit" class-name="h-2.5 w-2.5 text-emerald-600 opacity-60 group-hover:opacity-100" />
                                            </button>
                                            <div class="flex items-center gap-1 text-[10px] text-[#757575] mt-0.5">
                                                <span class="line-through text-neutral-400 font-medium" title="Precio original">
                                                    {{ formatGs(it.cantidad * it.precio_unitario) }}
                                                </span>
                                                <button
                                                    type="button"
                                                    class="text-neutral-400 hover:text-red-600 transition"
                                                    title="Restablecer precio original"
                                                    @click="resetOrderDraftItemPrice(it)"
                                                >
                                                    <AppIcon name="x" class-name="h-2.5 w-2.5" />
                                                </button>
                                            </div>
                                        </div>
                                    </template>

                                    <!-- Modo Edición en Línea -->
                                    <div v-else class="flex flex-col items-end">
                                        <div class="flex items-center gap-1">
                                            <input
                                                :id="`order-item-price-input-${it.id}`"
                                                v-model.number="it.temp_nuevo_precio"
                                                type="number"
                                                min="0"
                                                :max="it.precio_unitario"
                                                step="1000"
                                                placeholder="Nuevo precio unitario"
                                                class="w-24 rounded border border-[#221BE7] bg-white px-1.5 py-0.5 text-xs text-right font-bold text-[#1A1A1A] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                                @keydown.enter.prevent="saveOrderDraftItemPrice(it)"
                                                @keydown.esc.prevent="cancelEditOrderDraftItemPrice(it)"
                                            />
                                            <button
                                                type="button"
                                                class="p-0.5 text-emerald-600 hover:bg-emerald-100 rounded transition"
                                                title="Guardar"
                                                @click="saveOrderDraftItemPrice(it)"
                                            >
                                                <AppIcon name="check" class-name="h-3.5 w-3.5" />
                                            </button>
                                            <button
                                                type="button"
                                                class="p-0.5 text-neutral-400 hover:bg-neutral-200 rounded transition"
                                                title="Cancelar"
                                                @click="cancelEditOrderDraftItemPrice(it)"
                                            >
                                                <AppIcon name="x" class-name="h-3.5 w-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Hero: Único Total a Cobrar con acceso a Descuento -->
                    <div class="rounded-xl bg-[#221BE7]/5 border border-[#221BE7]/20 p-3.5 flex items-center justify-between">
                        <div>
                            <span class="text-[10px] font-bold text-[#757575] uppercase tracking-wider block">Total a Cobrar</span>
                            <div class="flex items-baseline gap-2 mt-0.5">
                                <!-- Modo Lectura: Clic para editar el total directamente -->
                                <button
                                    v-if="!isEditingOrderModalTotal"
                                    type="button"
                                    class="group inline-flex items-baseline gap-1 text-2xl font-black text-[#221BE7] font-mono hover:opacity-85 transition text-left"
                                    title="Clic para fijar nuevo total directamente"
                                    @click="startEditOrderModalTotal"
                                >
                                    <span>{{ formatGs(modalSaldoPendiente) }}</span>
                                    <AppIcon name="edit" class-name="h-3 w-3 text-neutral-400 group-hover:text-[#221BE7] opacity-50 group-hover:opacity-100" />
                                </button>

                                <!-- Modo Edición: Input para fijar nuevo total -->
                                <div v-else class="flex items-center gap-1">
                                    <input
                                        id="order-modal-total-input"
                                        v-model.number="tempOrderModalTotalInput"
                                        type="number"
                                        min="0"
                                        :max="modalSubtotalBruto"
                                        step="1000"
                                        placeholder="Nuevo total"
                                        class="w-32 rounded-lg border border-[#221BE7] bg-white px-2 py-1 text-base text-left font-black text-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                        @keydown.enter.prevent="saveOrderModalTotal"
                                        @keydown.esc.prevent="isEditingOrderModalTotal = false"
                                    />
                                    <button
                                        type="button"
                                        class="p-1 text-emerald-600 hover:bg-emerald-100 rounded transition"
                                        title="Aplicar nuevo total"
                                        @click="saveOrderModalTotal"
                                    >
                                        <AppIcon name="check" class-name="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="p-1 text-neutral-400 hover:bg-neutral-200 rounded transition"
                                        title="Cancelar"
                                        @click="isEditingOrderModalTotal = false"
                                    >
                                        <AppIcon name="x" class-name="h-4 w-4" />
                                    </button>
                                </div>

                                <span v-if="modalTotalDescuento > 0" class="text-xs line-through text-neutral-400 font-medium">
                                    {{ formatGs(modalSubtotalBruto) }}
                                </span>
                            </div>
                        </div>

                        <!-- Botones rápidos de descuento (%) -->
                        <div class="flex items-center gap-1">
                            <button
                                type="button"
                                class="rounded-lg px-2 py-1 font-bold text-xs bg-white border border-[#E5E5E5] text-[#1A1A1A] hover:bg-neutral-100 transition shadow-2xs"
                                title="Aplicar 5% de descuento al total"
                                @click="applyOrderTotalDiscount(5, true)"
                            >
                                -5%
                            </button>
                            <button
                                type="button"
                                class="rounded-lg px-2 py-1 font-bold text-xs bg-white border border-[#E5E5E5] text-[#1A1A1A] hover:bg-neutral-100 transition shadow-2xs"
                                title="Aplicar 10% de descuento al total"
                                @click="applyOrderTotalDiscount(10, true)"
                            >
                                -10%
                            </button>
                            <button
                                type="button"
                                class="rounded-lg px-2 py-1 font-bold text-xs bg-white border border-[#E5E5E5] text-[#1A1A1A] hover:bg-neutral-100 transition shadow-2xs"
                                title="Aplicar 15% de descuento al total"
                                @click="applyOrderTotalDiscount(15, true)"
                            >
                                -15%
                            </button>
                            <button
                                v-if="modalTotalDescuento > 0"
                                type="button"
                                class="rounded-lg px-2 py-1 font-bold text-xs text-red-600 bg-red-50 border border-red-200 hover:bg-red-100 transition"
                                title="Quitar descuentos"
                                @click="applyOrderTotalDiscount(0, false)"
                            >
                                ✕ Quitar
                            </button>
                        </div>
                    </div>

                    <!-- Medios de Pago -->
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Medio de Pago
                            </label>
                            <button
                                v-if="paymentForm.metodos_pago.length === 1"
                                type="button"
                                class="text-xs font-semibold text-[#221BE7] hover:underline"
                                @click="addPaymentMethodRow"
                            >
                                + Pago Mixto
                            </button>
                        </div>

                        <div
                            v-for="(mp, idx) in paymentForm.metodos_pago"
                            :key="idx"
                            class="flex items-center gap-2"
                        >
                            <select
                                v-model="mp.metodo_pago"
                                class="w-1/3 rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs font-medium text-[#1A1A1A] focus:border-[#221BE7]"
                            >
                                <option value="efectivo">Efectivo</option>
                                <option value="pos_debito">Tarjeta Débito</option>
                                <option value="pos_credito">Tarjeta Crédito</option>
                                <option value="transferencia">Transferencia</option>
                                <option value="qr">Pago QR</option>
                                <option value="cheque">Cheque</option>
                            </select>

                            <div class="relative flex-1">
                                <input
                                    v-model.number="mp.monto"
                                    type="number"
                                    min="1"
                                    step="any"
                                    placeholder="Monto"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-sm font-bold text-[#1A1A1A] text-right focus:border-[#221BE7]"
                                />
                            </div>

                            <input
                                v-if="mp.metodo_pago !== 'efectivo'"
                                v-model="mp.referencia_comprobante"
                                type="text"
                                placeholder="N° Boleta / Ref"
                                class="w-28 rounded-xl border border-[#E5E5E5] bg-white px-2 py-2 text-xs text-[#1A1A1A]"
                            />

                            <button
                                v-if="paymentForm.metodos_pago.length > 1"
                                type="button"
                                class="text-neutral-400 hover:text-red-600 p-1"
                                @click="removePaymentMethodRow(idx)"
                            >
                                <AppIcon name="trash" class-name="h-4 w-4" />
                            </button>
                        </div>
                    </div>

                    <!-- Feedback de diferencia si pago parcial o exceso -->
                    <div v-if="diferenciaCobro !== 0" class="rounded-lg p-2 text-xs font-bold text-center"
                        :class="diferenciaCobro < 0 ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-red-50 text-red-700 border border-red-200'"
                    >
                        <span v-if="diferenciaCobro < 0">
                            Pago parcial: Faltan {{ formatGs(Math.abs(diferenciaCobro)) }}
                        </span>
                        <span v-else>
                            El monto ingresado supera el total a cobrar por {{ formatGs(diferenciaCobro) }}
                        </span>
                    </div>

                    <!-- Observaciones opcionales -->
                    <input
                        v-model="paymentForm.observaciones"
                        type="text"
                        placeholder="Observación opcional..."
                        class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-1.5 text-xs text-[#1A1A1A] placeholder-[#757575] focus:bg-white focus:border-[#221BE7]"
                    />

                    <!-- Errores de validación -->
                    <div
                        v-if="Object.keys(paymentForm.errors).length > 0"
                        class="rounded-xl border border-red-200 bg-red-50 p-3 text-xs text-red-700 space-y-1"
                    >
                        <p v-for="(errMsg, errKey) in paymentForm.errors" :key="errKey" class="font-medium">
                            {{ errMsg }}
                        </p>
                    </div>

                    <!-- Botones de Acción -->
                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5]"
                            @click="isPaymentModalOpen = false"
                        >
                            Cancelar
                        </button>

                        <button
                            type="submit"
                            :disabled="paymentForm.processing || totalAbonadoEnFormulario <= 0 || diferenciaCobro > 0"
                            class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-6 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-[#1b15be] disabled:opacity-50 transition"
                        >
                            <AppIcon name="check" class-name="h-4 w-4" />
                            <span>{{ paymentForm.processing ? 'Registrando cobro...' : 'Confirmar Cobro' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- ========================================== -->
        <!-- MODAL: GESTIÓN DE DESCUENTOS DE LA ORDEN  -->
        <!-- ========================================== -->
        <Modal :show="isDiscountModalOpen" max-width="xl" @close="isDiscountModalOpen = false">
            <div v-if="discountModalOrder" class="p-6 space-y-4">
                <div class="flex items-start justify-between border-b border-[#E5E5E5] pb-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <AppIcon name="tag" class-name="h-5 w-5 text-[#221BE7]" />
                            <h2 class="text-base font-bold text-[#1A1A1A]">
                                Descuento — Orden #{{ discountModalOrder.numero_orden }}
                            </h2>
                        </div>
                        <p class="text-xs text-[#757575] mt-0.5">
                            Cliente: <strong>{{ discountModalOrder.cliente?.nombre_razon_social }}</strong>
                            <span v-if="discountModalOrder.vehiculo"> · {{ discountModalOrder.vehiculo.patente }} ({{ discountModalOrder.vehiculo.modelo }})</span>
                        </p>
                    </div>
                    <button
                        type="button"
                        class="text-neutral-400 hover:text-neutral-600 transition"
                        @click="isDiscountModalOpen = false"
                    >
                        <AppIcon name="x" class-name="h-5 w-5" />
                    </button>
                </div>

                <div class="space-y-4">
                    <!-- Lista de Ítems y Precios Editables -->
                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 space-y-2">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-[#757575] block">
                            Productos y Servicios (Clic en el precio para modificar)
                        </span>

                        <div class="space-y-1.5 max-h-56 overflow-y-auto pr-1">
                            <div
                                v-for="it in orderDraftItems"
                                :key="it.id"
                                class="flex items-center justify-between rounded-lg bg-white border border-[#E5E5E5] p-2.5 text-xs"
                            >
                                <div class="min-w-0 pr-2 flex-1">
                                    <p class="font-bold text-[#1A1A1A] truncate">{{ it.descripcion }}</p>
                                    <p class="text-[10px] text-[#757575]">
                                        {{ it.cantidad }} {{ it.cantidad === 1 ? 'unidad' : 'unidades' }}
                                    </p>
                                </div>

                                <div class="w-32 text-right shrink-0">
                                    <!-- Modo Lectura / Botón editable -->
                                    <template v-if="!it.is_editing_price">
                                        <button
                                            v-if="(it.descuento_monto || 0) === 0"
                                            type="button"
                                            class="group inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-xs font-bold text-[#1A1A1A] hover:bg-neutral-100 hover:text-[#221BE7] border border-transparent transition"
                                            title="Clic para cambiar precio"
                                            @click="startEditOrderDraftItemPrice(it)"
                                        >
                                            <span>{{ formatGs(it.cantidad * it.precio_unitario) }}</span>
                                            <AppIcon name="edit" class-name="h-2.5 w-2.5 text-neutral-400 group-hover:text-[#221BE7] opacity-60 group-hover:opacity-100 transition" />
                                        </button>

                                        <div v-else class="flex flex-col items-end">
                                            <button
                                                type="button"
                                                class="group inline-flex items-center gap-1 rounded-md bg-emerald-50 border border-emerald-300 px-1.5 py-0.5 text-xs font-extrabold text-emerald-700 hover:bg-emerald-100 transition"
                                                title="Clic para modificar nuevo precio"
                                                @click="startEditOrderDraftItemPrice(it)"
                                            >
                                                <span>{{ formatGs(it.cantidad * (it.precio_unitario - it.descuento_monto)) }}</span>
                                                <AppIcon name="edit" class-name="h-2.5 w-2.5 text-emerald-600 opacity-60 group-hover:opacity-100" />
                                            </button>
                                            <div class="flex items-center gap-1 text-[10px] text-[#757575] mt-0.5">
                                                <span class="line-through text-neutral-400 font-medium" title="Precio original">
                                                    {{ formatGs(it.cantidad * it.precio_unitario) }}
                                                </span>
                                                <button
                                                    type="button"
                                                    class="text-neutral-400 hover:text-red-600 transition"
                                                    title="Restablecer precio original"
                                                    @click="resetOrderDraftItemPrice(it)"
                                                >
                                                    <AppIcon name="x" class-name="h-2.5 w-2.5" />
                                                </button>
                                            </div>
                                        </div>
                                    </template>

                                    <!-- Modo Edición en Línea -->
                                    <div v-else class="flex flex-col items-end">
                                        <div class="flex items-center gap-1">
                                            <input
                                                :id="`order-item-price-input-${it.id}`"
                                                v-model.number="it.temp_nuevo_precio"
                                                type="number"
                                                min="0"
                                                :max="it.precio_unitario"
                                                step="1000"
                                                placeholder="Nuevo precio unitario"
                                                class="w-24 rounded border border-[#221BE7] bg-white px-1.5 py-0.5 text-xs text-right font-bold text-[#1A1A1A] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                                @keydown.enter.prevent="saveOrderDraftItemPrice(it)"
                                                @keydown.esc.prevent="cancelEditOrderDraftItemPrice(it)"
                                            />
                                            <button
                                                type="button"
                                                class="p-0.5 text-emerald-600 hover:bg-emerald-100 rounded transition"
                                                title="Guardar nuevo precio"
                                                @click="saveOrderDraftItemPrice(it)"
                                            >
                                                <AppIcon name="check" class-name="h-3.5 w-3.5" />
                                            </button>
                                            <button
                                                type="button"
                                                class="p-0.5 text-neutral-400 hover:bg-neutral-200 rounded transition"
                                                title="Cancelar"
                                                @click="cancelEditOrderDraftItemPrice(it)"
                                            >
                                                <AppIcon name="x" class-name="h-3.5 w-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Hero del Total y Ajustes Rápidos -->
                    <div class="rounded-xl bg-[#221BE7]/5 border border-[#221BE7]/20 p-3.5 flex items-center justify-between">
                        <div>
                            <span class="text-[10px] font-bold uppercase tracking-wider text-[#757575] block">Total de la Orden</span>
                            <div class="flex items-baseline gap-2 mt-0.5">
                                <!-- Modo Lectura: Clic para editar el total -->
                                <button
                                    v-if="!isEditingOrderModalTotal"
                                    type="button"
                                    class="group inline-flex items-baseline gap-1 text-2xl font-black text-[#221BE7] font-mono hover:opacity-85 transition text-left"
                                    title="Clic para fijar nuevo total directamente"
                                    @click="startEditOrderModalTotal"
                                >
                                    <span>{{ formatGs(modalTotalGeneral) }}</span>
                                    <AppIcon name="edit" class-name="h-3 w-3 text-neutral-400 group-hover:text-[#221BE7] opacity-50 group-hover:opacity-100" />
                                </button>

                                <!-- Modo Edición: Input para nuevo total -->
                                <div v-else class="flex items-center gap-1">
                                    <input
                                        id="order-modal-total-standalone-input"
                                        v-model.number="tempOrderModalTotalInput"
                                        type="number"
                                        min="0"
                                        :max="modalSubtotalBruto"
                                        step="1000"
                                        placeholder="Nuevo total"
                                        class="w-32 rounded-lg border border-[#221BE7] bg-white px-2 py-1 text-base text-left font-black text-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                        @keydown.enter.prevent="saveOrderModalTotal"
                                        @keydown.esc.prevent="isEditingOrderModalTotal = false"
                                    />
                                    <button
                                        type="button"
                                        class="p-1 text-emerald-600 hover:bg-emerald-100 rounded transition"
                                        title="Aplicar nuevo total"
                                        @click="saveOrderModalTotal"
                                    >
                                        <AppIcon name="check" class-name="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="p-1 text-neutral-400 hover:bg-neutral-200 rounded transition"
                                        title="Cancelar"
                                        @click="isEditingOrderModalTotal = false"
                                    >
                                        <AppIcon name="x" class-name="h-4 w-4" />
                                    </button>
                                </div>

                                <span v-if="modalTotalDescuento > 0" class="text-xs line-through text-neutral-400 font-medium">
                                    {{ formatGs(modalSubtotalBruto) }}
                                </span>
                            </div>
                        </div>

                        <!-- Barra compacta de descuentos rápidos (%) -->
                        <div class="flex items-center gap-1">
                            <button
                                type="button"
                                class="rounded-lg px-2 py-1 font-bold text-xs bg-white border border-[#E5E5E5] text-[#1A1A1A] hover:bg-neutral-100 transition shadow-2xs"
                                title="Aplicar 5% de descuento al total"
                                @click="applyOrderTotalDiscount(5, true)"
                            >
                                -5%
                            </button>
                            <button
                                type="button"
                                class="rounded-lg px-2 py-1 font-bold text-xs bg-white border border-[#E5E5E5] text-[#1A1A1A] hover:bg-neutral-100 transition shadow-2xs"
                                title="Aplicar 10% de descuento al total"
                                @click="applyOrderTotalDiscount(10, true)"
                            >
                                -10%
                            </button>
                            <button
                                type="button"
                                class="rounded-lg px-2 py-1 font-bold text-xs bg-white border border-[#E5E5E5] text-[#1A1A1A] hover:bg-neutral-100 transition shadow-2xs"
                                title="Aplicar 15% de descuento al total"
                                @click="applyOrderTotalDiscount(15, true)"
                            >
                                -15%
                            </button>
                            <button
                                v-if="modalTotalDescuento > 0"
                                type="button"
                                class="rounded-lg px-2 py-1 font-bold text-xs text-red-600 bg-red-50 border border-red-200 hover:bg-red-100 transition"
                                title="Quitar descuentos"
                                @click="applyOrderTotalDiscount(0, false)"
                            >
                                ✕ Quitar
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-2 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5]"
                            @click="isDiscountModalOpen = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="button"
                            :disabled="isSavingOrderDiscount"
                            class="rounded-xl border border-[#221BE7] bg-white px-4 py-2 text-xs font-bold text-[#221BE7] hover:bg-[#221BE7]/5 disabled:opacity-50"
                            @click="saveStandaloneOrderDiscount(false)"
                        >
                            {{ isSavingOrderDiscount ? 'Guardando...' : 'Guardar Descuento' }}
                        </button>
                        <button
                            v-if="sesionActiva"
                            type="button"
                            :disabled="isSavingOrderDiscount"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[#221BE7] px-5 py-2 text-xs font-bold text-white hover:bg-[#1b15be] disabled:opacity-50 shadow-sm"
                            @click="saveStandaloneOrderDiscount(true)"
                        >
                            <AppIcon name="credit-card" class-name="h-4 w-4" />
                            <span>Guardar y Cobrar</span>
                        </button>
                    </div>
                </div>
            </div>
        </Modal>

        <!-- ========================================== -->
        <!-- MODAL: CIERRE Y ARQUEO DE CAJA             -->
        <!-- ========================================== -->
        <Modal :show="isCloseSessionModalOpen" max-width="md" @close="isCloseSessionModalOpen = false">
            <div v-if="sesionActiva" class="p-6 space-y-4">
                <div class="border-b border-[#E5E5E5] pb-3">
                    <h2 class="text-base font-bold text-[#1A1A1A]">
                        Arqueo y Cierre de Sesión de Caja
                    </h2>
                    <p class="text-xs text-[#757575] mt-1">
                        Caja: <strong>{{ sesionActiva.caja?.nombre }}</strong> | Cajero: {{ sesionActiva.cajero?.name }}
                    </p>
                </div>

                <form @submit.prevent="submitCloseSession" class="space-y-4">
                    <div class="rounded-xl bg-[#F5F5F5] border border-[#E5E5E5] p-4 text-xs space-y-2">
                        <div class="flex justify-between">
                            <span class="text-[#757575]">Fondo Inicial de Apertura:</span>
                            <span class="font-bold">{{ formatGs(sesionActiva.monto_apertura_efectivo) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-[#757575]">Ingresos Efectivo Registrados:</span>
                            <span class="font-bold text-emerald-600">+ {{ formatGs(sesionActiva.total_ingresos_efectivo) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-[#757575]">Egresos / Retiros Efectivo:</span>
                            <span class="font-bold text-red-600">- {{ formatGs(sesionActiva.total_egresos_efectivo) }}</span>
                        </div>
                        <div class="border-t border-[#E5E5E5] pt-2 flex justify-between font-bold text-sm">
                            <span class="text-[#221BE7]">Efectivo Físico Esperado:</span>
                            <span class="text-[#221BE7]">{{ formatGs(sesionActiva.saldo_esperado_efectivo) }}</span>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Efectivo Real Contado en Gaveta (Gs.)
                        </label>
                        <input
                            v-model.number="closeSessionForm.saldo_declarado_cierre"
                            type="number"
                            min="0"
                            step="any"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2.5 text-base font-bold text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                            required
                        />

                        <!-- Arqueo result feedback badge -->
                        <div class="mt-2.5 rounded-lg p-2.5 text-xs font-bold text-center"
                            :class="[
                                diferenciaArqueoCalculada === 0
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : (diferenciaArqueoCalculada > 0 ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800')
                            ]"
                        >
                            <span v-if="diferenciaArqueoCalculada === 0">
                                ✓ Arqueo Cuadrado (Sin diferencias)
                            </span>
                            <span v-else-if="diferenciaArqueoCalculada > 0">
                                ▲ Sobrante en gaveta de {{ formatGs(diferenciaArqueoCalculada) }}
                            </span>
                            <span v-else>
                                ▼ Faltante en gaveta de {{ formatGs(Math.abs(diferenciaArqueoCalculada)) }}
                            </span>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Observaciones de Cierre
                        </label>
                        <textarea
                            v-model="closeSessionForm.observaciones"
                            rows="2"
                            placeholder="Motivo de sobrante/faltante, estado de billetes o notas adicionales..."
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5]"
                            @click="isCloseSessionModalOpen = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="closeSessionForm.processing"
                            class="rounded-xl bg-red-600 px-5 py-2 text-xs font-bold text-white hover:bg-red-700 disabled:opacity-50"
                        >
                            {{ closeSessionForm.processing ? 'Cerrando...' : 'Confirmar Cierre de Caja' }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- ========================================== -->
        <!-- MODAL: MOVIMIENTO MANUAL (RETIRO / APORTE) -->
        <!-- ========================================== -->
        <Modal :show="isManualMovementModalOpen" max-width="md" @close="isManualMovementModalOpen = false">
            <div class="p-6 space-y-4">
                <div class="border-b border-[#E5E5E5] pb-3">
                    <h2 class="text-base font-bold text-[#1A1A1A]">
                        {{ manualMovementForm.tipo === 'egreso' ? 'Registrar Retiro o Gasto Menor' : 'Registrar Aporte Extraordinario' }}
                    </h2>
                    <p class="text-xs text-[#757575] mt-1">
                        Asienta salidas o ingresos directos en la gaveta física de la sesión activa.
                    </p>
                </div>

                <form @submit.prevent="submitManualMovement" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Motivo / Categoría
                        </label>
                        <select
                            v-model="manualMovementForm.categoria_movimiento"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7]"
                        >
                            <template v-if="manualMovementForm.tipo === 'egreso'">
                                <option value="gasto_menor">Gasto Menor / Caja Chica (Insumos, limpieza, etc.)</option>
                                <option value="retiro_arqueo">Retiro de Efectivo / Remesa a Gerencia</option>
                                <option value="adelanto_personal">Adelanto Menor al Personal</option>
                            </template>
                            <template v-else>
                                <option value="aporte_caja">Aporte Extraordinario / Ingreso de Cambio</option>
                                <option value="reintegro">Reintegro de Gasto</option>
                            </template>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Monto (Gs.)
                        </label>
                        <input
                            v-model.number="manualMovementForm.monto"
                            type="number"
                            min="1"
                            step="any"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-sm font-bold text-[#1A1A1A] focus:border-[#221BE7]"
                            required
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Concepto / Justificación
                        </label>
                        <input
                            v-model="manualMovementForm.concepto"
                            type="text"
                            placeholder="Ej: Compra de agua mineral, remesa parcial a caja fuerte..."
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7]"
                            required
                        />
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5]"
                            @click="isManualMovementModalOpen = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="manualMovementForm.processing || manualMovementForm.monto <= 0"
                            class="rounded-xl bg-[#221BE7] px-5 py-2 text-xs font-bold text-white hover:bg-[#1b15be] disabled:opacity-50"
                        >
                            {{ manualMovementForm.processing ? 'Registrando...' : 'Registrar Movimiento' }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- ========================================== -->
        <!-- MODAL: SERVICIO RÁPIDO / VENTA AL PASO (POS) -->
        <!-- ========================================== -->
        <Modal :show="isQuickServiceModalOpen" max-width="full" @close="isQuickServiceModalOpen = false">
            <div class="p-6 space-y-4">
                <!-- Header del Modal -->
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between border-b border-[#E5E5E5] pb-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-lg font-bold text-[#1A1A1A]">
                                Servicio Rápido / Venta de Mostrador
                            </h2>
                            <span class="rounded-full bg-[#221BE7]/10 px-2.5 py-0.5 text-xs font-semibold text-[#221BE7]">
                                Terminal Rápida
                            </span>
                        </div>
                        <p class="text-xs text-[#757575] mt-0.5">
                            Búsqueda interactiva de servicios y cubiertas, asignación ágil de cliente y cobro en un solo paso.
                        </p>
                    </div>
                    <div v-if="sesionActiva" class="text-xs sm:text-right">
                        <span class="text-[#757575]">Sesión activa:</span>
                        <span class="font-bold text-[#1A1A1A] ml-1">{{ sesionActiva.caja?.nombre }}</span>
                    </div>
                </div>

                <form @submit.prevent="submitQuickService">
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

                        <!-- ============================================================== -->
                        <!-- COLUMNA IZQUIERDA: PRODUCTOS Y SERVICIOS BUSCADOS (7 cols)    -->
                        <!-- ============================================================== -->
                        <div class="lg:col-span-7 space-y-3">
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-bold uppercase tracking-wider text-[#1A1A1A] flex items-center gap-1.5">
                                    <AppIcon name="search" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                                    Productos y Servicios
                                </label>
                                <span class="text-xs text-[#757575]">
                                    {{ filteredCatalog.length }} disponibles
                                </span>
                            </div>

                            <!-- Buscador en tiempo real -->
                            <div class="relative">
                                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-[#757575]">
                                    <AppIcon name="search" class-name="h-4 w-4" />
                                </div>
                                <input
                                    v-model="catalogSearch"
                                    type="text"
                                    placeholder="Buscar por nombre, código, medida de cubierta, marca..."
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] pl-9 pr-8 py-2 text-xs text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white"
                                />
                                <button
                                    v-if="catalogSearch"
                                    type="button"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3 text-[#757575] hover:text-[#1A1A1A]"
                                    @click="catalogSearch = ''"
                                >
                                    <AppIcon name="x" class-name="h-4 w-4" />
                                </button>
                            </div>

                            <!-- Filtros rápidos (Pills) -->
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    class="rounded-lg px-2.5 py-1 text-xs font-semibold transition"
                                    :class="catalogFilter === 'todos' ? 'bg-[#221BE7] text-white' : 'bg-[#F5F5F5] text-[#757575] hover:text-[#1A1A1A] hover:bg-[#E5E5E5]'"
                                    @click="catalogFilter = 'todos'"
                                >
                                    Todos ({{ catalogItems.length }})
                                </button>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-semibold transition"
                                    :class="catalogFilter === 'servicios' ? 'bg-[#221BE7] text-white' : 'bg-[#F5F5F5] text-[#757575] hover:text-[#1A1A1A] hover:bg-[#E5E5E5]'"
                                    @click="catalogFilter = 'servicios'"
                                >
                                    <AppIcon name="wrench" class-name="h-3.5 w-3.5" />
                                    Servicios ({{ servicios.length }})
                                </button>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-semibold transition"
                                    :class="catalogFilter === 'productos' ? 'bg-[#221BE7] text-white' : 'bg-[#F5F5F5] text-[#757575] hover:text-[#1A1A1A] hover:bg-[#E5E5E5]'"
                                    @click="catalogFilter = 'productos'"
                                >
                                    <AppIcon name="package" class-name="h-3.5 w-3.5" />
                                    Cubiertas / Artículos ({{ productos.length }})
                                </button>
                            </div>

                            <!-- Lista con scroll de ítems encontrados -->
                            <div class="h-[490px] overflow-y-auto space-y-2 pr-1 rounded-xl border border-[#E5E5E5] bg-[#FAFAFA] p-2">
                                <div
                                    v-for="item in filteredCatalog"
                                    :key="`${item.tipo}-${item.id}`"
                                    class="group relative flex items-center justify-between rounded-xl border border-[#E5E5E5] bg-white p-3 shadow-none transition hover:border-[#221BE7] hover:shadow-sm cursor-pointer"
                                    @click="addItemToDraft(item)"
                                >
                                    <div class="flex items-center gap-3 min-w-0">
                                        <div
                                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl"
                                            :class="item.tipo === 'servicio' ? 'bg-[#221BE7]/10 text-[#221BE7]' : 'bg-emerald-100 text-emerald-700'"
                                        >
                                            <AppIcon :name="item.tipo === 'servicio' ? 'wrench' : 'package'" class-name="h-5 w-5" />
                                        </div>
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-2">
                                                <h4 class="text-xs font-bold text-[#1A1A1A] group-hover:text-[#221BE7] truncate">
                                                    {{ item.nombre }}
                                                </h4>
                                                <span
                                                    v-if="item.tipo === 'servicio'"
                                                    class="shrink-0 rounded bg-neutral-100 px-1.5 py-0.5 text-[10px] font-semibold text-[#757575]"
                                                >
                                                    Servicio
                                                </span>
                                                <span
                                                    v-else
                                                    class="shrink-0 rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700"
                                                >
                                                    Producto
                                                </span>
                                            </div>
                                            <div class="mt-0.5 flex items-center gap-2 text-[11px] text-[#757575]">
                                                <span v-if="item.codigo" class="font-mono text-neutral-500">[{{ item.codigo }}]</span>
                                                <span class="truncate">{{ item.subtitulo }}</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-3 shrink-0 ml-2">
                                        <div class="text-right">
                                            <div class="text-xs font-bold text-[#1A1A1A]">
                                                {{ formatGs(item.precio) }}
                                            </div>
                                            <div v-if="item.tipo === 'producto'" class="text-[10px]">
                                                <span v-if="item.stock && item.stock > 0" class="font-medium text-emerald-600">
                                                    Stock: {{ item.stock }}
                                                </span>
                                                <span v-else class="font-bold text-red-600">
                                                    Sin stock
                                                </span>
                                            </div>
                                            <div v-else class="text-[10px] text-[#757575]">
                                                Mano de obra
                                            </div>
                                        </div>

                                        <div class="flex items-center">
                                            <span
                                                v-if="getDraftItemQty(item.tipo, item.id) > 0"
                                                class="inline-flex items-center rounded-lg bg-[#221BE7] px-2 py-1 text-[11px] font-bold text-white shadow-sm"
                                                title="Unidades seleccionadas en el carrito"
                                            >
                                                x{{ getDraftItemQty(item.tipo, item.id) }}
                                            </span>
                                            <button
                                                v-else
                                                type="button"
                                                class="flex h-7 w-7 items-center justify-center rounded-lg border border-[#E5E5E5] bg-[#F5F5F5] text-[#1A1A1A] transition hover:bg-[#221BE7] hover:border-[#221BE7] hover:text-white"
                                                title="Agregar al carrito"
                                                @click.stop="addItemToDraft(item)"
                                            >
                                                <AppIcon name="plus" class-name="h-4 w-4" />
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <div v-if="filteredCatalog.length === 0" class="flex flex-col items-center justify-center py-16 text-center text-[#757575]">
                                    <AppIcon name="search" class-name="h-10 w-10 text-neutral-300 mb-2" />
                                    <p class="text-xs font-semibold text-[#1A1A1A]">No se encontraron coincidencias</p>
                                    <p class="text-[11px] text-[#757575] mt-1">Prueba con otro término o limpia el buscador.</p>
                                </div>
                            </div>
                        </div>

                        <!-- ============================================================== -->
                        <!-- COLUMNA DERECHA: CLIENTE (ARRIBA) + CARRITO (ABAJO) (5 cols)   -->
                        <!-- ============================================================== -->
                        <div class="lg:col-span-5 space-y-4 flex flex-col">

                            <!-- DERECHA ARRIBA: BUSCAR Y SELECCIONAR AL CLIENTE -->
                            <div class="rounded-xl border border-[#E5E5E5] bg-[#FAFAFA] p-3.5 space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold uppercase tracking-wider text-[#1A1A1A] flex items-center gap-1.5">
                                        <AppIcon name="user" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                                        Cliente
                                    </span>
                                    <button
                                        v-if="!isWalkIn || selectedClient"
                                        type="button"
                                        class="text-[11px] font-semibold text-[#221BE7] hover:underline"
                                        @click="selectClient(null)"
                                    >
                                        Pasar a Consumidor Final
                                    </button>
                                </div>

                                <!-- Tarjeta de Cliente Específico Seleccionado -->
                                <div
                                    v-if="selectedClient"
                                    class="flex items-center justify-between rounded-xl border border-[#221BE7]/30 bg-[#221BE7]/5 p-2.5"
                                >
                                    <div class="min-w-0 pr-2">
                                        <p class="text-xs font-bold text-[#1A1A1A] truncate">
                                            {{ selectedClient.nombre_razon_social }}
                                        </p>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-2 text-[10px] text-[#757575]">
                                            <span v-if="selectedClient.ruc_ci">RUC/CI: {{ selectedClient.ruc_ci }}</span>
                                            <span v-if="selectedClient.telefono">Tel: {{ selectedClient.telefono }}</span>
                                            <span
                                                v-if="Number(selectedClient.saldo_pendiente_cache || 0) > 0"
                                                class="font-semibold text-amber-600"
                                            >
                                                Deuda: {{ formatGs(selectedClient.saldo_pendiente_cache) }}
                                            </span>
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        class="rounded-lg p-1 text-[#757575] hover:bg-neutral-200 hover:text-[#1A1A1A]"
                                        title="Cambiar cliente"
                                        @click="selectClient(null)"
                                    >
                                        <AppIcon name="x" class-name="h-4 w-4" />
                                    </button>
                                </div>

                                <!-- Tarjeta de Consumidor Final Activo -->
                                <div
                                    v-else-if="isWalkIn"
                                    class="flex items-center justify-between rounded-xl border border-[#E5E5E5] bg-white p-2.5"
                                >
                                    <div class="flex items-center gap-2">
                                        <div class="flex h-7 w-7 items-center justify-center rounded-lg bg-neutral-100 text-[#757575]">
                                            <AppIcon name="users" class-name="h-4 w-4" />
                                        </div>
                                        <div>
                                            <p class="text-xs font-bold text-[#1A1A1A]">Consumidor Final / Al Paso</p>
                                            <p class="text-[10px] text-[#757575]">Venta directa sin registro previo</p>
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        class="rounded-lg border border-[#E5E5E5] px-2.5 py-1 text-[11px] font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5]"
                                        @click="isWalkIn = false"
                                    >
                                        Buscar cliente
                                    </button>
                                </div>

                                <!-- Buscador de Clientes en Tiempo Real -->
                                <div v-if="!selectedClient && !isWalkIn" class="relative">
                                    <div class="relative">
                                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-[#757575]">
                                            <AppIcon name="search" class-name="h-3.5 w-3.5" />
                                        </div>
                                        <input
                                            v-model="clientSearchQuery"
                                            type="text"
                                            autofocus
                                            placeholder="Escribe nombre, RUC o teléfono..."
                                            class="w-full rounded-xl border border-[#E5E5E5] bg-white pl-8 pr-8 py-1.5 text-xs text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7]"
                                            @focus="showClientDropdown = true"
                                            @blur="onClientBlur"
                                        />
                                        <button
                                            v-if="!clientSearchQuery"
                                            type="button"
                                            class="absolute inset-y-0 right-0 flex items-center pr-2.5 text-[#757575] hover:text-[#221BE7] transition"
                                            title="Actualizar lista de clientes"
                                            :disabled="isRefreshingClients"
                                            @click="refreshClients"
                                        >
                                            <AppIcon
                                                name="refresh-cw"
                                                class-name="h-3.5 w-3.5"
                                                :class="{ 'animate-spin': isRefreshingClients }"
                                            />
                                        </button>
                                        <button
                                            v-else
                                            type="button"
                                            class="absolute inset-y-0 right-0 flex items-center pr-2.5 text-[#757575] hover:text-[#1A1A1A]"
                                            @click="isWalkIn = true; clientSearchQuery = ''"
                                        >
                                            <AppIcon name="x" class-name="h-3.5 w-3.5" />
                                        </button>
                                    </div>

                                    <!-- Desplegable con resultados de clientes -->
                                    <div
                                        v-if="showClientDropdown && filteredClientOptions.length > 0"
                                        class="absolute left-0 right-0 top-full z-30 mt-1 max-h-56 overflow-y-auto rounded-xl border border-[#E5E5E5] bg-white p-1 shadow-lg divide-y divide-[#E5E5E5]"
                                    >
                                        <button
                                            v-for="c in filteredClientOptions"
                                            :key="c.id"
                                            type="button"
                                            class="flex w-full items-center justify-between rounded-lg px-2.5 py-1.5 text-left text-xs hover:bg-[#F5F5F5] transition"
                                            @mousedown.prevent="selectClient(c)"
                                        >
                                            <div class="truncate">
                                                <p class="font-bold text-[#1A1A1A]">{{ c.nombre_razon_social }}</p>
                                                <p class="text-[10px] text-[#757575]">
                                                    RUC/CI: {{ c.ruc_ci || 'S/N' }} <span v-if="c.telefono">· Tel: {{ c.telefono }}</span>
                                                </p>
                                            </div>
                                            <span class="text-[11px] font-semibold text-[#221BE7] shrink-0 ml-2">Seleccionar</span>
                                        </button>

                                        <!-- Opción al pie para registrar nuevo cliente con modal abierto -->
                                        <div class="p-1 pt-1.5">
                                            <a
                                                :href="registerClientUrl"
                                                target="_blank"
                                                class="flex w-full items-center justify-center gap-1.5 rounded-lg border border-dashed border-[#221BE7]/30 bg-[#221BE7]/5 py-1.5 text-center text-[11px] font-bold text-[#221BE7] hover:bg-[#221BE7]/10 transition"
                                                @mousedown.prevent="goToRegisterClient"
                                            >
                                                <AppIcon name="user-plus" class-name="h-3.5 w-3.5" />
                                                <span>+ Registrar otro cliente (nueva ventana)</span>
                                            </a>
                                        </div>
                                    </div>

                                    <!-- Si no se encontró ningún cliente -->
                                    <div
                                        v-else-if="showClientDropdown && clientSearchQuery.trim().length > 0"
                                        class="absolute left-0 right-0 top-full z-30 mt-1 rounded-xl border border-[#E5E5E5] bg-white p-3.5 shadow-lg"
                                    >
                                        <div class="text-center space-y-2.5">
                                            <div class="flex items-center justify-center gap-1.5 text-xs text-[#757575]">
                                                <AppIcon name="alert-triangle" class-name="h-4 w-4 text-amber-500" />
                                                <span>No se encontró ningún cliente para:</span>
                                            </div>
                                            <p class="text-xs font-bold text-[#1A1A1A] break-words">
                                                "{{ clientSearchQuery }}"
                                            </p>
                                            <div class="pt-1.5 border-t border-[#E5E5E5] space-y-2">
                                                <a
                                                    :href="registerClientUrl"
                                                    target="_blank"
                                                    class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-[#221BE7] px-3 py-2 text-xs font-bold text-white hover:bg-[#1a15ba] transition shadow-xs"
                                                    @mousedown.prevent="goToRegisterClient"
                                                >
                                                    <AppIcon name="user-plus" class-name="h-4 w-4" />
                                                    <span>Ir a registrar cliente</span>
                                                </a>
                                                <p class="text-[10px] text-[#757575]">
                                                    Se abrirá en otra pestaña con el formulario listo sin perder los datos de esta venta. Al guardar, vuelve aquí y se actualizará automáticamente.
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Vehículo (Opcional) -->
                                <div class="border-t border-[#E5E5E5] pt-2">
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="text-[10px] font-bold uppercase tracking-wider text-[#757575] flex items-center gap-1">
                                            <AppIcon name="car" class-name="h-3 w-3" />
                                            Vehículo / Chapa (Opcional)
                                        </label>
                                        <span v-if="selectedVehicle" class="text-[10px] font-bold text-[#221BE7]">
                                            {{ selectedVehicle.patente }}
                                        </span>
                                    </div>

                                    <!-- Si el cliente seleccionado tiene vehículos registrados -->
                                    <div v-if="selectedClient && clientVehicles.length > 0" class="flex flex-wrap gap-1.5">
                                        <button
                                            v-for="v in clientVehicles"
                                            :key="v.id"
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-[11px] font-medium transition"
                                            :class="selectedVehicle?.id === v.id ? 'bg-[#221BE7] text-white' : 'bg-white border border-[#E5E5E5] text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                                            @click="selectVehicle(selectedVehicle?.id === v.id ? null : v)"
                                        >
                                            <span>🚗 {{ v.patente }}</span>
                                            <span class="text-[10px] opacity-75">({{ v.modelo }})</span>
                                        </button>
                                    </div>

                                    <!-- Si hay un vehículo seleccionado no perteneciente a lista directa -->
                                    <div v-else-if="selectedVehicle" class="flex items-center justify-between rounded-lg bg-white border border-[#E5E5E5] px-2.5 py-1 text-xs">
                                        <span>🚗 {{ selectedVehicle.patente }} — {{ selectedVehicle.modelo }}</span>
                                        <button type="button" class="text-[#757575] hover:text-[#1A1A1A]" @click="selectVehicle(null)">
                                            &times;
                                        </button>
                                    </div>

                                    <!-- Buscador de Vehículos general -->
                                    <div v-else class="relative">
                                        <input
                                            v-model="vehicleSearchQuery"
                                            type="text"
                                            placeholder="Buscar chapa o modelo..."
                                            class="w-full rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1 text-xs text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7]"
                                            @focus="showVehicleDropdown = true"
                                            @blur="onVehicleBlur"
                                        />
                                        <div
                                            v-if="showVehicleDropdown && filteredVehicleOptions.length > 0"
                                            class="absolute left-0 right-0 top-full z-30 mt-1 max-h-36 overflow-y-auto rounded-lg border border-[#E5E5E5] bg-white p-1 shadow-md divide-y divide-[#E5E5E5]"
                                        >
                                            <button
                                                v-for="v in filteredVehicleOptions"
                                                :key="v.id"
                                                type="button"
                                                class="flex w-full items-center justify-between rounded px-2 py-1 text-left text-xs hover:bg-[#F5F5F5] transition"
                                                @mousedown.prevent="selectVehicle(v)"
                                            >
                                                <span class="font-bold text-[#1A1A1A]">{{ v.patente }}</span>
                                                <span class="text-[11px] text-[#757575]">{{ v.modelo }}</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- DERECHA ABAJO: PRODUCTOS O SERVICIOS SELECCIONADOS (CARRITO) -->
                            <div class="rounded-xl border border-[#E5E5E5] bg-white p-4 space-y-3 flex-1 flex flex-col justify-between shadow-none">
                                <div>
                                    <div class="flex items-center justify-between pb-2 border-b border-[#E5E5E5]">
                                        <span class="text-xs font-bold uppercase tracking-wider text-[#1A1A1A] flex items-center gap-1.5">
                                            <AppIcon name="shopping-cart" class-name="h-4 w-4 text-[#221BE7]" />
                                            Ítems Seleccionados
                                            <span class="rounded-full bg-neutral-900 px-2 py-0.5 text-[10px] font-bold text-white">
                                                {{ quickDraftItems.length }}
                                            </span>
                                        </span>
                                        <button
                                            v-if="quickDraftItems.length > 0"
                                            type="button"
                                            class="text-[11px] font-semibold text-red-600 hover:underline"
                                            @click="quickDraftItems = []"
                                        >
                                            Vaciar
                                        </button>
                                    </div>

                                    <!-- Listado de Ítems en el Carrito -->
                                    <div v-if="quickDraftItems.length > 0" class="max-h-[240px] overflow-y-auto space-y-2 pt-2 pr-1">
                                        <div
                                            v-for="(it, i) in quickDraftItems"
                                            :key="`${it.tipo_item}-${it.id}`"
                                            class="flex items-center justify-between rounded-lg border border-[#E5E5E5] bg-[#FAFAFA] p-2.5"
                                        >
                                            <div class="min-w-0 pr-2 flex-1">
                                                <p class="text-xs font-bold text-[#1A1A1A] truncate">{{ it.nombre }}</p>
                                                <div class="text-[10px] text-[#757575] flex items-center gap-1.5 flex-wrap">
                                                    <span>{{ it.tipo_item === 'servicio' ? 'Servicio' : 'Producto' }}</span>
                                                    <span v-if="it.codigo">· {{ it.codigo }}</span>
                                                </div>
                                            </div>

                                            <div class="flex items-center gap-2.5 shrink-0">
                                                <!-- Control de Cantidad -->
                                                <div class="flex items-center rounded-lg border border-[#E5E5E5] bg-white">
                                                    <button
                                                        type="button"
                                                        class="px-2 py-1 text-xs font-bold text-[#757575] hover:text-[#1A1A1A]"
                                                        @click="updateDraftQty(i, -1)"
                                                    >
                                                        -
                                                    </button>
                                                    <span class="w-6 text-center text-xs font-bold text-[#1A1A1A]">
                                                        {{ it.cantidad }}
                                                    </span>
                                                    <button
                                                        type="button"
                                                        class="px-2 py-1 text-xs font-bold text-[#757575] hover:text-[#1A1A1A]"
                                                        @click="updateDraftQty(i, 1)"
                                                    >
                                                        +
                                                    </button>
                                                </div>

                                                <!-- Precio Editable (Clic para cambiar) -->
                                                <div class="w-28 text-right">
                                                    <template v-if="!it.is_editing_price">
                                                        <button
                                                            v-if="(it.descuento_monto || 0) === 0"
                                                            type="button"
                                                            class="group inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-xs font-bold text-[#1A1A1A] hover:bg-neutral-100 hover:text-[#221BE7] border border-transparent transition"
                                                            title="Clic para cambiar precio"
                                                            @click="startEditQuickItemPrice(it)"
                                                        >
                                                            <span>{{ formatGs(it.cantidad * it.precio) }}</span>
                                                            <AppIcon name="edit" class-name="h-2.5 w-2.5 text-neutral-400 opacity-60 group-hover:opacity-100 transition" />
                                                        </button>

                                                        <div v-else class="flex flex-col items-end">
                                                            <button
                                                                type="button"
                                                                class="group inline-flex items-center gap-1 rounded-md bg-emerald-50 border border-emerald-300 px-1.5 py-0.5 text-xs font-extrabold text-emerald-700 hover:bg-emerald-100 transition"
                                                                title="Clic para modificar nuevo precio"
                                                                @click="startEditQuickItemPrice(it)"
                                                            >
                                                                <span>{{ formatGs(it.cantidad * (it.precio - it.descuento_monto)) }}</span>
                                                                <AppIcon name="edit" class-name="h-2.5 w-2.5 text-emerald-600 opacity-60 group-hover:opacity-100" />
                                                            </button>
                                                            <div class="flex items-center gap-1 text-[10px] text-[#757575] mt-0.5">
                                                                <span class="line-through text-neutral-400 font-medium" title="Precio original">
                                                                    {{ formatGs(it.cantidad * it.precio) }}
                                                                </span>
                                                                <button
                                                                    type="button"
                                                                    class="text-neutral-400 hover:text-red-600 transition"
                                                                    title="Restablecer precio original"
                                                                    @click="resetQuickItemPrice(it)"
                                                                >
                                                                    <AppIcon name="x" class-name="h-2.5 w-2.5" />
                                                                </button>
                                                            </div>
                                                        </div>
                                                    </template>

                                                    <!-- Modo Edición en Línea -->
                                                    <div v-else class="flex flex-col items-end">
                                                        <div class="flex items-center gap-1">
                                                            <input
                                                                :id="`quick-price-input-${it.tipo_item}-${it.id}`"
                                                                v-model.number="it.temp_nuevo_precio"
                                                                type="number"
                                                                min="0"
                                                                :max="it.precio"
                                                                step="1000"
                                                                placeholder="Nuevo precio"
                                                                class="w-20 rounded border border-[#221BE7] bg-white px-1.5 py-0.5 text-xs text-right font-bold text-[#1A1A1A] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                                                @keydown.enter.prevent="saveQuickItemPrice(it)"
                                                                @keydown.esc.prevent="cancelEditQuickItemPrice(it)"
                                                            />
                                                            <button
                                                                type="button"
                                                                class="p-0.5 text-emerald-600 hover:bg-emerald-100 rounded transition"
                                                                title="Guardar nuevo precio"
                                                                @click="saveQuickItemPrice(it)"
                                                            >
                                                                <AppIcon name="check" class-name="h-3.5 w-3.5" />
                                                            </button>
                                                            <button
                                                                type="button"
                                                                class="p-0.5 text-neutral-400 hover:bg-neutral-200 rounded transition"
                                                                title="Cancelar"
                                                                @click="cancelEditQuickItemPrice(it)"
                                                            >
                                                                <AppIcon name="x" class-name="h-3.5 w-3.5" />
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Quitar Ítem -->
                                                <button
                                                    type="button"
                                                    class="text-neutral-400 hover:text-red-600 transition p-1"
                                                    title="Eliminar ítem"
                                                    @click="removeQuickDraftItem(i)"
                                                >
                                                    <AppIcon name="trash" class-name="h-4 w-4" />
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Estado Vacío -->
                                    <div v-else class="flex flex-col items-center justify-center py-10 text-center text-[#757575]">
                                        <AppIcon name="shopping-cart" class-name="h-8 w-8 text-neutral-300 mb-1.5" />
                                        <p class="text-xs font-bold text-[#1A1A1A]">Carrito vacío</p>
                                        <p class="text-[11px] text-[#757575] mt-0.5">
                                            Haz clic en los servicios o productos a la izquierda para agregarlos aquí.
                                        </p>
                                    </div>
                                </div>

                                <!-- Resumen Financiero y Opciones de Cobro (Limpio y directo) -->
                                <div class="space-y-3 border-t border-[#E5E5E5] pt-3">
                                    <!-- Fila Hero del Total + Ajustes de Descuento -->
                                    <div class="rounded-xl bg-[#221BE7]/5 border border-[#221BE7]/20 p-3.5 flex items-center justify-between">
                                        <div>
                                            <span class="text-[10px] font-bold uppercase tracking-wider text-[#757575] block">Total a Cobrar</span>
                                            <div class="flex items-baseline gap-2 mt-0.5">
                                                <!-- Modo Lectura: Clic en el total para editarlo -->
                                                <button
                                                    v-if="!isEditingQuickTotal"
                                                    type="button"
                                                    class="group inline-flex items-baseline gap-1 text-2xl font-black text-[#221BE7] font-mono hover:opacity-85 transition text-left"
                                                    title="Clic para fijar nuevo total directamente"
                                                    @click="startEditQuickTotal"
                                                >
                                                    <span>{{ formatGs(quickTotalDraft) }}</span>
                                                    <AppIcon name="edit" class-name="h-3 w-3 text-neutral-400 group-hover:text-[#221BE7] opacity-50 group-hover:opacity-100" />
                                                </button>

                                                <!-- Modo Edición: Input para fijar nuevo total -->
                                                <div v-else class="flex items-center gap-1">
                                                    <input
                                                        id="quick-total-input"
                                                        v-model.number="tempQuickTotalInput"
                                                        type="number"
                                                        min="0"
                                                        :max="quickSubtotalBruto"
                                                        step="1000"
                                                        placeholder="Nuevo total"
                                                        class="w-32 rounded-lg border border-[#221BE7] bg-white px-2 py-1 text-base text-left font-black text-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                                        @keydown.enter.prevent="saveQuickTotal"
                                                        @keydown.esc.prevent="isEditingQuickTotal = false"
                                                    />
                                                    <button
                                                        type="button"
                                                        class="p-1 text-emerald-600 hover:bg-emerald-100 rounded transition"
                                                        title="Aplicar nuevo total"
                                                        @click="saveQuickTotal"
                                                    >
                                                        <AppIcon name="check" class-name="h-4 w-4" />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        class="p-1 text-neutral-400 hover:bg-neutral-200 rounded transition"
                                                        title="Cancelar"
                                                        @click="isEditingQuickTotal = false"
                                                    >
                                                        <AppIcon name="x" class-name="h-4 w-4" />
                                                    </button>
                                                </div>

                                                <span v-if="quickTotalDescuento > 0" class="text-xs line-through text-neutral-400 font-medium">
                                                    {{ formatGs(quickSubtotalBruto) }}
                                                </span>
                                            </div>
                                        </div>

                                        <!-- Ajustes rápidos de descuento (%) -->
                                        <div class="flex items-center gap-1">
                                            <button
                                                type="button"
                                                class="rounded-lg px-2 py-1 font-bold text-xs bg-white border border-[#E5E5E5] text-[#1A1A1A] hover:bg-neutral-100 transition shadow-2xs"
                                                title="Aplicar 5% de descuento al total"
                                                @click="applyQuickTotalDiscount(5, true)"
                                            >
                                                -5%
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded-lg px-2 py-1 font-bold text-xs bg-white border border-[#E5E5E5] text-[#1A1A1A] hover:bg-neutral-100 transition shadow-2xs"
                                                title="Aplicar 10% de descuento al total"
                                                @click="applyQuickTotalDiscount(10, true)"
                                            >
                                                -10%
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded-lg px-2 py-1 font-bold text-xs bg-white border border-[#E5E5E5] text-[#1A1A1A] hover:bg-neutral-100 transition shadow-2xs"
                                                title="Aplicar 15% de descuento al total"
                                                @click="applyQuickTotalDiscount(15, true)"
                                            >
                                                -15%
                                            </button>
                                            <button
                                                v-if="quickTotalDescuento > 0"
                                                type="button"
                                                class="rounded-lg px-2 py-1 font-bold text-xs text-red-600 bg-red-50 border border-red-200 hover:bg-red-100 transition"
                                                title="Quitar descuentos"
                                                @click="applyQuickTotalDiscount(0, false)"
                                            >
                                                ✕ Quitar
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Selección Directa de Medio de Pago -->
                                    <div v-if="sesionActiva && quickCobrarAhora" class="space-y-1.5">
                                        <div class="flex items-center justify-between">
                                            <label class="text-[10px] font-bold uppercase tracking-wider text-[#757575]">
                                                Medio de Pago
                                            </label>
                                            <button
                                                v-if="selectedClient?.permite_cuenta_corriente"
                                                type="button"
                                                class="text-[11px] font-bold text-[#221BE7] hover:underline"
                                                @click="quickServiceForm.tipo_facturacion = quickServiceForm.tipo_facturacion === 'acumular' ? 'no_facturar' : 'acumular'"
                                            >
                                                {{ quickServiceForm.tipo_facturacion === 'acumular' ? '💵 Cambiar a Cobro en Caja' : '📁 A Cuenta Corriente' }}
                                            </button>
                                        </div>

                                        <div v-if="quickServiceForm.tipo_facturacion === 'acumular'" class="rounded-lg border border-blue-200 bg-blue-50 p-2 text-xs text-blue-900 flex items-center justify-between">
                                            <span class="font-medium">Se acumula a la cuenta de <strong>{{ selectedClient?.nombre_razon_social }}</strong>.</span>
                                            <button type="button" @click="quickServiceForm.tipo_facturacion = 'no_facturar'" class="text-blue-700 hover:underline font-bold text-[11px]">Volver a Caja</button>
                                        </div>

                                        <div v-else class="grid grid-cols-5 gap-1.5">
                                            <button
                                                type="button"
                                                class="rounded-lg py-1.5 text-xs font-bold transition text-center"
                                                :class="quickMetodoPago === 'efectivo' ? 'bg-[#221BE7] text-white shadow-2xs' : 'bg-white border border-[#E5E5E5] text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                                                @click="quickMetodoPago = 'efectivo'"
                                            >
                                                Efectivo
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded-lg py-1.5 text-xs font-bold transition text-center"
                                                :class="quickMetodoPago === 'pos_debito' ? 'bg-[#221BE7] text-white shadow-2xs' : 'bg-white border border-[#E5E5E5] text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                                                @click="quickMetodoPago = 'pos_debito'"
                                            >
                                                Débito
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded-lg py-1.5 text-xs font-bold transition text-center"
                                                :class="quickMetodoPago === 'pos_credito' ? 'bg-[#221BE7] text-white shadow-2xs' : 'bg-white border border-[#E5E5E5] text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                                                @click="quickMetodoPago = 'pos_credito'"
                                            >
                                                Crédito
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded-lg py-1.5 text-xs font-bold transition text-center"
                                                :class="quickMetodoPago === 'transferencia' ? 'bg-[#221BE7] text-white shadow-2xs' : 'bg-white border border-[#E5E5E5] text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                                                @click="quickMetodoPago = 'transferencia'"
                                            >
                                                Transf.
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded-lg py-1.5 text-xs font-bold transition text-center"
                                                :class="quickMetodoPago === 'qr' ? 'bg-[#221BE7] text-white shadow-2xs' : 'bg-white border border-[#E5E5E5] text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                                                @click="quickMetodoPago = 'qr'"
                                            >
                                                QR
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Errores de validación Servicio Rápido -->
                                    <div
                                        v-if="Object.keys(quickServiceForm.errors).length > 0"
                                        class="rounded-xl border border-red-200 bg-red-50 p-3 text-xs text-red-700 space-y-1"
                                    >
                                        <p v-for="(errMsg, errKey) in quickServiceForm.errors" :key="errKey" class="font-medium">
                                            {{ errMsg }}
                                        </p>
                                    </div>

                                    <!-- Botones de Acción -->
                                    <div class="flex items-center justify-end gap-3 pt-2">
                                        <button
                                            type="button"
                                            class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5]"
                                            @click="isQuickServiceModalOpen = false"
                                        >
                                            Cancelar
                                        </button>
                                        <button
                                            type="submit"
                                            :disabled="quickServiceForm.processing || quickDraftItems.length === 0"
                                            class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-6 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-[#1b15be] disabled:opacity-50 transition"
                                        >
                                            <AppIcon name="check" class-name="h-4 w-4" />
                                            <span v-if="!quickCobrarAhora">
                                                {{ quickServiceForm.processing ? 'Emitiendo...' : 'Emitir Orden' }}
                                            </span>
                                            <span v-else-if="quickServiceForm.tipo_facturacion === 'acumular'">
                                                {{ quickServiceForm.processing ? 'Acumulando...' : 'Confirmar a Cta. Cte.' }}
                                            </span>
                                            <span v-else>
                                                {{ quickServiceForm.processing ? 'Cobrando...' : 'Confirmar Cobro' }}
                                            </span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- ======================================================== -->
        <!-- MODAL: RESUMEN POST-COBRO (FACTURAR / ACUMULAR / NO FACTURAR) -->
        <!-- ======================================================== -->
        <Modal :show="isPostCobroModalOpen" max-width="2xl" @close="closePostCobroModal">
            <div v-if="postCobroInfo" class="p-6 space-y-5">
                <!-- Encabezado con estado de éxito -->
                <div class="flex items-start justify-between border-b border-[#E5E5E5] pb-4">
                    <div class="flex items-center gap-3">
                        <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-600 shadow-xs">
                            <AppIcon name="check-circle" class-name="h-6 w-6" />
                        </div>
                        <div>
                            <h2 class="text-base font-extrabold text-[#1A1A1A]">
                                ¡Cobro Registrado con Éxito!
                            </h2>
                            <p class="text-xs text-[#757575] mt-0.5">
                                El cobro ha ingresado a la sesión de caja activa y se generó el Recibo Oficial.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="rounded-xl p-1 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#1A1A1A] transition"
                        @click="closePostCobroModal"
                    >
                        <AppIcon name="x" class-name="h-5 w-5" />
                    </button>
                </div>

                <!-- Resumen Financiero y Recibo Oficial -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-[#F5F5F5] p-4 text-xs space-y-3">
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div>
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-[#757575]">
                                Recibo Oficial N°
                            </span>
                            <span class="font-mono text-sm font-extrabold text-[#221BE7]">
                                #{{ postCobroInfo.numero_recibo }}
                            </span>
                        </div>
                        <div>
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-[#757575]">
                                Monto Cobrado
                            </span>
                            <span class="font-mono text-sm font-extrabold text-emerald-700">
                                {{ formatGs(postCobroInfo.monto_total) }}
                            </span>
                        </div>
                        <div>
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-[#757575]">
                                Cliente
                            </span>
                            <span class="font-bold text-[#1A1A1A] truncate block" :title="postCobroInfo.cliente_nombre">
                                {{ postCobroInfo.cliente_nombre }}
                            </span>
                            <span class="text-[10px] text-[#757575] font-mono">
                                RUC: {{ postCobroInfo.cliente_ruc }}
                            </span>
                        </div>
                        <div>
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-[#757575]">
                                Orden Asociada
                            </span>
                            <span class="font-mono text-xs font-bold text-[#1A1A1A]">
                                {{ postCobroInfo.numero_orden ? `#${postCobroInfo.numero_orden}` : 'Servicio / Cobro' }}
                            </span>
                        </div>
                    </div>

                    <!-- Botón rápido para imprimir recibo oficial -->
                    <div class="border-t border-[#E5E5E5] pt-2.5 flex items-center justify-between">
                        <span class="text-[11px] text-[#757575]">
                            Comprobante interno de caja listo para entrega o archivo:
                        </span>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs font-bold text-[#1A1A1A] hover:bg-[#E5E5E5]/50 transition shadow-xs"
                            @click="printReceipt(postCobroInfo.cobro_id)"
                        >
                            <AppIcon name="receipt" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                            <span>Imprimir Recibo de Dinero</span>
                        </button>
                    </div>
                </div>

                <!-- Opciones de Facturación / Acumulación / Finalizar -->
                <div class="space-y-3">
                    <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                        ¿Qué deseas hacer ahora con este cobro? *
                    </label>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <!-- Opción 1: Facturar Ahora -->
                        <button
                            type="button"
                            class="flex flex-col items-start p-3 rounded-xl border text-left transition relative"
                            :class="postCobroActionChoice === 'facturar' ? 'border-[#221BE7] bg-[#221BE7]/5 text-[#221BE7] ring-2 ring-[#221BE7]/20 shadow-xs' : 'border-[#E5E5E5] bg-white text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                            @click="postCobroActionChoice = 'facturar'"
                        >
                            <div class="flex items-center justify-between w-full">
                                <span class="font-bold text-xs">🧾 Facturar Ahora</span>
                                <span v-if="postCobroActionChoice === 'facturar'" class="h-2 w-2 rounded-full bg-[#221BE7]"></span>
                            </div>
                            <p class="text-[11px] text-[#757575] mt-1 leading-snug">
                                Emitir e imprimir Factura Legal física preimpresa SET.
                            </p>
                            <span class="mt-2 text-[10px] font-mono font-bold text-[#221BE7] bg-white px-2 py-0.5 rounded border border-[#221BE7]/20">
                                N° {{ postCobroNumeroFacturaVisual }}
                            </span>
                        </button>

                        <!-- Opción 2: Dejar Acumulado -->
                        <button
                            type="button"
                            class="flex flex-col items-start p-3 rounded-xl border text-left transition relative"
                            :class="postCobroActionChoice === 'acumular' ? 'border-blue-600 bg-blue-50 text-blue-900 ring-2 ring-blue-500/20 shadow-xs' : 'border-[#E5E5E5] bg-white text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                            @click="postCobroActionChoice = 'acumular'"
                        >
                            <div class="flex items-center justify-between w-full">
                                <span class="font-bold text-xs">📁 Dejar Acumulado</span>
                                <span v-if="postCobroActionChoice === 'acumular'" class="h-2 w-2 rounded-full bg-blue-600"></span>
                            </div>
                            <p class="text-[11px] text-[#757575] mt-1 leading-snug">
                                Para facturar a fin de mes o cuando el cliente lo requiera.
                            </p>
                            <span class="mt-2 text-[10px] font-bold text-blue-700 bg-white px-2 py-0.5 rounded border border-blue-200">
                                Módulo Facturación
                            </span>
                        </button>

                        <!-- Opción 3: No Facturar (Solo Recibo) -->
                        <button
                            type="button"
                            class="flex flex-col items-start p-3 rounded-xl border text-left transition relative"
                            :class="postCobroActionChoice === 'nada' ? 'border-neutral-800 bg-neutral-100 text-neutral-900 ring-2 ring-neutral-400/20 shadow-xs' : 'border-[#E5E5E5] bg-white text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                            @click="postCobroActionChoice = 'nada'"
                        >
                            <div class="flex items-center justify-between w-full">
                                <span class="font-bold text-xs">🚫 No Facturar</span>
                                <span v-if="postCobroActionChoice === 'nada'" class="h-2 w-2 rounded-full bg-neutral-800"></span>
                            </div>
                            <p class="text-[11px] text-[#757575] mt-1 leading-snug">
                                Operación cerrada solo con el Recibo Oficial de caja.
                            </p>
                            <span class="mt-2 text-[10px] font-bold text-neutral-600 bg-white px-2 py-0.5 rounded border border-[#E5E5E5]">
                                Solo Recibo
                            </span>
                        </button>
                    </div>
                </div>

                <!-- CONTENIDO SEGÚN LA ELECCIÓN -->

                <!-- Panel 1: Emisión Inmediata de Factura -->
                <div v-if="postCobroActionChoice === 'facturar'" class="rounded-xl border border-[#221BE7]/25 bg-[#221BE7]/5 p-4 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-[#221BE7]/15 pb-2.5">
                        <div>
                            <span class="text-[10px] font-bold uppercase tracking-wider text-[#757575]">
                                Próximo Comprobante Preimpreso a Emitir
                            </span>
                            <p class="font-mono text-base font-extrabold text-[#221BE7]">
                                Factura N° {{ postCobroNumeroFacturaVisual }}
                            </p>
                        </div>
                        <div class="text-xs text-[#757575] sm:text-right">
                            <span>Timbrado SET: <strong class="text-[#1A1A1A]">{{ postCobroInvoiceForm.timbrado }}</strong></span>
                            <span class="block text-[11px] text-[#757575]">Verifica que coincida exactamente con tu talonario físico.</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 text-xs">
                        <div class="sm:col-span-3">
                            <label class="block text-[10px] font-bold uppercase text-[#757575] mb-1">Timbrado</label>
                            <input
                                v-model="postCobroInvoiceForm.timbrado"
                                type="text"
                                placeholder="8 dígitos"
                                class="w-full rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1.5 font-mono text-xs text-[#1A1A1A] focus:border-[#221BE7]"
                                required
                            />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[10px] font-bold uppercase text-[#757575] mb-1">Establec.</label>
                            <input
                                v-model="postCobroInvoiceForm.establecimiento"
                                type="text"
                                maxlength="3"
                                class="w-full rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1.5 font-mono text-center text-xs text-[#1A1A1A] focus:border-[#221BE7]"
                                required
                            />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[10px] font-bold uppercase text-[#757575] mb-1">Punto Exp.</label>
                            <input
                                v-model="postCobroInvoiceForm.punto_expedicion"
                                type="text"
                                maxlength="3"
                                class="w-full rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1.5 font-mono text-center text-xs text-[#1A1A1A] focus:border-[#221BE7]"
                                required
                            />
                        </div>
                        <div class="sm:col-span-5">
                            <label class="block text-[10px] font-bold uppercase text-[#757575] mb-1">Número Factura</label>
                            <input
                                v-model="postCobroInvoiceForm.numero_factura"
                                type="text"
                                maxlength="7"
                                class="w-full rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1.5 font-mono font-bold text-xs text-[#221BE7] focus:border-[#221BE7]"
                                required
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs pt-1">
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-[#757575] mb-1">Razón Social Impresa</label>
                            <input
                                v-model="postCobroInvoiceForm.razon_social_impresa"
                                type="text"
                                placeholder="Nombre o Razón Social"
                                class="w-full rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7]"
                                required
                            />
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-[#757575] mb-1">RUC / C.I. Impreso</label>
                            <input
                                v-model="postCobroInvoiceForm.ruc_ci_impreso"
                                type="text"
                                placeholder="RUC o C.I."
                                class="w-full rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7]"
                                required
                            />
                        </div>
                    </div>
                </div>

                <!-- Panel 2: Dejar Acumulado -->
                <div v-if="postCobroActionChoice === 'acumular'" class="rounded-xl border border-blue-200 bg-blue-50/70 p-4 text-xs space-y-3">
                    <div class="flex items-center gap-2 text-blue-900 font-bold text-sm">
                        <AppIcon name="clipboard-list" class-name="h-4 w-4 text-blue-700" />
                        <span>Acumular Factura a un Cliente (sin emitir aún)</span>
                    </div>

                    <ClientBillingSelector
                        v-model="postCobroAccumulateForm.cliente_id"
                        :clientes="availableBillingClients"
                        label="¿A qué cliente querés acumular esta venta?"
                        @client-created="onPostCobroClientCreated"
                    />

                    <p v-if="postCobroAccumulateForm.errors.cliente_id" class="text-[11px] font-bold text-red-600">
                        {{ postCobroAccumulateForm.errors.cliente_id }}
                    </p>
                    <p v-if="postCobroAccumulateForm.errors.orden_ids" class="text-[11px] font-bold text-red-600">
                        {{ postCobroAccumulateForm.errors.orden_ids }}
                    </p>

                    <p class="text-[11px] text-blue-800 leading-relaxed">
                        La operación quedará acumulada a nombre de este cliente en el módulo de <strong>Facturas</strong> para emitir la factura consolidada cuando corresponda, manteniendo intacto el registro original de caja/taller.
                    </p>
                </div>

                <!-- Panel 3: No Facturar -->
                <div v-if="postCobroActionChoice === 'nada'" class="rounded-xl border border-neutral-200 bg-[#F5F5F5] p-3.5 text-xs flex items-start gap-2.5">
                    <AppIcon name="receipt" class-name="h-4 w-4 text-neutral-600 shrink-0 mt-0.5" />
                    <div>
                        <span class="font-bold text-[#1A1A1A]">Solo Recibo Oficial de Dinero</span>
                        <p class="text-[#757575] mt-0.5">
                            La transacción queda finalizada exclusivamente con el Recibo Oficial emitido en caja. Si posteriormente el cliente solicita factura legal, podrá emitirse desde el módulo de Facturación.
                        </p>
                    </div>
                </div>

                <!-- Footer de Acciones del Modal Post-Cobro -->
                <div class="flex items-center justify-between pt-3 border-t border-[#E5E5E5]">
                    <Link
                        href="/facturas"
                        class="text-xs font-semibold text-[#221BE7] hover:underline flex items-center gap-1"
                    >
                        <span>Ir al módulo de Facturas &rarr;</span>
                    </Link>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5]"
                            @click="closePostCobroModal"
                        >
                            Cerrar
                        </button>

                        <!-- Botón Acción según elección -->
                        <button
                            v-if="postCobroActionChoice === 'facturar'"
                            type="button"
                            :disabled="postCobroInvoiceForm.processing || !postCobroInvoiceForm.numero_factura"
                            class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-5 py-2 text-xs font-bold text-white shadow-sm hover:bg-[#1b15be] disabled:opacity-50 transition"
                            @click="submitPostCobroFactura"
                        >
                            <AppIcon name="check" class-name="h-4 w-4" />
                            <span>{{ postCobroInvoiceForm.processing ? 'Emitiendo Factura...' : `Emitir Factura N° ${postCobroNumeroFacturaVisual}` }}</span>
                        </button>

                        <button
                            v-else-if="postCobroActionChoice === 'acumular'"
                            type="button"
                            :disabled="postCobroAccumulateForm.processing || !postCobroAccumulateForm.cliente_id || postCobroAccumulateForm.orden_ids.length === 0"
                            class="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-5 py-2 text-xs font-bold text-white shadow-sm hover:bg-blue-700 disabled:opacity-50 transition"
                            @click="confirmPostCobroAcumulado"
                        >
                            <AppIcon name="check" class-name="h-4 w-4" />
                            <span>{{ postCobroAccumulateForm.processing ? 'Acumulando...' : 'Confirmar y Acumular' }}</span>
                        </button>

                        <button
                            v-else
                            type="button"
                            class="inline-flex items-center gap-2 rounded-xl bg-neutral-900 px-5 py-2 text-xs font-bold text-white shadow-sm hover:bg-neutral-800 transition"
                            @click="closePostCobroModal"
                        >
                            <AppIcon name="check" class-name="h-4 w-4" />
                            <span>Finalizar sin Factura</span>
                        </button>
                    </div>
                </div>
            </div>
        </Modal>

        <!-- ========================================== -->
        <!-- MODAL: ANULAR VENTA Y REGISTRAR DEVOLUCIÓN -->
        <!-- ========================================== -->
        <Modal :show="isCancelSaleModalOpen" max-width="lg" @close="isCancelSaleModalOpen = false">
            <div v-if="selectedCobroForCancel" class="p-6 space-y-4">
                <div class="border-b border-[#E5E5E5] pb-3 flex items-start gap-3">
                    <div class="rounded-xl bg-amber-100 p-2 text-amber-700 shrink-0">
                        <AppIcon name="refresh-cw" class-name="h-5 w-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-[#1A1A1A]">
                            Anular Venta y Registrar Devolución
                        </h2>
                        <p class="text-xs text-[#757575] mt-0.5">
                            Se asentará una salida de caja referenciando al Recibo <strong class="font-mono text-[#1A1A1A]">{{ selectedCobroForCancel.numero_recibo }}</strong>.
                        </p>
                    </div>
                </div>

                <!-- Resumen de la venta a devolver -->
                <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3.5 text-xs space-y-1.5">
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Cliente:</span>
                        <span class="font-bold text-[#1A1A1A]">{{ selectedCobroForCancel.cliente?.nombre_razon_social || 'Consumidor Final' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Orden(es) referenciada(s):</span>
                        <span class="font-mono font-bold text-[#221BE7]">
                            <span v-for="(imp, idx) in selectedCobroForCancel.imputaciones" :key="imp.id">
                                {{ idx > 0 ? ', ' : '' }}#{{ imp.orden?.numero_orden }}
                            </span>
                        </span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Cobro original:</span>
                        <span class="font-medium text-[#1A1A1A]">
                            {{ (selectedCobroForCancel.metodos || []).map(m => `${metodoPagoLabel(m.metodo_pago)} (${formatGs(m.monto)})`).join(' + ') }}
                        </span>
                    </div>
                    <div class="flex justify-between border-t border-[#E5E5E5] pt-1.5 text-sm font-extrabold">
                        <span class="text-red-700">Monto a Devolver:</span>
                        <span class="text-red-600">{{ formatGs(selectedCobroForCancel.monto_total_cobrado) }}</span>
                    </div>
                </div>

                <form @submit.prevent="submitCancelSale" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A] mb-2">
                            Método de Devolución al Cliente
                        </label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <button
                                v-for="op in devolucionMetodos"
                                :key="op.value"
                                type="button"
                                class="flex flex-col items-start rounded-xl border p-2.5 text-left transition-all"
                                :class="cancelSaleForm.metodo_devolucion === op.value
                                    ? 'border-[#221BE7] bg-[#221BE7]/5 ring-1 ring-[#221BE7]'
                                    : 'border-[#E5E5E5] bg-white hover:bg-[#F5F5F5]'"
                                @click="cancelSaleForm.metodo_devolucion = op.value"
                            >
                                <span class="text-xs font-bold text-[#1A1A1A]">{{ op.label }}</span>
                                <span class="text-[10px] text-[#757575]">{{ op.desc }}</span>
                            </button>
                        </div>
                        <p v-if="cancelSaleForm.errors.metodo_devolucion" class="mt-1 text-xs text-red-600">
                            {{ cancelSaleForm.errors.metodo_devolucion }}
                        </p>
                    </div>

                    <!-- Aviso sobre gaveta física -->
                    <div
                        v-if="cancelSaleForm.metodo_devolucion === 'efectivo' && sesionActiva"
                        class="rounded-xl border p-3 text-xs"
                        :class="efectivoInsuficienteDevolucion ? 'border-red-300 bg-red-50 text-red-800' : 'border-amber-200 bg-amber-50 text-amber-900'"
                    >
                        <p class="font-bold">
                            Efectivo esperado actual en gaveta: {{ formatGs(sesionActiva.saldo_esperado_efectivo) }}
                        </p>
                        <p v-if="efectivoInsuficienteDevolucion" class="mt-0.5 font-semibold">
                            Saldo insuficiente en gaveta para devolver en efectivo. Seleccione Transferencia Bancaria o registre un aporte de efectivo.
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            N° de Referencia / Comprobante de Devolución (Opcional)
                        </label>
                        <input
                            v-model="cancelSaleForm.referencia_devolucion"
                            type="text"
                            placeholder="Ej: Nro. de transferencia bancaria, alias, comprobante..."
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                        />
                        <p v-if="cancelSaleForm.errors.referencia_devolucion" class="mt-1 text-xs text-red-600">
                            {{ cancelSaleForm.errors.referencia_devolucion }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Motivo de Anulación / Devolución
                        </label>
                        <textarea
                            v-model="cancelSaleForm.motivo"
                            rows="2"
                            placeholder="Explique por qué se anula la venta y se devuelve el dinero..."
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                            required
                        ></textarea>
                        <p v-if="cancelSaleForm.errors.motivo" class="mt-1 text-xs text-red-600">
                            {{ cancelSaleForm.errors.motivo }}
                        </p>
                    </div>

                    <label class="flex items-center gap-2 rounded-xl border border-[#E5E5E5] bg-[#F5F5F5]/60 px-3 py-2.5 text-xs font-medium text-[#1A1A1A] cursor-pointer">
                        <input
                            v-model="cancelSaleForm.devolver_stock"
                            type="checkbox"
                            class="rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                        />
                        <span>Reingresar productos de la venta al stock del inventario (Kardex)</span>
                    </label>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5]"
                            @click="isCancelSaleModalOpen = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="cancelSaleForm.processing || efectivoInsuficienteDevolucion"
                            class="rounded-xl bg-amber-600 px-5 py-2 text-xs font-bold text-white hover:bg-amber-700 disabled:opacity-50 transition-colors"
                        >
                            {{ cancelSaleForm.processing ? 'Procesando Devolución...' : 'Confirmar Anulación y Devolución' }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- ========================================== -->
        <!-- MODAL: BORRAR VENTA SIN RASTRO (SOLO ADMIN)-->
        <!-- ========================================== -->
        <Modal :show="isDeleteSaleModalOpen" max-width="md" @close="isDeleteSaleModalOpen = false">
            <div v-if="selectedCobroForDelete && isAdmin" class="p-6 space-y-4">
                <div class="border-b border-[#E5E5E5] pb-3 flex items-start gap-3">
                    <div class="rounded-xl bg-red-100 p-2 text-red-700 shrink-0">
                        <AppIcon name="alert-triangle" class-name="h-5 w-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-red-700">
                            Eliminar Venta Sin Rastro
                        </h2>
                        <p class="text-xs text-[#757575] mt-0.5">
                            Acción exclusiva de Administrador. Desaparecerá por completo del sistema.
                        </p>
                    </div>
                </div>

                <div class="rounded-xl border border-red-200 bg-red-50 p-3.5 text-xs text-red-900 space-y-2">
                    <p class="font-bold">
                        Está por eliminar permanentemente la venta <span class="font-mono">{{ selectedCobroForDelete.numero_recibo }}</span> por {{ formatGs(selectedCobroForDelete.monto_total_cobrado) }}.
                    </p>
                    <ul class="list-disc pl-4 space-y-1 text-[11px]">
                        <li><strong>No</strong> registrará ningún movimiento de devolución en caja.</li>
                        <li>Eliminará el cobro, la(s) orden(es) asociadas, movimientos de caja, movimientos de stock y registros de auditoría.</li>
                        <li>Restaurará el stock de productos y revertirá los totales de la sesión de caja original como si la venta nunca hubiera existido.</li>
                        <li>Esta operación es irreversible.</li>
                    </ul>
                </div>

                <div class="flex items-center justify-end gap-3 pt-2 border-t border-[#E5E5E5]">
                    <button
                        type="button"
                        class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5]"
                        @click="isDeleteSaleModalOpen = false"
                    >
                        Cancelar
                    </button>
                    <button
                        type="button"
                        :disabled="isDeletingSale"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-red-600 px-5 py-2 text-xs font-bold text-white hover:bg-red-700 disabled:opacity-50 transition-colors"
                        @click="submitDeleteSaleWithoutTrace"
                    >
                        <AppIcon name="trash" class-name="h-4 w-4" />
                        <span>{{ isDeletingSale ? 'Eliminando...' : 'Eliminar Sin Rastro' }}</span>
                    </button>
                </div>
            </div>
        </Modal>

        <!-- Popover flotante de ítems vendidos al pasar el mouse o tocar -->
        <div
            v-if="activeHoverPopover"
            class="pointer-events-none fixed z-50 w-80 rounded-xl border border-[#E5E5E5] bg-white p-3 shadow-lg"
            :style="{ top: `${activeHoverPopover.top}px`, left: `${activeHoverPopover.left}px` }"
        >
            <div class="mb-2 flex items-center justify-between border-b border-[#E5E5E5] pb-1.5">
                <span class="text-[11px] font-bold uppercase tracking-wider text-[#221BE7]">
                    Qué se vendió · {{ activeHoverPopover.recibo }}
                </span>
                <span class="text-[10px] font-semibold text-[#757575]">
                    {{ activeHoverPopover.items.length }} {{ activeHoverPopover.items.length === 1 ? 'ítem' : 'ítems' }}
                </span>
            </div>
            <ul class="space-y-1.5 text-xs">
                <li
                    v-for="(item, idx) in activeHoverPopover.items"
                    :key="idx"
                    class="flex items-start justify-between gap-2"
                >
                    <div class="min-w-0">
                        <p class="truncate font-semibold text-[#1A1A1A]">
                            {{ Number(item.cantidad) }}x {{ item.descripcion }}
                        </p>
                        <p class="text-[10px] text-[#757575]">
                            Unit: {{ formatGs(item.precio_unitario) }}
                        </p>
                    </div>
                    <span class="shrink-0 font-bold tabular-nums text-[#1A1A1A]">
                        {{ formatGs(item.subtotal) }}
                    </span>
                </li>
            </ul>
        </div>

        <!-- Modal de Detalles del Movimiento / Venta + Edición de Fecha y Hora (Admin) -->
        <MovementDetailsModal
            :show="isDetailsModalOpen"
            :movimiento="selectedMovimientoForDetails"
            :cobro="selectedCobroForDetails"
            :is-admin="isAdmin"
            @close="closeDetailsModal"
        />
    </AppLayout>
</template>
