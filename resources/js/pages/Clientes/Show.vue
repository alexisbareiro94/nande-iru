<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import Pagination from '../../components/ui/Pagination.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { show as clienteShow } from '../../routes/clientes';
import { show as tallerShow } from '../../routes/taller';
import { show as vehiculoShow } from '../../routes/vehiculos';
import type {
    Cliente,
    ClienteOrdenHistorial,
    ClienteResumenConsumo,
    Marca,
    PaginatedData,
    Vehiculo,
} from '../../types';

const props = defineProps<{
    cliente: Cliente;
    marcas: Marca[];
    mecanicos?: Cliente[];
    resumen_consumo: ClienteResumenConsumo;
    ordenes_historial: PaginatedData<ClienteOrdenHistorial>;
    filtros_consumo: {
        fecha_desde: string | null;
        fecha_hasta: string | null;
    };
}>();

// Consumption Date Filter State
const fechaDesde = ref(props.filtros_consumo?.fecha_desde || '');
const fechaHasta = ref(props.filtros_consumo?.fecha_hasta || '');

watch(
    () => props.filtros_consumo,
    (newFilters) => {
        fechaDesde.value = newFilters?.fecha_desde || '';
        fechaHasta.value = newFilters?.fecha_hasta || '';
    }
);

const hasActiveDateFilter = computed(() => Boolean(props.filtros_consumo?.fecha_desde || props.filtros_consumo?.fecha_hasta));

const applyDateFilter = () => {
    router.get(
        clienteShow.url(props.cliente.id),
        {
            fecha_desde: fechaDesde.value || undefined,
            fecha_hasta: fechaHasta.value || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        }
    );
};

const clearDateFilter = () => {
    fechaDesde.value = '';
    fechaHasta.value = '';
    router.get(
        clienteShow.url(props.cliente.id),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        }
    );
};

// Edit Client State
const isEditClientModalOpen = ref(false);
const clientForm = useForm({
    nombre_razon_social: props.cliente.nombre_razon_social,
    tipo_cliente: props.cliente.tipo_cliente || 'particular',
    ruc_ci: props.cliente.ruc_ci || '',
    telefono: props.cliente.telefono || '',
    email: props.cliente.email || '',
    direccion: props.cliente.direccion || '',
    permite_cuenta_corriente: Boolean(props.cliente.permite_cuenta_corriente),
    limite_credito: Number(props.cliente.limite_credito),
    notas: props.cliente.notas || '',
    activo: Boolean(props.cliente.activo),
});

const openEditClientModal = () => {
    clientForm.clearErrors();
    clientForm.nombre_razon_social = props.cliente.nombre_razon_social;
    clientForm.tipo_cliente = props.cliente.tipo_cliente || 'particular';
    clientForm.ruc_ci = props.cliente.ruc_ci || '';
    clientForm.telefono = props.cliente.telefono || '';
    clientForm.email = props.cliente.email || '';
    clientForm.direccion = props.cliente.direccion || '';
    clientForm.permite_cuenta_corriente = Boolean(props.cliente.permite_cuenta_corriente);
    clientForm.limite_credito = Number(props.cliente.limite_credito);
    clientForm.notas = props.cliente.notas || '';
    clientForm.activo = Boolean(props.cliente.activo);
    isEditClientModalOpen.value = true;
};

const submitClientEdit = () => {
    clientForm.put(`/clientes/${props.cliente.id}`, {
        onSuccess: () => {
            isEditClientModalOpen.value = false;
        },
    });
};

// Vehicle Modal & Form State
const isVehicleModalOpen = ref(false);
const editingVehicle = ref<Vehiculo | null>(null);

const vehicleForm = useForm({
    cliente_id: props.cliente.id,
    mecanico_id: '' as number | string,
    mecanico_nombre: '',
    mecanico_telefono: '',
    marca_id: null as number | null,
    patente: '',
    modelo: '',
    anio: null as number | null,
    color: '',
    medida_cubierta_habitual: '',
    kilometraje_actual: null as number | null,
    observaciones: '',
});

const openCreateVehicleModal = () => {
    editingVehicle.value = null;
    vehicleForm.reset();
    vehicleForm.clearErrors();
    vehicleForm.cliente_id = props.cliente.id;
    vehicleForm.mecanico_id = '';
    vehicleForm.mecanico_nombre = '';
    vehicleForm.mecanico_telefono = '';
    isVehicleModalOpen.value = true;
};

const openEditVehicleModal = (vehiculo: Vehiculo) => {
    editingVehicle.value = vehiculo;
    vehicleForm.clearErrors();
    vehicleForm.cliente_id = props.cliente.id;
    vehicleForm.mecanico_id = vehiculo.mecanico_id || '';
    vehicleForm.mecanico_nombre = vehiculo.mecanico_nombre || '';
    vehicleForm.mecanico_telefono = vehiculo.mecanico_telefono || '';
    vehicleForm.marca_id = vehiculo.marca_id;
    vehicleForm.patente = vehiculo.patente;
    vehicleForm.modelo = vehiculo.modelo;
    vehicleForm.anio = vehiculo.anio;
    vehicleForm.color = vehiculo.color || '';
    vehicleForm.medida_cubierta_habitual = vehiculo.medida_cubierta_habitual || '';
    vehicleForm.kilometraje_actual = vehiculo.kilometraje_actual;
    vehicleForm.observaciones = vehiculo.observaciones || '';
    isVehicleModalOpen.value = true;
};

const closeVehicleModal = () => {
    isVehicleModalOpen.value = false;
    editingVehicle.value = null;
    vehicleForm.reset();
};

const submitVehicleForm = () => {
    const payload = {
        cliente_id: props.cliente.id,
        mecanico_id: vehicleForm.mecanico_id ? Number(vehicleForm.mecanico_id) : null,
        mecanico_nombre: vehicleForm.mecanico_nombre ? vehicleForm.mecanico_nombre.trim() : null,
        mecanico_telefono: vehicleForm.mecanico_telefono ? vehicleForm.mecanico_telefono.trim() : null,
        marca_id: vehicleForm.marca_id ? Number(vehicleForm.marca_id) : null,
        patente: vehicleForm.patente,
        modelo: vehicleForm.modelo,
        anio: vehicleForm.anio ? Number(vehicleForm.anio) : null,
        color: vehicleForm.color,
        medida_cubierta_habitual: vehicleForm.medida_cubierta_habitual,
        kilometraje_actual: vehicleForm.kilometraje_actual ? Number(vehicleForm.kilometraje_actual) : null,
        observaciones: vehicleForm.observaciones,
    };

    if (editingVehicle.value) {
        vehicleForm.transform(() => payload).put(`/vehiculos/${editingVehicle.value.id}`, {
            onSuccess: () => closeVehicleModal(),
        });
    } else {
        vehicleForm.transform(() => payload).post('/vehiculos', {
            onSuccess: () => closeVehicleModal(),
        });
    }
};

const deleteVehicle = (vehiculo: Vehiculo) => {
    if (confirm(`¿Está seguro de eliminar el vehículo con chapa ${vehiculo.patente}?`)) {
        router.delete(`/vehiculos/${vehiculo.id}`);
    }
};

const formatCurrency = (val: number | string) => {
    const num = Number(val) || 0;
    return new Intl.NumberFormat('es-PY').format(num) + ' Gs.';
};

const formatKm = (km: number | null) => {
    if (km === null || km === undefined) return 'No registrado';
    return new Intl.NumberFormat('es-PY').format(km) + ' km';
};

const getTipoClienteBadge = (tipo: string) => {
    switch (tipo) {
        case 'taller_mecanico':
            return { label: 'Taller Mecánico Externo (Tren Delantero)', bg: 'bg-[#ecebfe] text-[#221BE7]' };
        case 'flota':
            return { label: 'Flota Corporativa', bg: 'bg-amber-50 text-amber-700' };
        default:
            return { label: 'Particular', bg: 'bg-[#F5F5F5] text-[#1A1A1A]' };
    }
};

const formatDateTime = (isoDate: string | null) => {
    if (!isoDate) return '-';
    const date = new Date(isoDate);
    if (Number.isNaN(date.getTime())) return isoDate;
    return new Intl.DateTimeFormat('es-PY', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(date);
};

const getOrigenLabel = (origen: string) => {
    switch (origen) {
        case 'taller':
            return 'Taller';
        case 'caja_rapida':
            return 'Caja Rápida';
        case 'mostrador':
            return 'Mostrador';
        default:
            return origen;
    }
};

const getEstadoOperativoBadge = (estado: string) => {
    switch (estado) {
        case 'completada':
            return { label: 'Completada', cls: 'bg-emerald-50 text-emerald-700' };
        case 'finalizada_taller':
            return { label: 'Finalizada Taller', cls: 'bg-[#ecebfe] text-[#221BE7]' };
        case 'en_proceso':
            return { label: 'En Proceso', cls: 'bg-amber-50 text-amber-700' };
        case 'anulada':
            return { label: 'Anulada', cls: 'bg-red-50 text-red-600' };
        default:
            return { label: estado, cls: 'bg-[#F5F5F5] text-[#757575]' };
    }
};

const getEstadoPagoBadge = (estado: string) => {
    switch (estado) {
        case 'pagado':
            return { label: 'Pagado', cls: 'bg-emerald-50 text-emerald-700' };
        case 'parcial':
            return { label: 'Pago Parcial', cls: 'bg-amber-50 text-amber-700' };
        case 'acumulado_cuenta':
            return { label: 'En Cta. Cte.', cls: 'bg-[#ecebfe] text-[#221BE7]' };
        case 'pendiente':
            return { label: 'Pendiente', cls: 'bg-red-50 text-red-600' };
        case 'anulado':
            return { label: 'Anulado', cls: 'bg-[#F5F5F5] text-[#757575]' };
        default:
            return { label: estado, cls: 'bg-[#F5F5F5] text-[#757575]' };
    }
};
</script>

<template>
    <AppLayout :title="`Ficha de ${cliente.nombre_razon_social}`">
        <div class="space-y-6">
            <!-- Top Navigation & Actions -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-3">
                    <Link
                        href="/clientes"
                        class="flex h-10 w-10 items-center justify-center rounded-xl border border-[#E5E5E5] bg-white text-[#757575] hover:bg-[#F5F5F5] hover:text-[#1A1A1A] transition-colors"
                        title="Volver a Cartera"
                    >
                        <AppIcon name="arrow-left" class-name="h-5 w-5" />
                    </Link>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">{{ cliente.nombre_razon_social }}</h1>
                            <span
                                class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                                :class="getTipoClienteBadge(cliente.tipo_cliente || 'particular').bg"
                            >
                                {{ getTipoClienteBadge(cliente.tipo_cliente || 'particular').label }}
                            </span>
                            <span
                                class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                                :class="cliente.activo ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600'"
                            >
                                {{ cliente.activo ? 'Activo' : 'Inactivo' }}
                            </span>
                        </div>
                        <p class="text-sm text-[#757575]">Ficha integral de cliente y parque automotor atendido</p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <Link
                        v-if="cliente.permite_cuenta_corriente"
                        :href="`/clientes/${cliente.id}/cuenta-corriente`"
                        class="inline-flex items-center gap-2 rounded-xl border border-[#221BE7]/30 bg-[#221BE7]/10 px-3.5 py-2 text-sm font-semibold text-[#221BE7] hover:bg-[#221BE7]/20 transition-colors"
                    >
                        <AppIcon name="credit-card" class-name="h-4 w-4" />
                        <span>Ver Cuenta Corriente</span>
                    </Link>
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm font-medium text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                        @click="openEditClientModal"
                    >
                        <AppIcon name="edit" class-name="h-4 w-4" />
                        <span>Editar Cliente</span>
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-sm font-semibold text-white hover:bg-[#1a15ba] transition-colors"
                        @click="openCreateVehicleModal"
                    >
                        <AppIcon name="car" class-name="h-4 w-4" />
                        <span>+ Asignar Vehículo</span>
                    </button>
                </div>
            </div>

            <!-- Client Overview Information Cards -->
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <!-- Contact & Tax Info Card -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-4">
                    <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-3">
                        <h3 class="text-base font-semibold text-[#1A1A1A]">Datos Comerciales</h3>
                        <span class="rounded-lg border border-[#E5E5E5] bg-[#F5F5F5] px-2.5 py-1 text-xs font-mono font-semibold text-[#1A1A1A]">
                            RUC/CI: {{ cliente.ruc_ci || 'Sin Documento' }}
                        </span>
                    </div>

                    <div class="space-y-3 text-sm">
                        <div>
                            <span class="block text-xs uppercase font-semibold text-[#757575]">Perfil / Tipo de Cliente</span>
                            <span class="font-medium text-[#1A1A1A]">
                                {{ getTipoClienteBadge(cliente.tipo_cliente || 'particular').label }}
                            </span>
                        </div>
                        <div>
                            <span class="block text-xs uppercase font-semibold text-[#757575]">Teléfono de Contacto</span>
                            <span class="font-medium text-[#1A1A1A]">{{ cliente.telefono || 'No registrado' }}</span>
                        </div>
                        <div>
                            <span class="block text-xs uppercase font-semibold text-[#757575]">Correo Electrónico</span>
                            <span class="font-medium text-[#1A1A1A]">{{ cliente.email || 'No registrado' }}</span>
                        </div>
                        <div>
                            <span class="block text-xs uppercase font-semibold text-[#757575]">Dirección</span>
                            <span class="font-medium text-[#1A1A1A]">{{ cliente.direccion || 'Sin dirección declarada' }}</span>
                        </div>
                        <div v-if="cliente.notas">
                            <span class="block text-xs uppercase font-semibold text-[#757575]">Observaciones Internas</span>
                            <p class="text-xs text-[#1A1A1A] bg-[#F5F5F5] p-2.5 rounded-xl border border-[#E5E5E5]">
                                {{ cliente.notas }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Credit & Current Account Card -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-4">
                    <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-3">
                        <h3 class="text-base font-semibold text-[#1A1A1A]">Cuenta Corriente</h3>
                        <span
                            class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                            :class="cliente.permite_cuenta_corriente ? 'bg-emerald-50 text-emerald-700' : 'bg-[#F5F5F5] text-[#757575]'"
                        >
                            {{ cliente.permite_cuenta_corriente ? 'Habilitada' : 'Solo Contado' }}
                        </span>
                    </div>

                    <div class="space-y-4">
                        <div>
                            <span class="block text-xs uppercase font-semibold text-[#757575]">Saldo Pendiente de Cobro</span>
                            <div class="flex items-baseline gap-2 mt-1">
                                <span
                                    class="text-2xl font-bold"
                                    :class="Number(cliente.saldo_pendiente_cache) > 0 ? 'text-red-600' : 'text-[#1A1A1A]'"
                                >
                                    {{ formatCurrency(cliente.saldo_pendiente_cache) }}
                                </span>
                            </div>
                        </div>

                        <div class="border-t border-[#E5E5E5] pt-3">
                            <span class="block text-xs uppercase font-semibold text-[#757575]">Límite Autorizado de Crédito</span>
                            <span class="text-lg font-semibold text-[#1A1A1A]">
                                {{ Number(cliente.limite_credito) > 0 ? formatCurrency(cliente.limite_credito) : 'Sin límite (Ilimitado)' }}
                            </span>
                        </div>

                        <div v-if="cliente.permite_cuenta_corriente && Number(cliente.limite_credito) > 0" class="rounded-xl bg-[#F5F5F5] p-3 border border-[#E5E5E5]">
                            <div class="flex justify-between text-xs text-[#757575] mb-1">
                                <span>Crédito Utilizado</span>
                                <span>
                                    {{ Math.min(100, Math.round((Number(cliente.saldo_pendiente_cache) / Number(cliente.limite_credito)) * 100)) }}%
                                </span>
                            </div>
                            <div class="w-full bg-[#E5E5E5] rounded-full h-2">
                                <div
                                    class="h-2 rounded-full transition-all"
                                    :class="Number(cliente.saldo_pendiente_cache) > Number(cliente.limite_credito) ? 'bg-red-600' : 'bg-[#221BE7]'"
                                    :style="{ width: `${Math.min(100, (Number(cliente.saldo_pendiente_cache) / Number(cliente.limite_credito)) * 100)}%` }"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Stats and History Summary Card -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-4">
                    <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-3">
                        <h3 class="text-base font-semibold text-[#1A1A1A]">Actividad Histórica</h3>
                        <span class="text-xs text-[#757575]">
                            {{ hasActiveDateFilter ? 'Período filtrado' : 'Acumulado total' }}
                        </span>
                    </div>

                    <div class="rounded-xl border border-[#221BE7]/20 bg-[#ecebfe]/40 p-3.5">
                        <span class="block text-[11px] font-semibold uppercase tracking-wider text-[#221BE7]">
                            Total Gastado {{ hasActiveDateFilter ? '(Período)' : '(Histórico)' }}
                        </span>
                        <span class="mt-0.5 block text-2xl font-bold text-[#1A1A1A]">
                            {{ formatCurrency(resumen_consumo.total_gastado) }}
                        </span>
                        <span class="mt-1 block text-xs text-[#757575]">
                            {{ resumen_consumo.total_visitas }}
                            {{ resumen_consumo.total_visitas === 1 ? 'visita registrada' : 'visitas registradas' }}
                            <template v-if="resumen_consumo.ultima_visita">
                                · Última: {{ resumen_consumo.ultima_visita }}
                            </template>
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-3 text-center">
                        <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3">
                            <span class="text-2xl font-bold text-[#221BE7]">{{ cliente.vehiculos?.length || 0 }}</span>
                            <span class="block text-xs text-[#757575] mt-1">Vehículos en Flota</span>
                        </div>
                        <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3">
                            <span class="text-2xl font-bold text-[#1A1A1A]">{{ resumen_consumo.total_visitas }}</span>
                            <span class="block text-xs text-[#757575] mt-1">Visitas / Órdenes</span>
                        </div>
                        <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3">
                            <span class="text-2xl font-bold text-[#1A1A1A]">{{ cliente.facturas_count || 0 }}</span>
                            <span class="block text-xs text-[#757575] mt-1">Facturas Emitidas</span>
                        </div>
                        <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3">
                            <span class="text-2xl font-bold text-emerald-700">{{ cliente.cobros_count || 0 }}</span>
                            <span class="block text-xs text-[#757575] mt-1">Recibos de Caja</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Consumption & Visits History Section -->
            <div class="space-y-4">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <div class="flex items-center gap-2">
                            <AppIcon name="bar-chart" class-name="h-5 w-5 text-[#221BE7]" />
                            <h2 class="text-lg font-bold text-[#1A1A1A]">Historial de Visitas y Consumo</h2>
                        </div>
                        <p class="text-xs text-[#757575]">
                            Cantidad de visitas, monto total gastado y detalle de todas las órdenes del cliente (excluye órdenes anuladas en los totales).
                        </p>
                    </div>

                    <form
                        class="flex flex-wrap items-end gap-2 rounded-2xl border border-[#E5E5E5] bg-white p-3"
                        @submit.prevent="applyDateFilter"
                    >
                        <div>
                            <label class="block text-[10px] font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Desde
                            </label>
                            <input
                                v-model="fechaDesde"
                                type="date"
                                class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Hasta
                            </label>
                            <input
                                v-model="fechaHasta"
                                type="date"
                                class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>
                        <button
                            type="submit"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[#221BE7] px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-[#1a15ba] transition-colors"
                        >
                            <AppIcon name="filter" class-name="h-3.5 w-3.5" />
                            <span>Filtrar</span>
                        </button>
                        <button
                            v-if="hasActiveDateFilter || fechaDesde || fechaHasta"
                            type="button"
                            class="inline-flex items-center gap-1 rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs font-medium text-[#757575] hover:bg-[#F5F5F5] hover:text-[#1A1A1A] transition-colors"
                            @click="clearDateFilter"
                        >
                            <AppIcon name="x" class-name="h-3.5 w-3.5" />
                            <span>Ver todo</span>
                        </button>
                    </form>
                </div>

                <!-- Consumption KPIs Grid -->
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Veces que Vino</span>
                            <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#ecebfe] text-[#221BE7]">
                                <AppIcon name="clipboard-list" class-name="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-2 text-2xl font-bold text-[#1A1A1A]">
                            {{ resumen_consumo.total_visitas }}
                        </p>
                        <p class="mt-1 text-xs text-[#757575]">
                            {{ resumen_consumo.ordenes_completadas }} completadas
                            <span v-if="resumen_consumo.ordenes_anuladas > 0" class="text-red-600">
                                · {{ resumen_consumo.ordenes_anuladas }} anuladas
                            </span>
                        </p>
                    </div>

                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Total Gastado</span>
                            <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                                <AppIcon name="dollar-sign" class-name="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-2 text-2xl font-bold text-[#1A1A1A]">
                            {{ formatCurrency(resumen_consumo.total_gastado) }}
                        </p>
                        <p class="mt-1 text-xs text-[#757575]">
                            {{ resumen_consumo.primera_visita ? `Desde ${resumen_consumo.primera_visita}` : 'Sin consumo registrado' }}
                        </p>
                    </div>

                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Total Pagado</span>
                            <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                                <AppIcon name="check" class-name="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-2 text-2xl font-bold text-emerald-700">
                            {{ formatCurrency(resumen_consumo.total_pagado) }}
                        </p>
                        <p class="mt-1 text-xs text-[#757575]">
                            <span v-if="resumen_consumo.saldo_pendiente_periodo > 0" class="font-medium text-red-600">
                                Saldo pendiente: {{ formatCurrency(resumen_consumo.saldo_pendiente_periodo) }}
                            </span>
                            <span v-else>Sin saldo pendiente en órdenes</span>
                        </p>
                    </div>

                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Ticket Promedio</span>
                            <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#F5F5F5] text-[#1A1A1A]">
                                <AppIcon name="trending-up" class-name="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-2 text-2xl font-bold text-[#1A1A1A]">
                            {{ formatCurrency(resumen_consumo.ticket_promedio) }}
                        </p>
                        <p class="mt-1 text-xs text-[#757575]">
                            {{ resumen_consumo.ultima_visita ? `Última visita: ${resumen_consumo.ultima_visita}` : 'Aún no registra visitas' }}
                        </p>
                    </div>
                </div>

                <!-- Orders History Table -->
                <div class="overflow-hidden rounded-2xl border border-[#E5E5E5] bg-white">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-[#1A1A1A]">
                            <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                <tr>
                                    <th class="px-6 py-4">Orden</th>
                                    <th class="px-6 py-4">Fecha</th>
                                    <th class="px-6 py-4">Vehículo</th>
                                    <th class="px-6 py-4 text-center">Ítems</th>
                                    <th class="px-6 py-4">Estado</th>
                                    <th class="px-6 py-4 text-right">Total</th>
                                    <th class="px-6 py-4 text-right">Pagado</th>
                                    <th class="px-6 py-4 text-right">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="orden in ordenes_historial.data"
                                    :key="orden.id"
                                    class="transition-colors hover:bg-[#F5F5F5]/60"
                                    :class="orden.estado_operativo === 'anulada' ? 'opacity-60' : ''"
                                >
                                    <td class="px-6 py-4">
                                        <Link
                                            :href="tallerShow.url(orden.id)"
                                            class="font-mono text-xs font-bold text-[#221BE7] hover:underline"
                                        >
                                            {{ orden.numero_orden }}
                                        </Link>
                                        <span class="block text-[11px] text-[#757575]">
                                            {{ getOrigenLabel(orden.origen) }}
                                        </span>
                                    </td>

                                    <td class="px-6 py-4 text-xs text-[#1A1A1A] whitespace-nowrap">
                                        {{ formatDateTime(orden.fecha_emision) }}
                                    </td>

                                    <td class="px-6 py-4">
                                        <div v-if="orden.vehiculo">
                                            <Link
                                                :href="vehiculoShow.url(orden.vehiculo.id)"
                                                class="inline-flex items-center rounded-md border border-[#E5E5E5] bg-[#F5F5F5] px-2 py-0.5 font-mono text-xs font-bold text-[#1A1A1A] hover:border-[#221BE7] hover:text-[#221BE7]"
                                            >
                                                {{ orden.vehiculo.patente }}
                                            </Link>
                                            <span class="block text-[11px] text-[#757575] mt-0.5">
                                                {{ orden.vehiculo.marca?.nombre || '' }} {{ orden.vehiculo.modelo }}
                                            </span>
                                        </div>
                                        <span v-else class="text-xs text-[#757575] italic">Mostrador / Sin vehículo</span>
                                    </td>

                                    <td class="px-6 py-4 text-center">
                                        <span class="inline-flex items-center rounded-full bg-[#F5F5F5] px-2.5 py-0.5 text-xs font-semibold text-[#1A1A1A]">
                                            {{ orden.items_count || 0 }}
                                        </span>
                                    </td>

                                    <td class="px-6 py-4">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span
                                                class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium"
                                                :class="getEstadoOperativoBadge(orden.estado_operativo).cls"
                                            >
                                                {{ getEstadoOperativoBadge(orden.estado_operativo).label }}
                                            </span>
                                            <span
                                                class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium"
                                                :class="getEstadoPagoBadge(orden.estado_pago).cls"
                                            >
                                                {{ getEstadoPagoBadge(orden.estado_pago).label }}
                                            </span>
                                        </div>
                                    </td>

                                    <td class="px-6 py-4 text-right font-semibold whitespace-nowrap">
                                        <span :class="orden.estado_operativo === 'anulada' ? 'line-through text-[#757575]' : 'text-[#1A1A1A]'">
                                            {{ formatCurrency(orden.total_general) }}
                                        </span>
                                    </td>

                                    <td class="px-6 py-4 text-right text-xs whitespace-nowrap">
                                        <span class="font-semibold text-emerald-700">
                                            {{ formatCurrency(orden.monto_pagado) }}
                                        </span>
                                        <span
                                            v-if="Number(orden.saldo_pendiente) > 0 && orden.estado_operativo !== 'anulada'"
                                            class="block text-[11px] font-medium text-red-600"
                                        >
                                            Debe: {{ formatCurrency(orden.saldo_pendiente) }}
                                        </span>
                                    </td>

                                    <td class="px-6 py-4 text-right">
                                        <Link
                                            :href="tallerShow.url(orden.id)"
                                            class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-[#221BE7] hover:bg-[#ecebfe] transition-colors"
                                            title="Ver detalle de la orden"
                                        >
                                            <AppIcon name="eye" class-name="h-4 w-4" />
                                            <span>Ver</span>
                                        </Link>
                                    </td>
                                </tr>

                                <tr v-if="!ordenes_historial.data || ordenes_historial.data.length === 0">
                                    <td colspan="8" class="px-6 py-10 text-center text-sm text-[#757575]">
                                        <div class="flex flex-col items-center justify-center gap-2">
                                            <AppIcon name="clipboard-list" class-name="h-8 w-8 text-[#B1B1B1]" />
                                            <p class="font-medium">
                                                {{
                                                    hasActiveDateFilter
                                                        ? 'No se registran visitas ni consumo en el rango de fechas seleccionado.'
                                                        : 'Este cliente aún no registra órdenes ni visitas en el sistema.'
                                                }}
                                            </p>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="ordenes_historial.links && ordenes_historial.links.length > 3" class="border-t border-[#E5E5E5] px-6 pb-4">
                        <Pagination :links="ordenes_historial.links" />
                    </div>
                </div>
            </div>

            <!-- Fleet of Vehicles Section -->
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-bold text-[#1A1A1A]">Parque Automotor / Flota Asignada</h2>
                        <p class="text-xs text-[#757575]">Vehículos autorizados para trabajos de gomería, alineación y cambio de cubiertas</p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#1a15ba] transition-colors"
                        @click="openCreateVehicleModal"
                    >
                        <AppIcon name="plus" class-name="h-4 w-4" />
                        <span>Nuevo Vehículo</span>
                    </button>
                </div>

                <div class="overflow-hidden rounded-2xl border border-[#E5E5E5] bg-white">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-[#1A1A1A]">
                            <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                <tr>
                                    <th class="px-6 py-4">Chapa / Patente</th>
                                    <th class="px-6 py-4">Marca y Modelo</th>
                                    <th class="px-6 py-4">Año / Color</th>
                                    <th class="px-6 py-4">Kilometraje Actual</th>
                                    <th class="px-6 py-4">Medida Habitual</th>
                                    <th class="px-6 py-4">Observaciones</th>
                                    <th class="px-6 py-4 text-right">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="vehiculo in cliente.vehiculos"
                                    :key="vehiculo.id"
                                    class="transition-colors hover:bg-[#F5F5F5]/60"
                                >
                                    <!-- License Plate Badge -->
                                    <td class="px-6 py-4">
                                        <Link
                                            :href="`/vehiculos/${vehiculo.id}`"
                                            class="group inline-flex items-center gap-1.5 rounded-lg border-2 border-[#1A1A1A] bg-white px-2.5 py-1 shadow-none transition-all hover:border-[#221BE7] hover:bg-[#ecebfe]/30"
                                            title="Ver Ficha Clínica e Historial de Servicios"
                                        >
                                            <span class="text-xs font-bold font-mono tracking-widest text-[#1A1A1A] group-hover:text-[#221BE7]">
                                                {{ vehiculo.patente }}
                                            </span>
                                            <AppIcon name="chevron-right" class-name="h-3 w-3 text-[#757575] group-hover:text-[#221BE7] transition-colors" />
                                        </Link>
                                    </td>

                                    <td class="px-6 py-4">
                                        <div class="font-semibold text-[#1A1A1A]">
                                            {{ vehiculo.marca?.nombre || 'Sin Marca' }} {{ vehiculo.modelo }}
                                        </div>
                                        <div v-if="vehiculo.mecanico || vehiculo.mecanico_nombre" class="mt-0.5 flex items-center gap-1 text-[11px] text-[#221BE7]">
                                            <AppIcon name="tool" class-name="h-3 w-3" />
                                            <span>Taller: {{ vehiculo.mecanico?.nombre_razon_social || vehiculo.mecanico_nombre }}</span>
                                        </div>
                                    </td>

                                    <td class="px-6 py-4 text-xs text-[#757575]">
                                        <span>{{ vehiculo.anio || 'Año N/D' }}</span>
                                        <span v-if="vehiculo.color" class="ml-2 font-medium text-[#1A1A1A]">({{ vehiculo.color }})</span>
                                    </td>

                                    <td class="px-6 py-4">
                                        <span class="inline-flex items-center gap-1 text-xs font-mono font-medium text-[#1A1A1A]">
                                            {{ formatKm(vehiculo.kilometraje_actual) }}
                                        </span>
                                    </td>

                                    <td class="px-6 py-4">
                                        <span
                                            v-if="vehiculo.medida_cubierta_habitual"
                                            class="inline-flex items-center rounded-md bg-[#ecebfe] px-2 py-0.5 text-xs font-mono font-medium text-[#221BE7]"
                                        >
                                            {{ vehiculo.medida_cubierta_habitual }}
                                        </span>
                                        <span v-else class="text-xs text-[#757575] italic">No especificada</span>
                                    </td>

                                    <td class="px-6 py-4 text-xs text-[#757575] max-w-xs truncate">
                                        {{ vehiculo.observaciones || '-' }}
                                    </td>

                                    <td class="px-6 py-4 text-right">
                                        <div class="flex items-center justify-end gap-1">
                                            <Link
                                                :href="`/vehiculos/${vehiculo.id}`"
                                                class="rounded-lg p-1.5 text-[#757575] hover:bg-[#ecebfe] hover:text-[#221BE7] transition-colors"
                                                title="Ver Ficha Clínica e Historial de Servicios"
                                            >
                                                <AppIcon name="file-text" class-name="h-4 w-4" />
                                            </Link>
                                            <button
                                                type="button"
                                                class="rounded-lg p-1.5 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#221BE7] transition-colors"
                                                title="Editar Vehículo"
                                                @click="openEditVehicleModal(vehiculo)"
                                            >
                                                <AppIcon name="edit" class-name="h-4 w-4" />
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded-lg p-1.5 text-[#757575] hover:bg-red-50 hover:text-red-600 transition-colors"
                                                title="Eliminar Vehículo"
                                                @click="deleteVehicle(vehiculo)"
                                            >
                                                <AppIcon name="trash" class-name="h-4 w-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="!cliente.vehiculos || cliente.vehiculos.length === 0">
                                    <td colspan="7" class="px-6 py-10 text-center text-sm text-[#757575]">
                                        <div class="flex flex-col items-center justify-center gap-2">
                                            <AppIcon name="car" class-name="h-8 w-8 text-[#B1B1B1]" />
                                            <p class="font-medium">El cliente aún no registra vehículos de su propiedad asociados.</p>
                                            <p class="text-xs">Asigne camionetas o autos a su ficha para agilizar las órdenes de trabajo.</p>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Vehículos Atendidos como Taller Externo -->
            <div
                v-if="cliente.tipo_cliente === 'taller_mecanico' || (cliente.vehiculos_atendidos && cliente.vehiculos_atendidos.length > 0)"
                class="space-y-4 pt-4 border-t border-[#E5E5E5]"
            >
                <div class="flex items-center justify-between">
                    <div>
                        <div class="flex items-center gap-2">
                            <AppIcon name="tool" class-name="h-5 w-5 text-[#221BE7]" />
                            <h2 class="text-lg font-bold text-[#1A1A1A]">
                                Vehículos Atendidos / Derivados por este Taller Mecánico
                            </h2>
                            <span class="rounded-full bg-[#ecebfe] px-2.5 py-0.5 text-xs font-semibold text-[#221BE7]">
                                {{ cliente.vehiculos_atendidos?.length || 0 }}
                            </span>
                        </div>
                        <p class="text-xs text-[#757575]">
                            Vehículos de clientes externos que este taller trajo al local para alineación, balanceo o gomería tras reparación de tren delantero.
                        </p>
                    </div>
                </div>

                <div class="overflow-hidden rounded-2xl border border-[#E5E5E5] bg-white">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-[#1A1A1A]">
                            <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-xs font-semibold uppercase tracking-wider text-[#757575]">
                                <tr>
                                    <th class="px-6 py-4">Chapa / Patente</th>
                                    <th class="px-6 py-4">Propietario / Dueño</th>
                                    <th class="px-6 py-4">Marca y Modelo</th>
                                    <th class="px-6 py-4">Año / Color</th>
                                    <th class="px-6 py-4">Kilometraje Actual</th>
                                    <th class="px-6 py-4">Medida Habitual</th>
                                    <th class="px-6 py-4">Notas Técnicas</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="vehiculo in cliente.vehiculos_atendidos"
                                    :key="vehiculo.id"
                                    class="transition-colors hover:bg-[#F5F5F5]/60"
                                >
                                    <td class="px-6 py-4">
                                        <Link
                                            :href="`/vehiculos/${vehiculo.id}`"
                                            class="group inline-flex items-center gap-1.5 rounded-lg border-2 border-[#1A1A1A] bg-white px-2.5 py-1 transition-all hover:border-[#221BE7] hover:bg-[#ecebfe]/30"
                                            title="Ver Ficha Clínica e Historial de Servicios"
                                        >
                                            <span class="text-xs font-bold font-mono tracking-widest text-[#1A1A1A] group-hover:text-[#221BE7]">
                                                {{ vehiculo.patente }}
                                            </span>
                                            <AppIcon name="chevron-right" class-name="h-3 w-3 text-[#757575] group-hover:text-[#221BE7] transition-colors" />
                                        </Link>
                                    </td>

                                    <td class="px-6 py-4">
                                        <div v-if="vehiculo.cliente">
                                            <Link
                                                :href="`/clientes/${vehiculo.cliente.id}`"
                                                class="font-semibold text-[#1A1A1A] hover:text-[#221BE7] hover:underline"
                                            >
                                                {{ vehiculo.cliente.nombre_razon_social }}
                                            </Link>
                                            <p v-if="vehiculo.cliente.ruc_ci" class="text-xs text-[#757575]">
                                                {{ vehiculo.cliente.ruc_ci }}
                                            </p>
                                        </div>
                                        <span v-else class="text-xs text-[#757575] italic">Sin titular registrado</span>
                                    </td>

                                    <td class="px-6 py-4">
                                        <div class="font-semibold text-[#1A1A1A]">
                                            {{ vehiculo.marca?.nombre || '' }} {{ vehiculo.modelo }}
                                        </div>
                                    </td>

                                    <td class="px-6 py-4 text-xs text-[#757575]">
                                        <span>{{ vehiculo.anio || 'Año N/D' }}</span>
                                        <span v-if="vehiculo.color" class="ml-1 text-[#1A1A1A]">({{ vehiculo.color }})</span>
                                    </td>

                                    <td class="px-6 py-4">
                                        <span class="text-xs font-mono font-medium text-[#1A1A1A]">
                                            {{ formatKm(vehiculo.kilometraje_actual) }}
                                        </span>
                                    </td>

                                    <td class="px-6 py-4">
                                        <span
                                            v-if="vehiculo.medida_cubierta_habitual"
                                            class="inline-flex items-center rounded-md bg-[#ecebfe] px-2 py-0.5 text-xs font-mono font-medium text-[#221BE7]"
                                        >
                                            {{ vehiculo.medida_cubierta_habitual }}
                                        </span>
                                        <span v-else class="text-xs text-[#757575] italic">-</span>
                                    </td>

                                    <td class="px-6 py-4 text-xs text-[#757575] max-w-xs truncate">
                                        {{ vehiculo.observaciones || '-' }}
                                    </td>
                                </tr>

                                <tr v-if="!cliente.vehiculos_atendidos || cliente.vehiculos_atendidos.length === 0">
                                    <td colspan="7" class="px-6 py-8 text-center text-sm text-[#757575]">
                                        No hay vehículos derivados registrados por este taller aún.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Vehicle Create / Edit Modal -->
        <Modal
            :show="isVehicleModalOpen"
            :title="editingVehicle ? 'Editar Datos del Vehículo' : 'Registrar Vehículo en Flota'"
            max-width="2xl"
            @close="closeVehicleModal"
        >
            <form class="space-y-4" @submit.prevent="submitVehicleForm">
                <!-- Mecánico o Taller Externo Asignable -->
                <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 space-y-3">
                    <div class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                        <AppIcon name="tool" class-name="h-4 w-4 text-[#221BE7]" />
                        <span>Mecánico o Taller Externo (Opcional - Trabajos de Tren Delantero)</span>
                    </div>

                    <div>
                        <select
                            v-model="vehicleForm.mecanico_id"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option value="">Seleccione taller mecánico registrado (opcional)...</option>
                            <option v-for="m in (mecanicos && mecanicos.length > 0 ? mecanicos : [])" :key="m.id" :value="m.id">
                                {{ m.nombre_razon_social }} {{ m.telefono ? `(${m.telefono})` : '' }}
                            </option>
                        </select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <input
                                v-model="vehicleForm.mecanico_nombre"
                                type="text"
                                placeholder="Nombre de mecánico que lo trae"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>
                        <div>
                            <input
                                v-model="vehicleForm.mecanico_telefono"
                                type="text"
                                placeholder="Teléfono del mecánico"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                        Chapa / Patente (Mercosur o Tradicional) *
                    </label>
                    <input
                        v-model="vehicleForm.patente"
                        type="text"
                        required
                        placeholder="Ej. ABC 123 o ABCD 123"
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm uppercase font-mono font-bold text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                    <p class="mt-1 text-[11px] text-[#757575]">Se guardará normalizada en mayúsculas sin guiones.</p>
                    <p v-if="vehicleForm.errors.patente" class="mt-1 text-xs text-red-600">
                        {{ vehicleForm.errors.patente }}
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Marca de Vehículo *
                        </label>
                        <select
                            v-model="vehicleForm.marca_id"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option :value="null">Seleccione marca (Toyota, Ford, etc.)...</option>
                            <option v-for="marca in marcas" :key="marca.id" :value="marca.id">
                                {{ marca.nombre }}
                            </option>
                        </select>
                        <p v-if="vehicleForm.errors.marca_id" class="mt-1 text-xs text-red-600">
                            {{ vehicleForm.errors.marca_id }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Modelo *
                        </label>
                        <input
                            v-model="vehicleForm.modelo"
                            type="text"
                            required
                            placeholder="Ej. Hilux D/C 4x4 o Onix"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="vehicleForm.errors.modelo" class="mt-1 text-xs text-red-600">
                            {{ vehicleForm.errors.modelo }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Año de Fabricación
                        </label>
                        <input
                            v-model.number="vehicleForm.anio"
                            type="number"
                            min="1950"
                            :max="new Date().getFullYear() + 1"
                            placeholder="Ej. 2023"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Color
                        </label>
                        <input
                            v-model="vehicleForm.color"
                            type="text"
                            placeholder="Ej. Blanco perlado"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Medida Cubierta Habitual
                        </label>
                        <input
                            v-model="vehicleForm.medida_cubierta_habitual"
                            type="text"
                            placeholder="Ej. 265/65 R17"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm font-mono text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Kilometraje Actual
                        </label>
                        <input
                            v-model.number="vehicleForm.kilometraje_actual"
                            type="number"
                            min="0"
                            placeholder="Ej. 85000"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                        Observaciones del Vehículo
                    </label>
                    <textarea
                        v-model="vehicleForm.observaciones"
                        rows="2"
                        placeholder="Nro. de móvil interno de flota, detalles particulares..."
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-[#E5E5E5] pt-4">
                    <button
                        type="button"
                        class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-sm font-medium text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                        @click="closeVehicleModal"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        :disabled="vehicleForm.processing"
                        class="rounded-xl bg-[#221BE7] px-4 py-2 text-sm font-semibold text-white hover:bg-[#1a15ba] focus:outline-none focus:ring-2 focus:ring-[#221BE7] disabled:opacity-50 transition-colors"
                    >
                        {{ editingVehicle ? 'Guardar Cambios' : 'Registrar Vehículo' }}
                    </button>
                </div>
            </form>
        </Modal>

        <!-- Edit Client Modal -->
        <Modal
            :show="isEditClientModalOpen"
            title="Editar Datos del Cliente"
            max-width="2xl"
            @close="isEditClientModalOpen = false"
        >
            <form class="space-y-4" @submit.prevent="submitClientEdit">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Nombre Completo o Razón Social *
                        </label>
                        <input
                            v-model="clientForm.nombre_razon_social"
                            type="text"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="clientForm.errors.nombre_razon_social" class="mt-1 text-xs text-red-600">
                            {{ clientForm.errors.nombre_razon_social }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Perfil / Tipo de Cliente *
                        </label>
                        <select
                            v-model="clientForm.tipo_cliente"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option value="particular">Cliente Particular</option>
                            <option value="taller_mecanico">Taller Mecánico Externo (Tren Delantero)</option>
                            <option value="flota">Flota Corporativa</option>
                        </select>
                        <p v-if="clientForm.errors.tipo_cliente" class="mt-1 text-xs text-red-600">
                            {{ clientForm.errors.tipo_cliente }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            RUC o Cédula de Identidad
                        </label>
                        <input
                            v-model="clientForm.ruc_ci"
                            type="text"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="clientForm.errors.ruc_ci" class="mt-1 text-xs text-red-600">
                            {{ clientForm.errors.ruc_ci }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Teléfono / Celular
                        </label>
                        <input
                            v-model="clientForm.telefono"
                            type="text"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="clientForm.errors.telefono" class="mt-1 text-xs text-red-600">
                            {{ clientForm.errors.telefono }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Correo Electrónico
                        </label>
                        <input
                            v-model="clientForm.email"
                            type="email"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="clientForm.errors.email" class="mt-1 text-xs text-red-600">
                            {{ clientForm.errors.email }}
                        </p>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Dirección
                        </label>
                        <input
                            v-model="clientForm.direccion"
                            type="text"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>
                </div>

                <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <span class="text-sm font-semibold text-[#1A1A1A]">Habilitar Cuenta Corriente</span>
                            <p class="text-xs text-[#757575]">Permite acumular órdenes para facturar o cobrar agrupado.</p>
                        </div>
                        <input
                            v-model="clientForm.permite_cuenta_corriente"
                            type="checkbox"
                            class="h-5 w-5 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                        />
                    </div>

                    <div v-if="clientForm.permite_cuenta_corriente">
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Límite de Crédito (Gs.)
                        </label>
                        <input
                            v-model.number="clientForm.limite_credito"
                            type="number"
                            min="0"
                            step="any"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                        Notas Internas
                    </label>
                    <textarea
                        v-model="clientForm.notas"
                        rows="2"
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                </div>

                <div class="flex items-center justify-between border-t border-[#E5E5E5] pt-4">
                    <label class="flex items-center gap-2 text-sm font-medium text-[#1A1A1A] cursor-pointer">
                        <input
                            v-model="clientForm.activo"
                            type="checkbox"
                            class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                        />
                        <span>Cliente Activo</span>
                    </label>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-sm font-medium text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                            @click="isEditClientModalOpen = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="clientForm.processing"
                            class="rounded-xl bg-[#221BE7] px-4 py-2 text-sm font-semibold text-white hover:bg-[#1a15ba] disabled:opacity-50 transition-colors"
                        >
                            Guardar Cambios
                        </button>
                    </div>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
