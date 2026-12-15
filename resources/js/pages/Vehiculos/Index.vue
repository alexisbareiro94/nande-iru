<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import Pagination from '../../components/ui/Pagination.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { usePermissions } from '../../composables/usePermissions';
import type { Cliente, Marca, PaginatedData, Vehiculo } from '../../types';

const { canManageVehicles } = usePermissions();

const props = defineProps<{
    vehiculos: PaginatedData<Vehiculo>;
    marcas: Marca[];
    clientes: Cliente[];
    mecanicos?: Cliente[];
    filters: {
        search?: string;
        marca_id?: number | null;
        cliente_id?: number | null;
    };
    stats: {
        total_vehiculos: number;
        marcas_activas: number;
    };
}>();

const search = ref(props.filters.search || '');
const marcaIdFilter = ref<number | string>(props.filters.marca_id || '');
const clienteIdFilter = ref<number | string>(props.filters.cliente_id || '');

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

const applyFilters = () => {
    router.get(
        '/vehiculos',
        {
            search: search.value || undefined,
            marca_id: marcaIdFilter.value ? Number(marcaIdFilter.value) : undefined,
            cliente_id: clienteIdFilter.value ? Number(clienteIdFilter.value) : undefined,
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
const editingVehiculo = ref<Vehiculo | null>(null);

const form = useForm({
    cliente_id: '' as number | string,
    mecanico_id: '' as number | string,
    mecanico_nombre: '',
    mecanico_telefono: '',
    marca_id: '' as number | string,
    patente: '',
    modelo: '',
    anio: null as number | null,
    color: '',
    medida_cubierta_habitual: '',
    kilometraje_actual: null as number | null,
    observaciones: '',
});

const openCreateModal = () => {
    editingVehiculo.value = null;
    form.reset();
    form.clearErrors();
    form.cliente_id = '';
    form.mecanico_id = '';
    form.mecanico_nombre = '';
    form.mecanico_telefono = '';
    form.marca_id = '';
    isModalOpen.value = true;
};

const openEditModal = (vehiculo: Vehiculo) => {
    editingVehiculo.value = vehiculo;
    form.clearErrors();
    form.cliente_id = vehiculo.cliente_id || '';
    form.mecanico_id = vehiculo.mecanico_id || '';
    form.mecanico_nombre = vehiculo.mecanico_nombre || '';
    form.mecanico_telefono = vehiculo.mecanico_telefono || '';
    form.marca_id = vehiculo.marca_id || '';
    form.patente = vehiculo.patente;
    form.modelo = vehiculo.modelo;
    form.anio = vehiculo.anio;
    form.color = vehiculo.color || '';
    form.medida_cubierta_habitual = vehiculo.medida_cubierta_habitual || '';
    form.kilometraje_actual = vehiculo.kilometraje_actual;
    form.observaciones = vehiculo.observaciones || '';
    isModalOpen.value = true;
};

const closeModal = () => {
    isModalOpen.value = false;
    editingVehiculo.value = null;
    form.reset();
};

const submitForm = () => {
    const payload = {
        cliente_id: form.cliente_id ? Number(form.cliente_id) : null,
        mecanico_id: form.mecanico_id ? Number(form.mecanico_id) : null,
        mecanico_nombre: form.mecanico_nombre ? form.mecanico_nombre.trim() : null,
        mecanico_telefono: form.mecanico_telefono ? form.mecanico_telefono.trim() : null,
        marca_id: form.marca_id ? Number(form.marca_id) : null,
        patente: form.patente,
        modelo: form.modelo,
        anio: form.anio ? Number(form.anio) : null,
        color: form.color,
        medida_cubierta_habitual: form.medida_cubierta_habitual,
        kilometraje_actual: form.kilometraje_actual ? Number(form.kilometraje_actual) : null,
        observaciones: form.observaciones,
    };

    if (editingVehiculo.value) {
        form.transform(() => payload).put(`/vehiculos/${editingVehiculo.value.id}`, {
            onSuccess: () => closeModal(),
        });
    } else {
        form.transform(() => payload).post('/vehiculos', {
            onSuccess: () => closeModal(),
        });
    }
};

const deleteVehiculo = (vehiculo: Vehiculo) => {
    if (confirm(`¿Está seguro de eliminar el vehículo con chapa "${vehiculo.patente}"?`)) {
        router.delete(`/vehiculos/${vehiculo.id}`);
    }
};

const formatKm = (km: number | null) => {
    if (km === null || km === undefined) return 'No registrado';
    return new Intl.NumberFormat('es-PY').format(km) + ' km';
};
</script>

<template>
    <AppLayout title="Parque Automotor y Flota">
        <div class="space-y-6">
            <!-- Header section -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">Parque Automotor y Flotas</h1>
                    <p class="text-sm text-[#757575]">
                        Registro y trazabilidad de vehículos atendidos, historial de kilometraje y medidas de cubiertas.
                    </p>
                </div>
                <button
                    v-if="canManageVehicles"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-[#1a15ba] focus:outline-none focus:ring-2 focus:ring-[#221BE7] focus:ring-offset-2"
                    @click="openCreateModal"
                >
                    <AppIcon name="plus" class-name="h-4 w-4" />
                    <span>Nuevo Vehículo</span>
                </button>
            </div>

            <!-- Stats KPI Cards -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Total Flota / Parque</span>
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#ecebfe] text-[#221BE7]">
                            <AppIcon name="car" class-name="h-5 w-5" />
                        </div>
                    </div>
                    <p class="mt-2 text-2xl font-bold text-[#1A1A1A]">{{ stats.total_vehiculos }}</p>
                    <p class="text-xs text-[#757575]">Vehículos con chapa registrada</p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Marcas en Atención</span>
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#F5F5F5] text-[#221BE7]">
                            <AppIcon name="tag" class-name="h-5 w-5" />
                        </div>
                    </div>
                    <p class="mt-2 text-2xl font-bold text-[#221BE7]">{{ stats.marcas_activas }}</p>
                    <p class="text-xs text-[#757575]">Fabricantes de vehículos atendidos</p>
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
                            placeholder="Buscar por chapa, modelo, medida o cliente..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] py-2.5 pl-10 pr-4 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @input="handleSearchInput"
                        />
                    </div>

                    <div class="md:col-span-3">
                        <select
                            v-model="marcaIdFilter"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        >
                            <option value="">Todas las marcas</option>
                            <option v-for="marca in marcas" :key="marca.id" :value="marca.id">
                                {{ marca.nombre }}
                            </option>
                        </select>
                    </div>

                    <div class="md:col-span-4">
                        <select
                            v-model="clienteIdFilter"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        >
                            <option value="">Todos los clientes</option>
                            <option v-for="cliente in clientes" :key="cliente.id" :value="cliente.id">
                                {{ cliente.nombre_razon_social }}
                            </option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Table of Vehículos -->
            <div class="overflow-hidden rounded-2xl border border-[#E5E5E5] bg-white">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-[#1A1A1A]">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-xs font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th class="px-6 py-4">Chapa / Patente</th>
                                <th class="px-6 py-4">Dueño / Titular</th>
                                <th class="px-6 py-4">Mecánico / Taller Externo</th>
                                <th class="px-6 py-4">Marca y Modelo</th>
                                <th class="px-6 py-4">Año / Color</th>
                                <th class="px-6 py-4">Kilometraje Actual</th>
                                <th class="px-6 py-4">Medida Habitual</th>
                                <th class="px-6 py-4 text-center">Visitas</th>
                                <th class="px-6 py-4 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr
                                v-for="vehiculo in vehiculos.data"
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
                                    <span v-else class="text-xs text-[#757575] italic">Sin Dueño</span>
                                </td>

                                <td class="px-6 py-4">
                                    <div v-if="vehiculo.mecanico" class="space-y-0.5">
                                        <Link
                                            :href="`/clientes/${vehiculo.mecanico.id}`"
                                            class="inline-flex items-center gap-1 text-xs font-semibold text-[#221BE7] hover:underline"
                                        >
                                            <AppIcon name="tool" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                                            <span>{{ vehiculo.mecanico.nombre_razon_social }}</span>
                                        </Link>
                                        <p v-if="vehiculo.mecanico_nombre && vehiculo.mecanico_nombre !== vehiculo.mecanico.nombre_razon_social" class="text-[11px] text-[#757575]">
                                            Contacto: {{ vehiculo.mecanico_nombre }}
                                        </p>
                                        <p v-if="vehiculo.mecanico_telefono || vehiculo.mecanico.telefono" class="text-[11px] text-[#757575]">
                                            Tel: {{ vehiculo.mecanico_telefono || vehiculo.mecanico.telefono }}
                                        </p>
                                    </div>
                                    <div v-else-if="vehiculo.mecanico_nombre" class="space-y-0.5 text-xs">
                                        <div class="inline-flex items-center gap-1 font-medium text-[#1A1A1A]">
                                            <AppIcon name="tool" class-name="h-3.5 w-3.5 text-[#757575]" />
                                            <span>{{ vehiculo.mecanico_nombre }}</span>
                                        </div>
                                        <p v-if="vehiculo.mecanico_telefono" class="text-[11px] text-[#757575]">
                                            Tel: {{ vehiculo.mecanico_telefono }}
                                        </p>
                                    </div>
                                    <span v-else class="text-xs text-[#757575] italic">Particular / Sin taller</span>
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
                                    <span v-else class="text-xs text-[#757575] italic">No registrada</span>
                                </td>

                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex items-center rounded-full bg-[#F5F5F5] px-2.5 py-0.5 text-xs font-semibold text-[#1A1A1A]">
                                        {{ vehiculo.ordenes_trabajo_count || 0 }}
                                    </span>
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
                                            v-if="canManageVehicles"
                                            type="button"
                                            class="rounded-lg p-1.5 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#221BE7] transition-colors"
                                            title="Editar Vehículo"
                                            @click="openEditModal(vehiculo)"
                                        >
                                            <AppIcon name="edit" class-name="h-4 w-4" />
                                        </button>
                                        <button
                                            v-if="canManageVehicles"
                                            type="button"
                                            class="rounded-lg p-1.5 text-[#757575] hover:bg-red-50 hover:text-red-600 transition-colors"
                                            title="Eliminar Vehículo"
                                            @click="deleteVehiculo(vehiculo)"
                                        >
                                            <AppIcon name="trash" class-name="h-4 w-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="vehiculos.data.length === 0">
                                <td colspan="9" class="px-6 py-12 text-center text-sm text-[#757575]">
                                    <div class="flex flex-col items-center justify-center gap-2">
                                        <AppIcon name="car" class-name="h-8 w-8 text-[#B1B1B1]" />
                                        <p class="font-medium">No se encontraron vehículos registrados.</p>
                                        <p class="text-xs">Haga clic en "Nuevo Vehículo" para dar de alta una camioneta o auto en la flota.</p>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="vehiculos.links && vehiculos.links.length > 0" class="border-t border-[#E5E5E5] p-4">
                    <Pagination :links="vehiculos.links" />
                </div>
            </div>
        </div>

        <!-- Create / Edit Vehicle Modal -->
        <Modal
            :show="isModalOpen"
            :title="editingVehiculo ? 'Editar Vehículo' : 'Registrar Nuevo Vehículo'"
            max-width="2xl"
            @close="closeModal"
        >
            <form class="space-y-4" @submit.prevent="submitForm">
                <!-- Personas Asociadas -->
                <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4 space-y-4">
                    <div class="flex items-center gap-2 border-b border-[#E5E5E5] pb-2">
                        <AppIcon name="users" class-name="h-4 w-4 text-[#221BE7]" />
                        <span class="text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Personas Asociadas al Vehículo
                        </span>
                    </div>

                    <!-- Dueño / Cliente Titular -->
                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            1. Cliente Propietario / Dueño <span class="text-xs font-normal text-[#757575] normal-case">(Opcional)</span>
                        </label>
                        <select
                            v-model="form.cliente_id"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option value="">-- Sin cliente asignado (Opcional) --</option>
                            <option v-for="c in clientes" :key="c.id" :value="c.id">
                                {{ c.nombre_razon_social }} {{ c.ruc_ci ? `(${c.ruc_ci})` : '' }}
                            </option>
                        </select>
                        <p class="mt-1 text-[11px] text-[#757575]">
                            Titular legal del vehículo
                        </p>
                        <p v-if="form.errors.cliente_id" class="mt-1 text-xs text-red-600">
                            {{ form.errors.cliente_id }}
                        </p>
                    </div>

                    <!-- Mecánico o Taller Externo -->
                    <div class="border-t border-[#E5E5E5] pt-3 space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                                2. Mecánico o Taller Externo <span class="text-xs font-normal text-[#757575] normal-case">(Opcional)</span>
                            </label>
                            <select
                                v-model="form.mecanico_id"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            >
                                <option value="">Seleccione taller registrado (si aplica)...</option>
                                <option
                                    v-for="m in (mecanicos && mecanicos.length > 0 ? mecanicos : clientes)"
                                    :key="m.id"
                                    :value="m.id"
                                >
                                    {{ m.nombre_razon_social }} {{ m.telefono ? `(${m.telefono})` : '' }}
                                </option>
                            </select>
                            <p v-if="form.errors.mecanico_id" class="mt-1 text-xs text-red-600">
                                {{ form.errors.mecanico_id }}
                            </p>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-[#757575] uppercase tracking-wider mb-1">
                                    Nombre del Mecánico que lo trae
                                </label>
                                <input
                                    v-model="form.mecanico_nombre"
                                    type="text"
                                    placeholder="Ej. Ramón Valdés (o taller no registrado)"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-[#757575] uppercase tracking-wider mb-1">
                                    Teléfono del Mecánico
                                </label>
                                <input
                                    v-model="form.mecanico_telefono"
                                    type="text"
                                    placeholder="Ej. 0981 889900"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Datos Técnicos del Vehículo -->
                <div>
                    <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                        Chapa / Patente (Mercosur o Tradicional) *
                    </label>
                    <input
                        v-model="form.patente"
                        type="text"
                        required
                        placeholder="Ej. ABC 123 o ABCD 123"
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm uppercase font-mono font-bold text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                    <p class="mt-1 text-[11px] text-[#757575]">Se guarda normalizada automáticamente en mayúsculas sin guiones.</p>
                    <p v-if="form.errors.patente" class="mt-1 text-xs text-red-600">
                        {{ form.errors.patente }}
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Marca de Vehículo
                        </label>
                        <select
                            v-model="form.marca_id"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option value="">Seleccione marca (Toyota, Ford, etc.)...</option>
                            <option v-for="marca in marcas" :key="marca.id" :value="marca.id">
                                {{ marca.nombre }}
                            </option>
                        </select>
                        <p v-if="form.errors.marca_id" class="mt-1 text-xs text-red-600">
                            {{ form.errors.marca_id }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Modelo *
                        </label>
                        <input
                            v-model="form.modelo"
                            type="text"
                            required
                            placeholder="Ej. Hilux D/C 4x4 o Onix"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="form.errors.modelo" class="mt-1 text-xs text-red-600">
                            {{ form.errors.modelo }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Año
                        </label>
                        <input
                            v-model.number="form.anio"
                            type="number"
                            min="1950"
                            :max="new Date().getFullYear() + 1"
                            placeholder="Ej. 2022"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Color
                        </label>
                        <input
                            v-model="form.color"
                            type="text"
                            placeholder="Ej. Gris plata"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Medida Habitual Cubiertas
                        </label>
                        <input
                            v-model="form.medida_cubierta_habitual"
                            type="text"
                            placeholder="Ej. 265/70 R16"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm font-mono text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Kilometraje Actual
                        </label>
                        <input
                            v-model.number="form.kilometraje_actual"
                            type="number"
                            min="0"
                            placeholder="Ej. 120000"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                        Observaciones
                    </label>
                    <textarea
                        v-model="form.observaciones"
                        rows="2"
                        placeholder="Nro. de móvil, notas de tren delantero, especificaciones..."
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-[#E5E5E5] pt-4">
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
                        {{ editingVehiculo ? 'Guardar Cambios' : 'Registrar Vehículo' }}
                    </button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
