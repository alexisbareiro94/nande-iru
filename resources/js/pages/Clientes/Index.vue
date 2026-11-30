<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import Pagination from '../../components/ui/Pagination.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { usePermissions } from '../../composables/usePermissions';
import type { Cliente, PaginatedData } from '../../types';

const { canManageClients } = usePermissions();

const props = defineProps<{
    clientes: PaginatedData<Cliente>;
    filters: {
        search?: string;
        cuenta_corriente?: boolean | null;
        con_saldo?: boolean;
    };
    stats: {
        total_clientes: number;
        con_cuenta_corriente: number;
        con_saldo_pendiente: number;
        total_saldo_acumulado: number;
    };
    abrirModalCrear?: boolean;
    prefillData?: {
        nombre?: string;
        ruc?: string;
        busqueda?: string;
    };
}>();

const search = ref(props.filters.search || '');
const cuentaCorrienteFilter = ref<string>(
    props.filters.cuenta_corriente === null || props.filters.cuenta_corriente === undefined
        ? 'todos'
        : props.filters.cuenta_corriente ? 'si' : 'no'
);
const conSaldoFilter = ref(props.filters.con_saldo || false);

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

const applyFilters = () => {
    let ccParam: boolean | undefined = undefined;
    if (cuentaCorrienteFilter.value === 'si') ccParam = true;
    if (cuentaCorrienteFilter.value === 'no') ccParam = false;

    router.get(
        '/clientes',
        {
            search: search.value || undefined,
            cuenta_corriente: ccParam,
            con_saldo: conSaldoFilter.value || undefined,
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

// Modal and Form State
const isModalOpen = ref(false);
const editingCliente = ref<Cliente | null>(null);

const form = useForm({
    nombre_razon_social: '',
    tipo_cliente: 'particular' as 'particular' | 'taller_mecanico' | 'flota',
    ruc_ci: '',
    telefono: '',
    email: '',
    direccion: '',
    permite_cuenta_corriente: true,
    limite_credito: 0 as number | string,
    notas: '',
    activo: true,
});

const openCreateModal = () => {
    editingCliente.value = null;
    form.reset();
    form.clearErrors();
    form.tipo_cliente = 'particular';
    form.permite_cuenta_corriente = true;
    form.limite_credito = 0;
    form.activo = true;
    isModalOpen.value = true;
};

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const shouldOpen = Boolean(
        props.abrirModalCrear ||
        params.get('crear') === '1' ||
        params.get('create') === '1' ||
        params.get('nuevo') === '1'
    );

    if (shouldOpen) {
        openCreateModal();
        const busqueda = (props.prefillData?.busqueda || params.get('busqueda') || '').trim();
        const nombre = (props.prefillData?.nombre || params.get('nombre') || '').trim();
        const ruc = (props.prefillData?.ruc || params.get('ruc') || '').trim();

        if (nombre) {
            form.nombre_razon_social = nombre;
        } else if (busqueda) {
            // Si parece número de CI o formato RUC (ej. 1234567 o 80012345-6)
            if (/^[\d.-]+$/.test(busqueda)) {
                form.ruc_ci = busqueda;
            } else {
                form.nombre_razon_social = busqueda;
            }
        }

        if (ruc) {
            form.ruc_ci = ruc;
        }
    }
});

const openEditModal = (cliente: Cliente) => {
    editingCliente.value = cliente;
    form.clearErrors();
    form.nombre_razon_social = cliente.nombre_razon_social;
    form.tipo_cliente = cliente.tipo_cliente || 'particular';
    form.ruc_ci = cliente.ruc_ci || '';
    form.telefono = cliente.telefono || '';
    form.email = cliente.email || '';
    form.direccion = cliente.direccion || '';
    form.permite_cuenta_corriente = Boolean(cliente.permite_cuenta_corriente);
    form.limite_credito = Number(cliente.limite_credito);
    form.notas = cliente.notas || '';
    form.activo = Boolean(cliente.activo);
    isModalOpen.value = true;
};

const closeModal = () => {
    isModalOpen.value = false;
    editingCliente.value = null;
    form.reset();
};

const submitForm = () => {
    if (editingCliente.value) {
        form.put(`/clientes/${editingCliente.value.id}`, {
            onSuccess: () => closeModal(),
        });
    } else {
        form.post('/clientes', {
            onSuccess: () => closeModal(),
        });
    }
};

const deleteCliente = (cliente: Cliente) => {
    if (confirm(`¿Está seguro de eliminar al cliente "${cliente.nombre_razon_social}"?`)) {
        router.delete(`/clientes/${cliente.id}`);
    }
};

const formatCurrency = (val: number | string) => {
    const num = Number(val) || 0;
    return new Intl.NumberFormat('es-PY').format(num) + ' Gs.';
};

const getTipoClienteBadge = (tipo: string) => {
    switch (tipo) {
        case 'taller_mecanico':
            return { label: 'Taller Mecánico', bg: 'bg-[#ecebfe] text-[#221BE7]' };
        case 'flota':
            return { label: 'Flota', bg: 'bg-amber-50 text-amber-700' };
        default:
            return { label: 'Particular', bg: 'bg-[#F5F5F5] text-[#757575]' };
    }
};
</script>

<template>
    <AppLayout title="Cartera de Clientes">
        <div class="space-y-6">
            <!-- Header section -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">Cartera de Clientes</h1>
                    <p class="text-sm text-[#757575]">
                        Gestión de clientes particulares, flotas corporativas y condiciones de cuenta corriente.
                    </p>
                </div>
                <button
                    v-if="canManageClients"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-[#1a15ba] focus:outline-none focus:ring-2 focus:ring-[#221BE7] focus:ring-offset-2"
                    @click="openCreateModal"
                >
                    <AppIcon name="plus" class-name="h-4 w-4" />
                    <span>Nuevo Cliente</span>
                </button>
            </div>

            <!-- Stats KPI Cards -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Total Cartera</span>
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#F5F5F5] text-[#221BE7]">
                            <AppIcon name="users" class-name="h-5 w-5" />
                        </div>
                    </div>
                    <p class="mt-2 text-2xl font-bold text-[#1A1A1A]">{{ stats.total_clientes }}</p>
                    <p class="text-xs text-[#757575]">Clientes registrados</p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Con Cta. Corriente</span>
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#ecebfe] text-[#221BE7]">
                            <AppIcon name="credit-card" class-name="h-5 w-5" />
                        </div>
                    </div>
                    <p class="mt-2 text-2xl font-bold text-[#221BE7]">{{ stats.con_cuenta_corriente }}</p>
                    <p class="text-xs text-[#757575]">Crédito habilitado</p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Con Saldo Pendiente</span>
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-50 text-amber-700">
                            <AppIcon name="alert-circle" class-name="h-5 w-5" />
                        </div>
                    </div>
                    <p class="mt-2 text-2xl font-bold text-amber-700">{{ stats.con_saldo_pendiente }}</p>
                    <p class="text-xs text-[#757575]">Consumos pendientes</p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Deuda Acumulada</span>
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-red-50 text-red-600">
                            <AppIcon name="alert-triangle" class-name="h-5 w-5" />
                        </div>
                    </div>
                    <p class="mt-2 text-xl font-bold text-red-600 truncate">{{ formatCurrency(stats.total_saldo_acumulado) }}</p>
                    <p class="text-xs text-[#757575]">Total por cobrar</p>
                </div>
            </div>

            <!-- Filters Bar -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-12 md:items-center">
                    <div class="relative md:col-span-5">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-[#757575]">
                            <AppIcon name="search" class-name="h-4 w-4" />
                        </div>
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Buscar por nombre, razón social, RUC/CI o teléfono..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] py-2.5 pl-10 pr-4 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @input="handleSearchInput"
                        />
                    </div>

                    <div class="md:col-span-4">
                        <select
                            v-model="cuentaCorrienteFilter"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        >
                            <option value="todos">Cuenta Corriente: Todos</option>
                            <option value="si">Solo con Cuenta Corriente</option>
                            <option value="no">Sin Cuenta Corriente (Solo Contado)</option>
                        </select>
                    </div>

                    <div class="flex items-center gap-2 md:col-span-3">
                        <label class="flex items-center gap-2 text-sm font-medium text-[#1A1A1A] cursor-pointer select-none">
                            <input
                                v-model="conSaldoFilter"
                                type="checkbox"
                                class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                @change="applyFilters"
                            />
                            <span>Solo con deuda activa</span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Table of Clientes -->
            <div class="overflow-hidden rounded-2xl border border-[#E5E5E5] bg-white">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-[#1A1A1A]">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-xs font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th class="px-6 py-4">Cliente / Razón Social</th>
                                <th class="px-6 py-4">RUC / CI</th>
                                <th class="px-6 py-4">Contacto</th>
                                <th class="px-6 py-4 text-center">Flota</th>
                                <th class="px-6 py-4 text-right">Visitas / Gastado</th>
                                <th class="px-6 py-4">Cta. Corriente</th>
                                <th class="px-6 py-4 text-right">Saldo Pendiente</th>
                                <th class="px-6 py-4 text-center">Estado</th>
                                <th class="px-6 py-4 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr
                                v-for="cliente in clientes.data"
                                :key="cliente.id"
                                class="transition-colors hover:bg-[#F5F5F5]/60"
                            >
                                <td class="px-6 py-4">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <Link :href="`/clientes/${cliente.id}`" class="font-semibold text-[#1A1A1A] hover:text-[#221BE7] hover:underline">
                                            {{ cliente.nombre_razon_social }}
                                        </Link>
                                        <span
                                            class="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                            :class="getTipoClienteBadge(cliente.tipo_cliente || 'particular').bg"
                                        >
                                            {{ getTipoClienteBadge(cliente.tipo_cliente || 'particular').label }}
                                        </span>
                                    </div>
                                    <p v-if="cliente.direccion" class="text-xs text-[#757575] truncate max-w-xs">
                                        {{ cliente.direccion }}
                                    </p>
                                </td>

                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center rounded-lg border border-[#E5E5E5] bg-[#F5F5F5] px-2 py-1 text-xs font-mono font-semibold text-[#1A1A1A]">
                                        {{ cliente.ruc_ci || 'Sin Documento' }}
                                    </span>
                                </td>

                                <td class="px-6 py-4">
                                    <div class="space-y-0.5 text-xs">
                                        <div v-if="cliente.telefono" class="flex items-center gap-1.5 text-[#1A1A1A]">
                                            <AppIcon name="phone" class-name="h-3.5 w-3.5 text-[#757575]" />
                                            <span>{{ cliente.telefono }}</span>
                                        </div>
                                        <div v-if="cliente.email" class="flex items-center gap-1.5 text-[#757575]">
                                            <AppIcon name="mail" class-name="h-3.5 w-3.5 text-[#757575]" />
                                            <span class="truncate max-w-[160px]">{{ cliente.email }}</span>
                                        </div>
                                        <span v-if="!cliente.telefono && !cliente.email" class="text-[#757575] italic">
                                            Sin contacto
                                        </span>
                                    </div>
                                </td>

                                <td class="px-6 py-4 text-center">
                                    <Link
                                        :href="`/clientes/${cliente.id}`"
                                        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold transition-colors"
                                        :class="cliente.vehiculos_count && cliente.vehiculos_count > 0 ? 'bg-[#ecebfe] text-[#221BE7] hover:bg-[#221BE7] hover:text-white' : 'bg-[#F5F5F5] text-[#757575]'"
                                    >
                                        <AppIcon name="car" class-name="h-3.5 w-3.5" />
                                        <span>{{ cliente.vehiculos_count || 0 }}</span>
                                    </Link>
                                </td>

                                <td class="px-6 py-4 text-right">
                                    <Link
                                        :href="`/clientes/${cliente.id}`"
                                        class="inline-flex flex-col items-end hover:opacity-80 transition-opacity"
                                        title="Ver historial completo de visitas y consumo"
                                    >
                                        <span class="text-xs font-bold text-[#1A1A1A]">
                                            {{ formatCurrency(cliente.total_gastado || 0) }}
                                        </span>
                                        <span class="text-[11px] text-[#757575]">
                                            {{ cliente.visitas_count || 0 }} {{ (cliente.visitas_count || 0) === 1 ? 'visita' : 'visitas' }}
                                        </span>
                                    </Link>
                                </td>

                                <td class="px-6 py-4">
                                    <div class="space-y-1">
                                        <span
                                            class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium"
                                            :class="cliente.permite_cuenta_corriente ? 'bg-emerald-50 text-emerald-700' : 'bg-[#F5F5F5] text-[#757575]'"
                                        >
                                            {{ cliente.permite_cuenta_corriente ? 'Habilitada' : 'No Habilitada' }}
                                        </span>
                                        <p v-if="cliente.permite_cuenta_corriente && Number(cliente.limite_credito) > 0" class="text-[11px] text-[#757575]">
                                            Límite: {{ formatCurrency(cliente.limite_credito) }}
                                        </p>
                                    </div>
                                </td>

                                <td class="px-6 py-4 text-right">
                                    <span
                                        class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-semibold"
                                        :class="Number(cliente.saldo_pendiente_cache) > 0 ? 'bg-red-50 text-red-700 font-bold' : 'text-[#757575]'"
                                    >
                                        {{ formatCurrency(cliente.saldo_pendiente_cache) }}
                                    </span>
                                </td>

                                <td class="px-6 py-4 text-center">
                                    <span
                                        class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                                        :class="cliente.activo ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600'"
                                    >
                                        {{ cliente.activo ? 'Activo' : 'Inactivo' }}
                                    </span>
                                </td>

                                <td class="px-6 py-4 text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        <Link
                                            :href="`/clientes/${cliente.id}`"
                                            class="rounded-lg p-1.5 text-[#757575] hover:bg-[#ecebfe] hover:text-[#221BE7] transition-colors"
                                            title="Ver Ficha y Flota"
                                        >
                                            <AppIcon name="eye" class-name="h-4 w-4" />
                                        </Link>
                                        <button
                                            v-if="canManageClients"
                                            type="button"
                                            class="rounded-lg p-1.5 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#221BE7] transition-colors"
                                            title="Editar Cliente"
                                            @click="openEditModal(cliente)"
                                        >
                                            <AppIcon name="edit" class-name="h-4 w-4" />
                                        </button>
                                        <button
                                            v-if="canManageClients"
                                            type="button"
                                            class="rounded-lg p-1.5 text-[#757575] hover:bg-red-50 hover:text-red-600 transition-colors"
                                            title="Eliminar Cliente"
                                            @click="deleteCliente(cliente)"
                                        >
                                            <AppIcon name="trash" class-name="h-4 w-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="clientes.data.length === 0">
                                <td colspan="9" class="px-6 py-12 text-center text-sm text-[#757575]">
                                    <div class="flex flex-col items-center justify-center gap-2">
                                        <AppIcon name="users" class-name="h-8 w-8 text-[#B1B1B1]" />
                                        <p class="font-medium">No se encontraron clientes registrados.</p>
                                        <p class="text-xs">Haga clic en "Nuevo Cliente" para dar de alta su cartera.</p>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="clientes.links && clientes.links.length > 0" class="border-t border-[#E5E5E5] p-4">
                    <Pagination :links="clientes.links" />
                </div>
            </div>
        </div>

        <!-- Create / Edit Client Modal -->
        <Modal
            :show="isModalOpen"
            :title="editingCliente ? 'Editar Ficha del Cliente' : 'Registrar Nuevo Cliente'"
            max-width="2xl"
            @close="closeModal"
        >
            <form class="space-y-4" @submit.prevent="submitForm">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Nombre Completo o Razón Social *
                        </label>
                        <input
                            v-model="form.nombre_razon_social"
                            type="text"
                            required
                            placeholder="Ej. Distribuidora del Este S.A., Taller San José o Juan Pérez"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="form.errors.nombre_razon_social" class="mt-1 text-xs text-red-600">
                            {{ form.errors.nombre_razon_social }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Perfil / Tipo de Cliente *
                        </label>
                        <select
                            v-model="form.tipo_cliente"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option value="particular">Particular</option>
                            <option value="taller_mecanico">Taller Mecánico Externo (Tren Delantero)</option>
                            <option value="flota">Flota Corporativa</option>
                        </select>
                        <p v-if="form.errors.tipo_cliente" class="mt-1 text-xs text-red-600">
                            {{ form.errors.tipo_cliente }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            RUC o Cédula de Identidad
                        </label>
                        <input
                            v-model="form.ruc_ci"
                            type="text"
                            placeholder="Ej. 80012345-6 o 4567890"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="form.errors.ruc_ci" class="mt-1 text-xs text-red-600">
                            {{ form.errors.ruc_ci }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Teléfono / Celular
                        </label>
                        <input
                            v-model="form.telefono"
                            type="text"
                            placeholder="Ej. 0981 123456"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="form.errors.telefono" class="mt-1 text-xs text-red-600">
                            {{ form.errors.telefono }}
                        </p>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Correo Electrónico
                        </label>
                        <input
                            v-model="form.email"
                            type="email"
                            placeholder="contacto@cliente.com.py"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="form.errors.email" class="mt-1 text-xs text-red-600">
                            {{ form.errors.email }}
                        </p>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Dirección Particular o Fiscal
                        </label>
                        <input
                            v-model="form.direccion"
                            type="text"
                            placeholder="Ciudad, Barrio, Calle..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="form.errors.direccion" class="mt-1 text-xs text-red-600">
                            {{ form.errors.direccion }}
                        </p>
                    </div>
                </div>

                <!-- Commercial condition section -->
                <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <span class="text-sm font-semibold text-[#1A1A1A]">Habilitar Cuenta Corriente</span>
                            <p class="text-xs text-[#757575]">Permite retirar vehículos y acumular cargos para liquidación fin de mes.</p>
                        </div>
                        <input
                            v-model="form.permite_cuenta_corriente"
                            type="checkbox"
                            class="h-5 w-5 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                        />
                    </div>

                    <div v-if="form.permite_cuenta_corriente">
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Límite de Crédito (Gs.)
                        </label>
                        <input
                            v-model.number="form.limite_credito"
                            type="number"
                            min="0"
                            step="any"
                            placeholder="0 para sin límite"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p class="mt-1 text-[11px] text-[#757575]">
                            Monto máximo acumulable en órdenes impagas (0 = ilimitado).
                        </p>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                        Notas u Observaciones Internas
                    </label>
                    <textarea
                        v-model="form.notas"
                        rows="2"
                        placeholder="Instrucciones especiales de facturación, contactos autorizados a retirar..."
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                </div>

                <div class="flex items-center justify-between border-t border-[#E5E5E5] pt-4">
                    <label class="flex items-center gap-2 text-sm font-medium text-[#1A1A1A] cursor-pointer">
                        <input
                            v-model="form.activo"
                            type="checkbox"
                            class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                        />
                        <span>Cliente Activo</span>
                    </label>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-sm font-medium text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                            @click="closeModal"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="rounded-xl bg-[#221BE7] px-4 py-2 text-sm font-semibold text-white hover:bg-[#1a15ba] focus:outline-none focus:ring-2 focus:ring-[#221BE7] disabled:opacity-50 transition-colors"
                        >
                            {{ editingCliente ? 'Guardar Cambios' : 'Registrar Cliente' }}
                        </button>
                    </div>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
