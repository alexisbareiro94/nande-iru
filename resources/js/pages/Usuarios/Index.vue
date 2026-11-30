<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import Pagination from '../../components/ui/Pagination.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { PaginatedData, RolOption, User } from '../../types';

interface EmpleadoOption {
    id: number;
    nombre_completo: string;
    cargo: string;
    user_id: number | null;
    activo: boolean;
}

const props = defineProps<{
    users: PaginatedData<User>;
    roles: RolOption[];
    empleados_disponibles: EmpleadoOption[];
    filters: {
        search?: string;
        rol?: string | null;
        activo?: boolean | null;
    };
    stats: {
        total: number;
        activos: number;
        inactivos: number;
        administradores: number;
    };
}>();

const page = usePage();
const authUserId = computed(() => (page.props.auth?.user as User | undefined)?.id);

// Search and Filters
const search = ref(props.filters.search || '');
const rolFilter = ref(props.filters.rol || '');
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
        '/usuarios',
        {
            search: search.value || undefined,
            rol: rolFilter.value || undefined,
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

const resetFilters = () => {
    search.value = '';
    rolFilter.value = '';
    activoFilter.value = 'todos';
    applyFilters();
};

// Modal and Form State
const isModalOpen = ref(false);
const editingUser = ref<User | null>(null);

const form = useForm({
    name: '',
    username: '',
    email: '',
    password: '',
    rol: 'cajero',
    activo: true,
    empleado_id: null as number | null,
});

const isEditingSelf = computed(() => {
    return editingUser.value !== null && editingUser.value.id === authUserId.value;
});

const openCreateModal = () => {
    editingUser.value = null;
    form.reset();
    form.clearErrors();
    form.username = '';
    form.rol = 'cajero';
    form.activo = true;
    form.empleado_id = null;
    isModalOpen.value = true;
};

const openEditModal = (user: User) => {
    editingUser.value = user;
    form.clearErrors();
    form.name = user.name;
    form.username = (user.username as string) || '';
    form.email = user.email;
    form.password = '';
    const r = user.rol;
    form.rol = typeof r === 'string' ? r : ((r as unknown as { value: string })?.value || 'cajero');
    form.activo = user.activo;
    form.empleado_id = user.empleado?.id ?? null;
    isModalOpen.value = true;
};

const closeModal = () => {
    isModalOpen.value = false;
    editingUser.value = null;
    form.reset();
    form.clearErrors();
};

const submitForm = () => {
    if (editingUser.value) {
        form.put(`/usuarios/${editingUser.value.id}`, {
            onSuccess: () => {
                closeModal();
            },
        });
    } else {
        form.post('/usuarios', {
            onSuccess: () => {
                closeModal();
            },
        });
    }
};

const toggleUserStatus = (user: User) => {
    if (user.id === authUserId.value) {
        return;
    }
    router.patch(`/usuarios/${user.id}/toggle-activo`, {}, {
        preserveScroll: true,
    });
};

const getRoleBadgeClasses = (rol: string | { value: string }): string => {
    const roleValue = typeof rol === 'string' ? rol : rol?.value;
    switch (roleValue) {
        case 'admin':
            return 'bg-[#221BE7]/10 text-[#221BE7] border border-[#221BE7]/20';
        case 'jefe_taller':
            return 'bg-amber-50 text-amber-800 border border-amber-200';
        case 'cajero':
            return 'bg-emerald-50 text-emerald-800 border border-emerald-200';
        case 'vendedor':
            return 'bg-sky-50 text-sky-800 border border-sky-200';
        case 'lectura':
        default:
            return 'bg-gray-100 text-gray-700 border border-gray-200';
    }
};

const getRoleLabel = (rol: string | { value: string; label?: string }): string => {
    if (typeof rol === 'object' && rol?.label) {
        return rol.label;
    }
    const val = typeof rol === 'string' ? rol : rol?.value;
    const found = props.roles.find(r => r.value === val);
    return found ? found.label : (val || 'Sin rol');
};

const formatDate = (dateStr: string | null | undefined): string => {
    if (!dateStr) return 'Sin registro';
    try {
        const d = new Date(dateStr);
        return new Intl.DateTimeFormat('es-PY', {
            dateStyle: 'medium',
            timeStyle: 'short',
        }).format(d);
    } catch {
        return dateStr;
    }
};
</script>

<template>
    <AppLayout title="Gestión de Usuarios">
        <div class="space-y-6 p-4 sm:p-6 lg:p-8">
            <!-- Header Section -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                        Gestión de Usuarios y Accesos
                    </h1>
                    <p class="mt-1 text-sm text-[#757575]">
                        Administración de operadores, roles del sistema, credenciales y perfiles de nómina.
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-sm font-semibold text-white shadow-xs hover:bg-[#1a14b8] focus:outline-none focus:ring-2 focus:ring-[#221BE7] focus:ring-offset-2 transition-colors shrink-0"
                    @click="openCreateModal"
                >
                    <AppIcon name="user-plus" class-name="h-4 w-4" />
                    <span>Nuevo Usuario</span>
                </button>
            </div>

            <!-- Stats Overview Cards -->
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Total Usuarios</span>
                        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#F5F5F5] text-[#1A1A1A]">
                            <AppIcon name="users" class-name="h-4 w-4" />
                        </div>
                    </div>
                    <p class="mt-3 text-2xl font-bold text-[#1A1A1A]">{{ stats.total }}</p>
                    <p class="mt-0.5 text-xs text-[#757575]">Cuentas en el taller</p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Activos</span>
                        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                            <AppIcon name="check" class-name="h-4 w-4" />
                        </div>
                    </div>
                    <p class="mt-3 text-2xl font-bold text-emerald-700">{{ stats.activos }}</p>
                    <p class="mt-0.5 text-xs text-emerald-600">Acceso habilitado</p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Inactivos</span>
                        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-gray-100 text-gray-600">
                            <AppIcon name="x" class-name="h-4 w-4" />
                        </div>
                    </div>
                    <p class="mt-3 text-2xl font-bold text-gray-700">{{ stats.inactivos }}</p>
                    <p class="mt-0.5 text-xs text-[#757575]">Acceso bloqueado</p>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Administradores</span>
                        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#221BE7]/10 text-[#221BE7]">
                            <AppIcon name="shield-check" class-name="h-4 w-4" />
                        </div>
                    </div>
                    <p class="mt-3 text-2xl font-bold text-[#221BE7]">{{ stats.administradores }}</p>
                    <p class="mt-0.5 text-xs text-[#757575]">Control total</p>
                </div>
            </div>

            <!-- Filters Section -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <!-- Search Input -->
                    <div class="relative">
                        <AppIcon
                            name="search"
                            class-name="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#757575]"
                        />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Buscar por nombre o email..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] py-2 pl-9 pr-3 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7] transition-colors"
                            @input="handleSearchInput"
                        />
                    </div>

                    <!-- Role Filter -->
                    <div>
                        <select
                            v-model="rolFilter"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] py-2 px-3 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7] transition-colors"
                            @change="applyFilters"
                        >
                            <option value="">Todos los roles</option>
                            <option v-for="role in roles" :key="role.value" :value="role.value">
                                {{ role.label }}
                            </option>
                        </select>
                    </div>

                    <!-- Active Status Filter -->
                    <div>
                        <select
                            v-model="activoFilter"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] py-2 px-3 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7] transition-colors"
                            @change="applyFilters"
                        >
                            <option value="todos">Todos los estados</option>
                            <option value="si">Solo activos</option>
                            <option value="no">Solo inactivos</option>
                        </select>
                    </div>

                    <!-- Reset Filters Button -->
                    <div class="flex items-center">
                        <button
                            type="button"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white py-2 px-3 text-xs font-semibold text-[#757575] hover:bg-[#F5F5F5] hover:text-[#1A1A1A] transition-colors"
                            @click="resetFilters"
                        >
                            Restablecer filtros
                        </button>
                    </div>
                </div>
            </div>

            <!-- Users Table Card -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-[#1A1A1A]">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5]/60 text-xs font-semibold uppercase text-[#757575]">
                            <tr>
                                <th scope="col" class="px-5 py-3.5">Usuario</th>
                                <th scope="col" class="px-5 py-3.5">Rol del Sistema</th>
                                <th scope="col" class="px-5 py-3.5">Empleado Nómina</th>
                                <th scope="col" class="px-5 py-3.5">Estado</th>
                                <th scope="col" class="px-5 py-3.5">Último Acceso</th>
                                <th scope="col" class="px-5 py-3.5 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr
                                v-for="user in users.data"
                                :key="user.id"
                                class="hover:bg-[#F5F5F5]/40 transition-colors"
                            >
                                <!-- User name & email -->
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#221BE7]/10 font-bold text-xs text-[#221BE7]">
                                            {{ user.name ? user.name.charAt(0).toUpperCase() : 'U' }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5">
                                                <span class="font-semibold text-[#1A1A1A] truncate">{{ user.name }}</span>
                                                <span
                                                    v-if="user.id === authUserId"
                                                    class="rounded-md bg-[#221BE7]/10 px-1.5 py-0.5 text-[10px] font-bold text-[#221BE7]"
                                                >
                                                    Tú
                                                </span>
                                            </div>
                                            <div class="flex items-center gap-1.5 text-xs text-[#757575] truncate">
                                                <span v-if="user.username" class="font-medium text-[#221BE7]">@{{ user.username }}</span>
                                                <span v-if="user.username">&bull;</span>
                                                <span>{{ user.email }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Role badge -->
                                <td class="px-5 py-4">
                                    <span
                                        class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-semibold"
                                        :class="getRoleBadgeClasses(user.rol)"
                                    >
                                        {{ getRoleLabel(user.rol) }}
                                    </span>
                                </td>

                                <!-- Linked employee -->
                                <td class="px-5 py-4">
                                    <div v-if="user.empleado" class="flex flex-col">
                                        <span class="font-medium text-[#1A1A1A]">
                                            {{ user.empleado.nombre_completo }}
                                        </span>
                                        <span class="text-xs text-[#757575] capitalize">
                                            Cargo: {{ user.empleado.cargo }}
                                        </span>
                                    </div>
                                    <span v-else class="text-xs italic text-[#757575]">
                                        Sin empleado vinculado
                                    </span>
                                </td>

                                <!-- Status -->
                                <td class="px-5 py-4">
                                    <span
                                        v-if="user.activo"
                                        class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 border border-emerald-200"
                                    >
                                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-600" />
                                        Activo
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold text-gray-600 border border-gray-200"
                                    >
                                        <span class="h-1.5 w-1.5 rounded-full bg-gray-400" />
                                        Inactivo
                                    </span>
                                </td>

                                <!-- Last access -->
                                <td class="px-5 py-4 text-xs text-[#757575]">
                                    {{ formatDate(user.ultimo_acceso_at) }}
                                </td>

                                <!-- Actions -->
                                <td class="px-5 py-4 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <!-- Edit button -->
                                        <button
                                            type="button"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[#E5E5E5] bg-white text-[#1A1A1A] hover:border-[#221BE7] hover:text-[#221BE7] transition-colors focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                            title="Editar usuario"
                                            @click="openEditModal(user)"
                                        >
                                            <AppIcon name="edit" class-name="h-4 w-4" />
                                        </button>

                                        <!-- Toggle Status button -->
                                        <button
                                            type="button"
                                            :disabled="user.id === authUserId"
                                            class="inline-flex h-8 px-2.5 items-center justify-center gap-1 rounded-lg border text-xs font-semibold transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
                                            :class="[
                                                user.activo
                                                    ? 'border-red-200 bg-red-50/50 text-red-700 hover:bg-red-50 hover:border-red-300'
                                                    : 'border-emerald-200 bg-emerald-50/50 text-emerald-700 hover:bg-emerald-50 hover:border-emerald-300'
                                            ]"
                                            :title="user.id === authUserId ? 'No puedes desactivar tu propia cuenta' : (user.activo ? 'Desactivar acceso' : 'Habilitar acceso')"
                                            @click="toggleUserStatus(user)"
                                        >
                                            <AppIcon :name="user.activo ? 'x' : 'check'" class-name="h-3.5 w-3.5" />
                                            <span>{{ user.activo ? 'Desactivar' : 'Activar' }}</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Empty state -->
                            <tr v-if="users.data.length === 0">
                                <td colspan="6" class="px-5 py-12 text-center">
                                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-[#F5F5F5] text-[#757575]">
                                        <AppIcon name="users" class-name="h-6 w-6" />
                                    </div>
                                    <h3 class="mt-3 text-sm font-semibold text-[#1A1A1A]">No se encontraron usuarios</h3>
                                    <p class="mt-1 text-xs text-[#757575]">
                                        Prueba ajustando los términos de búsqueda o los filtros seleccionados.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="users.links.length > 3" class="border-t border-[#E5E5E5] px-5 py-3">
                    <Pagination :links="users.links" />
                </div>
            </div>
        </div>

        <!-- Modal Create / Edit User -->
        <Modal
            :show="isModalOpen"
            :title="editingUser ? `Editar Usuario: ${editingUser.name}` : 'Registrar Nuevo Usuario'"
            max-width="lg"
            @close="closeModal"
        >
            <form class="space-y-4" @submit.prevent="submitForm">
                <!-- Name -->
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                        Nombre Completo <span class="text-red-500">*</span>
                    </label>
                    <input
                        v-model="form.name"
                        type="text"
                        required
                        maxlength="120"
                        placeholder="Ej. Juan Pérez"
                        class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7] transition-colors"
                        :class="{ 'border-red-500': form.errors.name }"
                    />
                    <p v-if="form.errors.name" class="mt-1 text-xs text-red-600">
                        {{ form.errors.name }}
                    </p>
                </div>

                <!-- Username -->
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                        Nombre de Usuario (Login)
                        <span class="text-[11px] font-normal lowercase text-[#757575]">(opcional para iniciar sesión)</span>
                    </label>
                    <div class="relative mt-1.5">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-[#757575]">
                            <span class="text-sm font-semibold">@</span>
                        </div>
                        <input
                            v-model="form.username"
                            type="text"
                            maxlength="60"
                            placeholder="ej: juan.perez"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] py-2.5 pl-8 pr-3.5 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7] transition-colors"
                            :class="{ 'border-red-500': form.errors.username }"
                        />
                    </div>
                    <p class="mt-0.5 text-[11px] text-[#757575]">Permite iniciar sesión con este alias en vez del correo electrónico.</p>
                    <p v-if="form.errors.username" class="mt-1 text-xs text-red-600">
                        {{ form.errors.username }}
                    </p>
                </div>

                <!-- Email -->
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                        Correo Electrónico <span class="text-red-500">*</span>
                    </label>
                    <input
                        v-model="form.email"
                        type="email"
                        required
                        maxlength="150"
                        placeholder="ejemplo@nandeiru.com.py"
                        class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7] transition-colors"
                        :class="{ 'border-red-500': form.errors.email }"
                    />
                    <p v-if="form.errors.email" class="mt-1 text-xs text-red-600">
                        {{ form.errors.email }}
                    </p>
                </div>

                <!-- Password -->
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                        Contraseña
                        <span v-if="!editingUser" class="text-red-500">*</span>
                        <span v-else class="text-[11px] font-normal lowercase text-[#757575]">(dejar en blanco para conservar actual)</span>
                    </label>
                    <input
                        v-model="form.password"
                        type="password"
                        :required="!editingUser"
                        minlength="8"
                        placeholder="Mínimo 8 caracteres"
                        class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7] transition-colors"
                        :class="{ 'border-red-500': form.errors.password }"
                    />
                    <p v-if="form.errors.password" class="mt-1 text-xs text-red-600">
                        {{ form.errors.password }}
                    </p>
                </div>

                <!-- Role -->
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                        Rol del Usuario <span class="text-red-500">*</span>
                    </label>
                    <select
                        v-model="form.rol"
                        required
                        :disabled="isEditingSelf"
                        class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7] transition-colors disabled:opacity-60 disabled:cursor-not-allowed"
                        :class="{ 'border-red-500': form.errors.rol }"
                    >
                        <option v-for="role in roles" :key="role.value" :value="role.value">
                            {{ role.label }} — {{ role.description }}
                        </option>
                    </select>
                    <p v-if="isEditingSelf" class="mt-1 text-xs text-[#757575]">
                        No puedes cambiar tu propio rol de administrador.
                    </p>
                    <p v-if="form.errors.rol" class="mt-1 text-xs text-red-600">
                        {{ form.errors.rol }}
                    </p>
                </div>

                <!-- Linked Employee -->
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                        Vincular con Perfil de Empleado (Opcional)
                    </label>
                    <select
                        v-model="form.empleado_id"
                        class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7] transition-colors"
                        :class="{ 'border-red-500': form.errors.empleado_id }"
                    >
                        <option :value="null">Ningún empleado vinculado</option>
                        <option
                            v-for="emp in empleados_disponibles"
                            :key="emp.id"
                            :value="emp.id"
                        >
                            {{ emp.nombre_completo }} ({{ emp.cargo }})
                            <template v-if="emp.user_id && emp.user_id !== editingUser?.id">
                                — actualmente asignado a otro usuario
                            </template>
                        </option>
                    </select>
                    <p class="mt-1 text-[11px] text-[#757575]">
                        Permite asociar las comisiones de taller y ventas al usuario autenticado.
                    </p>
                    <p v-if="form.errors.empleado_id" class="mt-1 text-xs text-red-600">
                        {{ form.errors.empleado_id }}
                    </p>
                </div>

                <!-- Status Active checkbox -->
                <div class="pt-2">
                    <label class="inline-flex items-center gap-2.5 cursor-pointer">
                        <input
                            v-model="form.activo"
                            type="checkbox"
                            :disabled="isEditingSelf"
                            class="h-4 w-4 rounded text-[#221BE7] focus:ring-[#221BE7] border-[#E5E5E5] disabled:opacity-50"
                        />
                        <span class="text-sm font-medium text-[#1A1A1A]">
                            Cuenta de usuario activa (permite iniciar sesión)
                        </span>
                    </label>
                    <p v-if="isEditingSelf" class="text-xs text-[#757575] ml-6">
                        No puedes desactivar tu propia cuenta mientras estás conectado.
                    </p>
                </div>

                <!-- Actions -->
                <div class="flex items-center justify-end gap-3 pt-4 border-t border-[#E5E5E5]">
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
                        class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-[#1a14b8] focus:outline-none focus:ring-2 focus:ring-[#221BE7] transition-colors disabled:opacity-50"
                    >
                        <AppIcon v-if="form.processing" name="refresh-cw" class-name="h-4 w-4 animate-spin" />
                        <span>{{ editingUser ? 'Actualizar Usuario' : 'Crear Usuario' }}</span>
                    </button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
