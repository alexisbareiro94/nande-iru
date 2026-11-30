<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import Pagination from '../../components/ui/Pagination.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { Empleado, PaginatedData, User } from '../../types';

const props = defineProps<{
    empleados: PaginatedData<Empleado>;
    cargos: Array<{ value: string; label: string }>;
    modalidades_pago: Array<{ value: string; label: string }>;
    roles?: Array<{ value: string; label: string; description: string }>;
    users: User[];
    filters: {
        search?: string;
        cargo?: string | null;
        modalidad_pago?: string | null;
        activo?: boolean | null;
    };
    stats: {
        total_empleados: number;
        tecnicos_taller: number;
        salario_base_total: number;
    };
}>();

const search = ref(props.filters.search || '');
const cargoFilter = ref(props.filters.cargo || '');
const modalidadFilter = ref(props.filters.modalidad_pago || '');
const activoFilter = ref<string>(
    props.filters.activo === null || props.filters.activo === undefined
        ? 'todos'
        : props.filters.activo ? 'si' : 'no'
);

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

const applyFilters = () => {
    let actParam: boolean | undefined = undefined;
    if (activoFilter.value === 'si') actParam = true;
    if (activoFilter.value === 'no') actParam = false;

    router.get(
        '/empleados',
        {
            search: search.value || undefined,
            cargo: cargoFilter.value || undefined,
            modalidad_pago: modalidadFilter.value || undefined,
            activo: actParam,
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
const editingEmpleado = ref<Empleado | null>(null);
const userAccessMode = ref<'ninguno' | 'nuevo' | 'existente'>('ninguno');

const getDefaultRoleForCargo = (cargo: string): string => {
    switch (cargo) {
        case 'cajero':
            return 'cajero';
        case 'vendedor':
            return 'vendedor';
        case 'administrativo':
            return 'admin';
        case 'mecanico':
        case 'alineador':
        case 'gomero':
        default:
            return 'jefe_taller';
    }
};

const form = useForm({
    user_id: null as number | null,
    crear_usuario: false,
    usuario_nombre: '',
    usuario_username: '',
    usuario_email: '',
    usuario_password: '',
    usuario_rol: 'jefe_taller',
    nombre_completo: '',
    documento_ci: '',
    telefono: '',
    cargo: 'alineador',
    modalidad_pago: 'mensual',
    salario_base: 0 as number | string,
    porcentaje_comision: 0 as number | string,
    fecha_ingreso: '',
    activo: true,
});

const setUserAccessMode = (mode: 'ninguno' | 'nuevo' | 'existente') => {
    userAccessMode.value = mode;
    if (mode === 'nuevo') {
        form.crear_usuario = true;
        if (!editingEmpleado.value?.user) {
            form.user_id = null;
        }
        if (!form.usuario_nombre && form.nombre_completo) {
            form.usuario_nombre = form.nombre_completo;
        }
        if (!form.usuario_rol) {
            form.usuario_rol = getDefaultRoleForCargo(form.cargo);
        }
    } else if (mode === 'existente') {
        form.crear_usuario = false;
    } else {
        form.crear_usuario = false;
        form.user_id = null;
    }
};

const onCargoChange = () => {
    if (userAccessMode.value === 'nuevo' && !form.usuario_rol) {
        form.usuario_rol = getDefaultRoleForCargo(form.cargo);
    }
};

const openCreateModal = () => {
    editingEmpleado.value = null;
    form.reset();
    form.clearErrors();
    form.cargo = props.cargos.length > 0 ? props.cargos[0].value : 'alineador';
    form.modalidad_pago = 'mensual';
    form.salario_base = 0;
    form.porcentaje_comision = 0;
    form.activo = true;
    userAccessMode.value = 'ninguno';
    form.crear_usuario = false;
    form.usuario_nombre = '';
    form.usuario_username = '';
    form.usuario_email = '';
    form.usuario_password = '';
    form.usuario_rol = getDefaultRoleForCargo(form.cargo);
    isModalOpen.value = true;
};

const openEditModal = (empleado: Empleado) => {
    editingEmpleado.value = empleado;
    form.clearErrors();
    form.user_id = empleado.user_id;
    form.nombre_completo = empleado.nombre_completo;
    form.documento_ci = empleado.documento_ci;
    form.telefono = empleado.telefono || '';
    form.cargo = empleado.cargo;
    form.modalidad_pago = empleado.modalidad_pago;
    form.salario_base = Number(empleado.salario_base);
    form.porcentaje_comision = Number(empleado.porcentaje_comision);
    form.fecha_ingreso = empleado.fecha_ingreso ? empleado.fecha_ingreso.split('T')[0] : '';
    form.activo = Boolean(empleado.activo);

    if (empleado.user) {
        userAccessMode.value = 'nuevo';
        form.crear_usuario = false;
        form.usuario_nombre = empleado.user.name || '';
        form.usuario_username = (empleado.user.username as string) || '';
        form.usuario_email = empleado.user.email || '';
        form.usuario_password = '';
        const r = empleado.user.rol;
        form.usuario_rol = typeof r === 'string' ? r : ((r as unknown as { value?: string })?.value || getDefaultRoleForCargo(empleado.cargo));
    } else {
        userAccessMode.value = 'ninguno';
        form.crear_usuario = false;
        form.usuario_nombre = '';
        form.usuario_username = '';
        form.usuario_email = '';
        form.usuario_password = '';
        form.usuario_rol = getDefaultRoleForCargo(empleado.cargo);
    }

    isModalOpen.value = true;
};

const closeModal = () => {
    isModalOpen.value = false;
    editingEmpleado.value = null;
    form.reset();
    form.clearErrors();
};

const submitForm = () => {
    const isNew = userAccessMode.value === 'nuevo';
    const isNone = userAccessMode.value === 'ninguno';

    const payload = {
        user_id: isNone ? null : (form.user_id ? Number(form.user_id) : null),
        crear_usuario: isNew && !editingEmpleado.value?.user,
        usuario_nombre: isNew ? (form.usuario_nombre || form.nombre_completo || null) : null,
        usuario_username: isNew ? (form.usuario_username || null) : null,
        usuario_email: isNew ? (form.usuario_email || null) : null,
        usuario_password: isNew ? (form.usuario_password || null) : null,
        usuario_rol: isNew ? (form.usuario_rol || null) : null,
        nombre_completo: form.nombre_completo,
        documento_ci: form.documento_ci,
        telefono: form.telefono,
        cargo: form.cargo,
        modalidad_pago: form.modalidad_pago,
        salario_base: Number(form.salario_base),
        porcentaje_comision: Number(form.porcentaje_comision),
        fecha_ingreso: form.fecha_ingreso || null,
        activo: Boolean(form.activo),
    };

    if (editingEmpleado.value) {
        form.transform(() => payload).put(`/empleados/${editingEmpleado.value.id}`, {
            onSuccess: () => closeModal(),
        });
    } else {
        form.transform(() => payload).post('/empleados', {
            onSuccess: () => closeModal(),
        });
    }
};

const deleteEmpleado = (empleado: Empleado) => {
    if (confirm(`¿Está seguro de eliminar al empleado "${empleado.nombre_completo}"?`)) {
        router.delete(`/empleados/${empleado.id}`);
    }
};

const formatCurrency = (val: number | string) => {
    const num = Number(val) || 0;
    return new Intl.NumberFormat('es-PY').format(num) + ' Gs.';
};

const getCargoBadgeClass = (cargo: string) => {
    switch (cargo) {
        case 'alineador':
            return 'bg-[#ecebfe] text-[#221BE7] font-semibold';
        case 'gomero':
            return 'bg-amber-50 text-amber-700 font-semibold';
        case 'cajero':
            return 'bg-emerald-50 text-emerald-700 font-semibold';
        case 'vendedor':
            return 'bg-cyan-50 text-cyan-700 font-semibold';
        default:
            return 'bg-[#F5F5F5] text-[#1A1A1A]';
    }
};
</script>

<template>
    <AppLayout title="Nómina de Personal">
        <div class="space-y-6">
            <!-- Header section -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">Personal y Técnicos del Taller</h1>
                    <p class="text-sm text-[#757575]">
                        Gestión del equipo de alineadores, gomeros, cajeros, salarios base y comisiones operativas.
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-[#1a15ba] focus:outline-none focus:ring-2 focus:ring-[#221BE7] focus:ring-offset-2"
                    @click="openCreateModal"
                >
                    <AppIcon name="plus" class-name="h-4 w-4" />
                    <span>Nuevo Empleado</span>
                </button>
            </div>

            <!-- Stats KPI Cards -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Nómina Activa</span>
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#F5F5F5] text-[#221BE7]">
                            <AppIcon name="user-check" class-name="h-5 w-5" />
                        </div>
                    </div>
                    <p class="mt-2 text-2xl font-bold text-[#1A1A1A]">{{ stats.total_empleados }}</p>
                    <p class="text-xs text-[#757575]">Personal registrado en la empresa</p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Técnicos de Pista</span>
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#ecebfe] text-[#221BE7]">
                            <AppIcon name="wrench" class-name="h-5 w-5" />
                        </div>
                    </div>
                    <p class="mt-2 text-2xl font-bold text-[#221BE7]">{{ stats.tecnicos_taller }}</p>
                    <p class="text-xs text-[#757575]">Alineadores y gomeros operativos</p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Salario Base Acumulado</span>
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                            <AppIcon name="credit-card" class-name="h-5 w-5" />
                        </div>
                    </div>
                    <p class="mt-2 text-xl font-bold text-emerald-700 truncate">{{ formatCurrency(stats.salario_base_total) }}</p>
                    <p class="text-xs text-[#757575]">Monto fijo mensual presupuestado</p>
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
                            placeholder="Buscar por nombre, cédula o teléfono..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] py-2.5 pl-10 pr-4 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @input="handleSearchInput"
                        />
                    </div>

                    <div class="md:col-span-3">
                        <select
                            v-model="cargoFilter"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        >
                            <option value="">Todos los cargos</option>
                            <option v-for="c in cargos" :key="c.value" :value="c.value">
                                {{ c.label }}
                            </option>
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <select
                            v-model="modalidadFilter"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        >
                            <option value="">Modalidad: Todas</option>
                            <option v-for="m in modalidades_pago" :key="m.value" :value="m.value">
                                {{ m.label }}
                            </option>
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <select
                            v-model="activoFilter"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        >
                            <option value="todos">Estado: Todos</option>
                            <option value="si">Solo Activos</option>
                            <option value="no">Inactivos</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Table of Empleados -->
            <div class="overflow-hidden rounded-2xl border border-[#E5E5E5] bg-white">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-[#1A1A1A]">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-xs font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th class="px-6 py-4">Empleado / Personal</th>
                                <th class="px-6 py-4">Cédula (CI)</th>
                                <th class="px-6 py-4">Cargo / Función</th>
                                <th class="px-6 py-4">Modalidad</th>
                                <th class="px-6 py-4 text-right">Salario Base</th>
                                <th class="px-6 py-4 text-center">Comisión</th>
                                <th class="px-6 py-4">Contacto</th>
                                <th class="px-6 py-4 text-center">Estado</th>
                                <th class="px-6 py-4 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr
                                v-for="empleado in empleados.data"
                                :key="empleado.id"
                                class="transition-colors hover:bg-[#F5F5F5]/60"
                            >
                                <td class="px-6 py-4">
                                    <div class="font-semibold text-[#1A1A1A]">
                                        {{ empleado.nombre_completo }}
                                    </div>
                                    <div v-if="empleado.user" class="inline-flex items-center gap-1.5 text-[11px] text-[#757575]">
                                        <AppIcon name="user" class-name="h-3 w-3 text-[#221BE7]" />
                                        <span>
                                            <strong v-if="empleado.user.username" class="font-medium text-[#1A1A1A]">@{{ empleado.user.username }}</strong>
                                            <span v-if="empleado.user.username"> &bull; </span>
                                            <span>{{ empleado.user.email }}</span>
                                        </span>
                                    </div>
                                    <div v-else class="text-[11px] text-[#B1B1B1] italic">
                                        Sin usuario de acceso
                                    </div>
                                </td>

                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center rounded-lg border border-[#E5E5E5] bg-[#F5F5F5] px-2 py-1 text-xs font-mono font-semibold text-[#1A1A1A]">
                                        {{ empleado.documento_ci }}
                                    </span>
                                </td>

                                <td class="px-6 py-4">
                                    <span
                                        class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs capitalize"
                                        :class="getCargoBadgeClass(empleado.cargo)"
                                    >
                                        {{ empleado.cargo }}
                                    </span>
                                </td>

                                <td class="px-6 py-4 text-xs text-[#757575] capitalize">
                                    {{ empleado.modalidad_pago }}
                                </td>

                                <td class="px-6 py-4 text-right font-medium text-[#1A1A1A]">
                                    {{ formatCurrency(empleado.salario_base) }}
                                </td>

                                <td class="px-6 py-4 text-center">
                                    <span
                                        class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold"
                                        :class="Number(empleado.porcentaje_comision) > 0 ? 'bg-amber-50 text-amber-700' : 'text-[#757575]'"
                                    >
                                        {{ Number(empleado.porcentaje_comision) }}%
                                    </span>
                                </td>

                                <td class="px-6 py-4 text-xs">
                                    <div v-if="empleado.telefono" class="flex items-center gap-1.5 text-[#1A1A1A]">
                                        <AppIcon name="phone" class-name="h-3.5 w-3.5 text-[#757575]" />
                                        <span>{{ empleado.telefono }}</span>
                                    </div>
                                    <span v-else class="text-[#757575] italic">Sin teléfono</span>
                                </td>

                                <td class="px-6 py-4 text-center">
                                    <span
                                        class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                                        :class="empleado.activo ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600'"
                                    >
                                        {{ empleado.activo ? 'Activo' : 'Inactivo' }}
                                    </span>
                                </td>

                                <td class="px-6 py-4 text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        <button
                                            type="button"
                                            class="rounded-lg p-1.5 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#221BE7] transition-colors"
                                            title="Editar Empleado"
                                            @click="openEditModal(empleado)"
                                        >
                                            <AppIcon name="edit" class-name="h-4 w-4" />
                                        </button>
                                        <button
                                            type="button"
                                            class="rounded-lg p-1.5 text-[#757575] hover:bg-red-50 hover:text-red-600 transition-colors"
                                            title="Eliminar Empleado"
                                            @click="deleteEmpleado(empleado)"
                                        >
                                            <AppIcon name="trash" class-name="h-4 w-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="empleados.data.length === 0">
                                <td colspan="9" class="px-6 py-12 text-center text-sm text-[#757575]">
                                    <div class="flex flex-col items-center justify-center gap-2">
                                        <AppIcon name="user-check" class-name="h-8 w-8 text-[#B1B1B1]" />
                                        <p class="font-medium">No se encontraron empleados registrados.</p>
                                        <p class="text-xs">Haga clic en "Nuevo Empleado" para registrar alineadores, gomeros o personal de caja.</p>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="empleados.links && empleados.links.length > 0" class="border-t border-[#E5E5E5] p-4">
                    <Pagination :links="empleados.links" />
                </div>
            </div>
        </div>

        <!-- Create / Edit Empleado Modal -->
        <Modal
            :show="isModalOpen"
            :title="editingEmpleado ? 'Editar Ficha del Empleado' : 'Registrar Nuevo Empleado'"
            max-width="2xl"
            @close="closeModal"
        >
            <form class="space-y-4" @submit.prevent="submitForm">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Nombre Completo *
                        </label>
                        <input
                            v-model="form.nombre_completo"
                            type="text"
                            required
                            placeholder="Ej. Roberto Benítez"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="form.errors.nombre_completo" class="mt-1 text-xs text-red-600">
                            {{ form.errors.nombre_completo }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Documento de Identidad (CI) *
                        </label>
                        <input
                            v-model="form.documento_ci"
                            type="text"
                            required
                            placeholder="Ej. 3456789"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="form.errors.documento_ci" class="mt-1 text-xs text-red-600">
                            {{ form.errors.documento_ci }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Teléfono / Celular
                        </label>
                        <input
                            v-model="form.telefono"
                            type="text"
                            placeholder="Ej. 0981 333444"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="form.errors.telefono" class="mt-1 text-xs text-red-600">
                            {{ form.errors.telefono }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Cargo / Función *
                        </label>
                        <select
                            v-model="form.cargo"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="onCargoChange"
                        >
                            <option v-for="c in cargos" :key="c.value" :value="c.value">
                                {{ c.label }}
                            </option>
                        </select>
                        <p v-if="form.errors.cargo" class="mt-1 text-xs text-red-600">
                            {{ form.errors.cargo }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Modalidad de Pago *
                        </label>
                        <select
                            v-model="form.modalidad_pago"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option v-for="m in modalidades_pago" :key="m.value" :value="m.value">
                                {{ m.label }}
                            </option>
                        </select>
                        <p v-if="form.errors.modalidad_pago" class="mt-1 text-xs text-red-600">
                            {{ form.errors.modalidad_pago }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Salario Base (Gs.) *
                        </label>
                        <input
                            v-model.number="form.salario_base"
                            type="number"
                            min="0"
                            step="any"
                            required
                            placeholder="Ej. 3500000"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="form.errors.salario_base" class="mt-1 text-xs text-red-600">
                            {{ form.errors.salario_base }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Comisión por Servicios (%) *
                        </label>
                        <input
                            v-model.number="form.porcentaje_comision"
                            type="number"
                            min="0"
                            max="100"
                            step="any"
                            required
                            placeholder="Ej. 10"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p class="mt-0.5 text-[11px] text-[#757575]">% acreditado por mano de obra realizada en taller.</p>
                        <p v-if="form.errors.porcentaje_comision" class="mt-1 text-xs text-red-600">
                            {{ form.errors.porcentaje_comision }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Fecha de Ingreso
                        </label>
                        <input
                            v-model="form.fecha_ingreso"
                            type="date"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="form.errors.fecha_ingreso" class="mt-1 text-xs text-red-600">
                            {{ form.errors.fecha_ingreso }}
                        </p>
                    </div>

                    <!-- Sección de Acceso al Sistema y Credenciales -->
                    <div class="sm:col-span-2 rounded-2xl border border-[#E5E5E5] bg-[#F5F5F5]/60 p-4 space-y-3.5">
                        <div class="flex items-center gap-2.5">
                            <div class="flex h-8 w-8 items-center justify-center rounded-xl bg-[#221BE7]/10 text-[#221BE7]">
                                <AppIcon name="lock" class-name="h-4 w-4" />
                            </div>
                            <div>
                                <h4 class="text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    Acceso al Sistema y Credenciales
                                </h4>
                                <p class="text-[11px] text-[#757575]">
                                    Permite que este empleado inicie sesión en el sistema con su propio usuario o correo.
                                </p>
                            </div>
                        </div>

                        <!-- Selector Segmentado de Modo -->
                        <div class="grid grid-cols-3 gap-1.5 rounded-xl bg-white p-1 border border-[#E5E5E5]">
                            <button
                                type="button"
                                class="rounded-lg py-2 text-xs font-semibold transition-colors"
                                :class="userAccessMode === 'ninguno' ? 'bg-[#221BE7] text-white shadow-sm' : 'text-[#757575] hover:text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                                @click="setUserAccessMode('ninguno')"
                            >
                                Sin acceso
                            </button>
                            <button
                                type="button"
                                class="rounded-lg py-2 text-xs font-semibold transition-colors"
                                :class="userAccessMode === 'nuevo' ? 'bg-[#221BE7] text-white shadow-sm' : 'text-[#757575] hover:text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                                @click="setUserAccessMode('nuevo')"
                            >
                                {{ editingEmpleado?.user ? 'Credenciales de Acceso' : 'Crear Usuario' }}
                            </button>
                            <button
                                type="button"
                                class="rounded-lg py-2 text-xs font-semibold transition-colors"
                                :class="userAccessMode === 'existente' ? 'bg-[#221BE7] text-white shadow-sm' : 'text-[#757575] hover:text-[#1A1A1A] hover:bg-[#F5F5F5]'"
                                @click="setUserAccessMode('existente')"
                            >
                                Vincular Existente
                            </button>
                        </div>

                        <!-- Panel: Crear / Gestionar Credenciales de Usuario -->
                        <div v-if="userAccessMode === 'nuevo'" class="rounded-xl border border-[#E5E5E5] bg-white p-4 space-y-3">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <!-- Nombre de Usuario (Login) -->
                                <div>
                                    <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A] mb-1">
                                        Nombre de Usuario (Login)
                                    </label>
                                    <div class="relative">
                                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-[#757575]">
                                            <span class="text-xs font-bold">@</span>
                                        </div>
                                        <input
                                            v-model="form.usuario_username"
                                            type="text"
                                            maxlength="60"
                                            placeholder="ej: roberto.taller"
                                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] py-2 pl-7 pr-3 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                            :class="{ 'border-red-500': form.errors.usuario_username }"
                                        />
                                    </div>
                                    <p class="mt-1 text-[11px] text-[#757575]">
                                        Identificador para iniciar sesión directamente.
                                    </p>
                                    <p v-if="form.errors.usuario_username" class="mt-1 text-xs text-red-600">
                                        {{ form.errors.usuario_username }}
                                    </p>
                                </div>

                                <!-- Contraseña de Acceso -->
                                <div>
                                    <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A] mb-1">
                                        Contraseña
                                        <span v-if="!editingEmpleado?.user" class="text-red-500">*</span>
                                        <span v-else class="text-[10px] font-normal lowercase text-[#757575]">(opcional)</span>
                                    </label>
                                    <input
                                        v-model="form.usuario_password"
                                        type="password"
                                        :required="!editingEmpleado?.user"
                                        minlength="8"
                                        placeholder="Mínimo 8 caracteres"
                                        class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                        :class="{ 'border-red-500': form.errors.usuario_password }"
                                    />
                                    <p class="mt-1 text-[11px] text-[#757575]">
                                        {{ editingEmpleado?.user ? 'Dejar en blanco para mantener la contraseña actual.' : 'Mínimo 8 caracteres.' }}
                                    </p>
                                    <p v-if="form.errors.usuario_password" class="mt-1 text-xs text-red-600">
                                        {{ form.errors.usuario_password }}
                                    </p>
                                </div>

                                <!-- Correo Electrónico -->
                                <div>
                                    <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A] mb-1">
                                        Correo Electrónico
                                        <span class="text-[10px] font-normal lowercase text-[#757575]">(opcional)</span>
                                    </label>
                                    <input
                                        v-model="form.usuario_email"
                                        type="email"
                                        maxlength="150"
                                        placeholder="ej: roberto@nandeiru.com.py"
                                        class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                        :class="{ 'border-red-500': form.errors.usuario_email }"
                                    />
                                    <p class="mt-1 text-[11px] text-[#757575]">
                                        Si se omite, se generará uno automáticamente.
                                    </p>
                                    <p v-if="form.errors.usuario_email" class="mt-1 text-xs text-red-600">
                                        {{ form.errors.usuario_email }}
                                    </p>
                                </div>

                                <!-- Rol en el Sistema -->
                                <div>
                                    <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A] mb-1">
                                        Rol del Usuario <span class="text-red-500">*</span>
                                    </label>
                                    <select
                                        v-model="form.usuario_rol"
                                        required
                                        class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                        :class="{ 'border-red-500': form.errors.usuario_rol }"
                                    >
                                        <option v-for="r in roles" :key="r.value" :value="r.value">
                                            {{ r.label }}
                                        </option>
                                    </select>
                                    <p class="mt-1 text-[11px] text-[#757575]">
                                        Determina los módulos a los que tendrá acceso.
                                    </p>
                                    <p v-if="form.errors.usuario_rol" class="mt-1 text-xs text-red-600">
                                        {{ form.errors.usuario_rol }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Panel: Vincular Usuario Existente -->
                        <div v-else-if="userAccessMode === 'existente'" class="rounded-xl border border-[#E5E5E5] bg-white p-4">
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A] mb-1">
                                Seleccionar Usuario Existente
                            </label>
                            <select
                                v-model="form.user_id"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                :class="{ 'border-red-500': form.errors.user_id }"
                            >
                                <option :value="null">-- Seleccionar cuenta existente --</option>
                                <option v-for="u in users" :key="u.id" :value="u.id">
                                    {{ u.name }} <template v-if="u.username">(@{{ u.username }})</template> - {{ u.email }}
                                </option>
                            </select>
                            <p class="mt-1 text-[11px] text-[#757575]">
                                Vincula este empleado con una cuenta de usuario ya registrada en el taller.
                            </p>
                            <p v-if="form.errors.user_id" class="mt-1 text-xs text-red-600">
                                {{ form.errors.user_id }}
                            </p>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-between border-t border-[#E5E5E5] pt-4">
                    <label class="flex items-center gap-2 text-sm font-medium text-[#1A1A1A] cursor-pointer">
                        <input
                            v-model="form.activo"
                            type="checkbox"
                            class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                        />
                        <span>Empleado Activo</span>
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
                            {{ editingEmpleado ? 'Guardar Cambios' : 'Registrar Empleado' }}
                        </button>
                    </div>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
