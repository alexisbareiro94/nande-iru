<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AppIcon from '../../components/ui/AppIcon.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { Empleado, User } from '../../types';

const props = defineProps<{
    user: User & {
        empleado?: Empleado | null;
    };
}>();

const formProfile = useForm({
    name: props.user.name,
    email: props.user.email,
});

const formPassword = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const updateProfile = () => {
    formProfile.put('/perfil', {
        preserveScroll: true,
    });
};

const updatePassword = () => {
    formPassword.put('/perfil/password', {
        preserveScroll: true,
        onSuccess: () => {
            formPassword.reset();
        },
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
    switch (val) {
        case 'admin':
            return 'Administrador';
        case 'jefe_taller':
            return 'Jefe de Taller';
        case 'cajero':
            return 'Cajero';
        case 'vendedor':
            return 'Vendedor';
        case 'lectura':
            return 'Solo Lectura';
        default:
            return val || 'Usuario';
    }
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
    <AppLayout title="Mi Perfil">
        <div class="space-y-6 p-4 sm:p-6 lg:p-8 max-w-5xl mx-auto">
            <!-- Header Section -->
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                    Mi Perfil y Seguridad
                </h1>
                <p class="mt-1 text-sm text-[#757575]">
                    Administra tus datos de identificación personal, credenciales de inicio de sesión y consulta tu ficha de empleado.
                </p>
            </div>

            <!-- Profile Overview Summary Card -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6">
                <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-center gap-4">
                        <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-[#221BE7] text-2xl font-bold text-white shadow-xs">
                            {{ user.name ? user.name.charAt(0).toUpperCase() : 'U' }}
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-lg font-bold text-[#1A1A1A]">{{ user.name }}</h2>
                                <span
                                    class="inline-flex items-center rounded-lg px-2.5 py-0.5 text-xs font-semibold"
                                    :class="getRoleBadgeClasses(user.rol)"
                                >
                                    {{ getRoleLabel(user.rol) }}
                                </span>
                            </div>
                            <p class="text-sm text-[#757575] mt-0.5">{{ user.email }}</p>
                            <div class="mt-2 flex flex-wrap items-center gap-4 text-xs text-[#757575]">
                                <span class="flex items-center gap-1.5">
                                    <span class="h-2 w-2 rounded-full" :class="user.activo ? 'bg-emerald-500' : 'bg-gray-400'" />
                                    {{ user.activo ? 'Cuenta activa' : 'Cuenta inactiva' }}
                                </span>
                                <span>•</span>
                                <span>Miembro desde: {{ formatDate(user.created_at) }}</span>
                                <span>•</span>
                                <span>Último acceso: {{ formatDate(user.ultimo_acceso_at) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Two-column forms layout -->
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <!-- Form 1: Personal Info -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center gap-2 pb-3 border-b border-[#E5E5E5]">
                            <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#221BE7]/10 text-[#221BE7]">
                                <AppIcon name="user" class-name="h-4 w-4" />
                            </div>
                            <div>
                                <h3 class="text-sm font-bold text-[#1A1A1A]">Información Personal</h3>
                                <p class="text-xs text-[#757575]">Actualiza tu nombre y correo electrónico</p>
                            </div>
                        </div>

                        <form class="mt-5 space-y-4" @submit.prevent="updateProfile">
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    Nombre Completo
                                </label>
                                <input
                                    v-model="formProfile.name"
                                    type="text"
                                    required
                                    maxlength="120"
                                    class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7] transition-colors"
                                    :class="{ 'border-red-500': formProfile.errors.name }"
                                />
                                <p v-if="formProfile.errors.name" class="mt-1 text-xs text-red-600">
                                    {{ formProfile.errors.name }}
                                </p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    Correo Electrónico
                                </label>
                                <input
                                    v-model="formProfile.email"
                                    type="email"
                                    required
                                    maxlength="150"
                                    class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7] transition-colors"
                                    :class="{ 'border-red-500': formProfile.errors.email }"
                                />
                                <p v-if="formProfile.errors.email" class="mt-1 text-xs text-red-600">
                                    {{ formProfile.errors.email }}
                                </p>
                            </div>

                            <div class="pt-4 flex justify-end">
                                <button
                                    type="submit"
                                    :disabled="formProfile.processing"
                                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-[#1a14b8] focus:outline-none focus:ring-2 focus:ring-[#221BE7] transition-colors disabled:opacity-50"
                                >
                                    <AppIcon v-if="formProfile.processing" name="refresh-cw" class-name="h-4 w-4 animate-spin" />
                                    <span>Guardar Datos</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Form 2: Password Change -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center gap-2 pb-3 border-b border-[#E5E5E5]">
                            <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#221BE7]/10 text-[#221BE7]">
                                <AppIcon name="lock" class-name="h-4 w-4" />
                            </div>
                            <div>
                                <h3 class="text-sm font-bold text-[#1A1A1A]">Seguridad y Contraseña</h3>
                                <p class="text-xs text-[#757575]">Modifica tu contraseña de acceso</p>
                            </div>
                        </div>

                        <form class="mt-5 space-y-4" @submit.prevent="updatePassword">
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    Contraseña Actual
                                </label>
                                <input
                                    v-model="formPassword.current_password"
                                    type="password"
                                    required
                                    placeholder="••••••••"
                                    class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7] transition-colors"
                                    :class="{ 'border-red-500': formPassword.errors.current_password }"
                                />
                                <p v-if="formPassword.errors.current_password" class="mt-1 text-xs text-red-600">
                                    {{ formPassword.errors.current_password }}
                                </p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    Nueva Contraseña
                                </label>
                                <input
                                    v-model="formPassword.password"
                                    type="password"
                                    required
                                    minlength="8"
                                    placeholder="Mínimo 8 caracteres"
                                    class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7] transition-colors"
                                    :class="{ 'border-red-500': formPassword.errors.password }"
                                />
                                <p v-if="formPassword.errors.password" class="mt-1 text-xs text-red-600">
                                    {{ formPassword.errors.password }}
                                </p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    Confirmar Nueva Contraseña
                                </label>
                                <input
                                    v-model="formPassword.password_confirmation"
                                    type="password"
                                    required
                                    minlength="8"
                                    placeholder="Repite la nueva contraseña"
                                    class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] placeholder-[#757575] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7] transition-colors"
                                />
                            </div>

                            <div class="pt-4 flex justify-end">
                                <button
                                    type="submit"
                                    :disabled="formPassword.processing"
                                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-[#1a14b8] focus:outline-none focus:ring-2 focus:ring-[#221BE7] transition-colors disabled:opacity-50"
                                >
                                    <AppIcon v-if="formPassword.processing" name="refresh-cw" class-name="h-4 w-4 animate-spin" />
                                    <span>Cambiar Contraseña</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Card 3: Associated Employee Profile -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6">
                <div class="flex items-center gap-2 pb-3 border-b border-[#E5E5E5]">
                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#221BE7]/10 text-[#221BE7]">
                        <AppIcon name="user-check" class-name="h-4 w-4" />
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-[#1A1A1A]">Ficha de Empleado Vinculada</h3>
                        <p class="text-xs text-[#757575]">Datos laborales y operativos asociados a tu cuenta de usuario</p>
                    </div>
                </div>

                <div v-if="user.empleado" class="mt-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5]/60 p-4">
                        <span class="text-xs font-semibold uppercase text-[#757575]">Nombre en Nómina</span>
                        <p class="mt-1 font-semibold text-sm text-[#1A1A1A]">{{ user.empleado.nombre_completo }}</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5]/60 p-4">
                        <span class="text-xs font-semibold uppercase text-[#757575]">Documento (CI)</span>
                        <p class="mt-1 font-semibold text-sm text-[#1A1A1A]">{{ user.empleado.documento_ci }}</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5]/60 p-4">
                        <span class="text-xs font-semibold uppercase text-[#757575]">Cargo / Especialidad</span>
                        <p class="mt-1 font-semibold text-sm text-[#1A1A1A] capitalize">{{ user.empleado.cargo }}</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5]/60 p-4">
                        <span class="text-xs font-semibold uppercase text-[#757575]">Teléfono</span>
                        <p class="mt-1 font-semibold text-sm text-[#1A1A1A]">{{ user.empleado.telefono || 'Sin teléfono' }}</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5]/60 p-4">
                        <span class="text-xs font-semibold uppercase text-[#757575]">Modalidad de Pago</span>
                        <p class="mt-1 font-semibold text-sm text-[#1A1A1A] capitalize">{{ user.empleado.modalidad_pago }}</p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5]/60 p-4">
                        <span class="text-xs font-semibold uppercase text-[#757575]">Estado Laboral</span>
                        <p class="mt-1 font-semibold text-sm" :class="user.empleado.activo ? 'text-emerald-700' : 'text-gray-600'">
                            {{ user.empleado.activo ? 'Activo en nómina' : 'Inactivo en nómina' }}
                        </p>
                    </div>
                </div>

                <div v-else class="mt-5 rounded-xl border border-dashed border-[#E5E5E5] bg-[#F5F5F5]/40 p-6 text-center">
                    <div class="mx-auto flex h-10 w-10 items-center justify-center rounded-xl bg-gray-100 text-[#757575]">
                        <AppIcon name="alert-circle" class-name="h-5 w-5" />
                    </div>
                    <p class="mt-2 text-sm font-semibold text-[#1A1A1A]">Tu usuario no está vinculado a una ficha de empleado</p>
                    <p class="mt-1 text-xs text-[#757575]">
                        Si eres personal técnico de taller o cajero y necesitas registrar comisiones o servicios realizados, un administrador debe vincular tu cuenta desde el módulo de Usuarios.
                    </p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
