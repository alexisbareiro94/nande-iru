<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import Modal from '../../../components/ui/Modal.vue';
import Pagination from '../../../components/ui/Pagination.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import { usePermissions } from '../../../composables/usePermissions';
import type { PaginatedData, Proveedor, ProveedorContacto } from '../../../types';

const { canManageOperationalCatalogs } = usePermissions();

const props = defineProps<{
    proveedores: PaginatedData<Proveedor>;
    filters: {
        search?: string;
    };
}>();

const search = ref(props.filters.search || '');

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

const applyFilters = () => {
    router.get(
        '/proveedores',
        {
            search: search.value || undefined,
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
const editingProveedor = ref<Proveedor | null>(null);

interface FormContact {
    id?: number;
    nombre: string;
    telefono: string;
    email: string;
    cargo: string;
}

const form = useForm({
    razon_social: '',
    ruc: '',
    telefono: '',
    email: '',
    direccion: '',
    dias_credito_habitual: 30,
    limite_credito: 0,
    datos_bancarios: {
        banco: '',
        titular: '',
        numero_cuenta: '',
        tipo_cuenta: 'Cuenta Corriente',
        alias_cbu: '',
    },
    contactos: [] as FormContact[],
});

const addContactField = () => {
    form.contactos.push({
        nombre: '',
        telefono: '',
        email: '',
        cargo: '',
    });
};

const removeContactField = (index: number) => {
    form.contactos.splice(index, 1);
};

const openCreateModal = () => {
    editingProveedor.value = null;
    form.reset();
    form.clearErrors();
    form.dias_credito_habitual = 30;
    form.limite_credito = 0;
    form.contactos = [];
    isModalOpen.value = true;
};

const openEditModal = (proveedor: Proveedor) => {
    editingProveedor.value = proveedor;
    form.clearErrors();
    form.razon_social = proveedor.razon_social;
    form.ruc = proveedor.ruc;
    form.telefono = proveedor.telefono || '';
    form.email = proveedor.email || '';
    form.direccion = proveedor.direccion || '';
    form.dias_credito_habitual = proveedor.dias_credito_habitual ?? 30;
    form.limite_credito = Number(proveedor.limite_credito || 0);
    form.datos_bancarios = {
        banco: proveedor.datos_bancarios?.banco || '',
        titular: proveedor.datos_bancarios?.titular || '',
        numero_cuenta: proveedor.datos_bancarios?.numero_cuenta || '',
        tipo_cuenta: proveedor.datos_bancarios?.tipo_cuenta || 'Cuenta Corriente',
        alias_cbu: proveedor.datos_bancarios?.alias_cbu || '',
    };
    form.contactos = (proveedor.contactos || []).map((c: ProveedorContacto) => ({
        id: c.id,
        nombre: c.nombre,
        telefono: c.telefono || '',
        email: c.email || '',
        cargo: c.cargo || '',
    }));
    isModalOpen.value = true;
};

const closeModal = () => {
    isModalOpen.value = false;
    editingProveedor.value = null;
    form.reset();
    form.clearErrors();
};

const submitForm = () => {
    if (editingProveedor.value) {
        form.put(`/proveedores/${editingProveedor.value.id}`, {
            onSuccess: () => closeModal(),
        });
    } else {
        form.post('/proveedores', {
            onSuccess: () => closeModal(),
        });
    }
};

const deleteProveedor = (proveedor: Proveedor) => {
    if (confirm(`¿Está seguro de eliminar el proveedor "${proveedor.razon_social}"?`)) {
        router.delete(`/proveedores/${proveedor.id}`, {
            preserveScroll: true,
        });
    }
};
</script>

<template>
    <AppLayout title="Proveedores">
        <div class="space-y-6">
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                        Proveedores
                    </h2>
                    <p class="text-xs text-[#757575] mt-0.5">
                        Distribuidores mayoristas, datos fiscales (RUC), cuentas bancarias y contactos comerciales vinculados.
                    </p>
                </div>
                <button
                    v-if="canManageOperationalCatalogs"
                    type="button"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-semibold text-white hover:bg-[#1a14b5] transition-colors focus:outline-none focus:ring-2 focus:ring-[#221BE7]"
                    @click="openCreateModal"
                >
                    <AppIcon name="plus" class-name="h-4 w-4" />
                    <span>Nuevo Proveedor</span>
                </button>
            </div>

            <!-- Filters Section -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4">
                <div class="relative w-full md:w-96">
                    <AppIcon
                        name="search"
                        class-name="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-[#757575]"
                    />
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Buscar por Razón Social, RUC, Teléfono o Email..."
                        class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] pl-9 pr-3 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        @input="handleSearchInput"
                    />
                </div>
            </div>

            <!-- Table Card -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th scope="col" class="py-3 px-4">Razón Social / RUC</th>
                                <th scope="col" class="py-3 px-4">Contacto Principal</th>
                                <th scope="col" class="py-3 px-4">Datos Bancarios</th>
                                <th scope="col" class="py-3 px-4 text-center">Contactos Vinculados</th>
                                <th v-if="canManageOperationalCatalogs" scope="col" class="py-3 px-4 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5] text-[#1A1A1A]">
                            <tr
                                v-for="proveedor in proveedores.data"
                                :key="proveedor.id"
                                class="hover:bg-[#F5F5F5]/60 transition-colors"
                            >
                                <td class="py-3.5 px-4">
                                    <p class="font-semibold text-[#1A1A1A] text-sm">{{ proveedor.razon_social }}</p>
                                    <div class="flex items-center gap-2 mt-0.5 text-[#757575]">
                                        <span class="rounded bg-[#F5F5F5] border border-[#E5E5E5] px-1.5 py-0.2 text-[10px] font-medium text-[#1A1A1A]">
                                            RUC: {{ proveedor.ruc }}
                                        </span>
                                        <span v-if="proveedor.direccion" class="truncate max-w-[200px]" :title="proveedor.direccion">
                                            {{ proveedor.direccion }}
                                        </span>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 text-[#757575]">
                                    <div v-if="proveedor.telefono" class="flex items-center gap-1.5 text-[#1A1A1A]">
                                        <AppIcon name="phone" class-name="h-3.5 w-3.5 text-[#757575]" />
                                        <span>{{ proveedor.telefono }}</span>
                                    </div>
                                    <div v-if="proveedor.email" class="flex items-center gap-1.5 mt-0.5">
                                        <AppIcon name="mail" class-name="h-3.5 w-3.5 text-[#757575]" />
                                        <span>{{ proveedor.email }}</span>
                                    </div>
                                    <span v-if="!proveedor.telefono && !proveedor.email" class="italic text-[11px]">
                                        Sin contacto directo
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-[#757575]">
                                    <div v-if="proveedor.datos_bancarios?.banco" class="space-y-0.5">
                                        <p class="font-medium text-[#1A1A1A] flex items-center gap-1.5">
                                            <AppIcon name="credit-card" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                                            <span>{{ proveedor.datos_bancarios.banco }}</span>
                                        </p>
                                        <p class="text-[11px]">
                                            {{ proveedor.datos_bancarios.tipo_cuenta || 'Cta' }}: {{ proveedor.datos_bancarios.numero_cuenta }}
                                        </p>
                                    </div>
                                    <span v-else class="italic text-[11px]">
                                        Sin datos bancarios
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <div v-if="proveedor.contactos && proveedor.contactos.length > 0" class="flex flex-wrap justify-center gap-1">
                                        <span
                                            v-for="c in proveedor.contactos"
                                            :key="c.id || c.nombre"
                                            class="inline-block rounded-md border border-[#E5E5E5] bg-[#F5F5F5] px-2 py-0.5 text-[10px] text-[#1A1A1A]"
                                            :title="`${c.cargo || 'Contacto'} - Tel: ${c.telefono || 'N/A'}`"
                                        >
                                            {{ c.nombre }} <span v-if="c.cargo" class="text-[#757575]">({{ c.cargo }})</span>
                                        </span>
                                    </div>
                                    <span v-else class="text-[#757575] text-[11px] italic">0 contactos</span>
                                </td>
                                <td v-if="canManageOperationalCatalogs" class="py-3.5 px-4 text-right space-x-1">
                                    <Link
                                        :href="`/cuentas-pagar/${proveedor.id}`"
                                        class="inline-block rounded-lg p-1.5 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#221BE7] transition-colors"
                                        title="Estado de Cuenta y Pagos"
                                    >
                                        <AppIcon name="credit-card" class-name="h-4 w-4" />
                                    </Link>
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#221BE7] transition-colors"
                                        title="Editar proveedor"
                                        @click="openEditModal(proveedor)"
                                    >
                                        <AppIcon name="edit" class-name="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-[#757575] hover:bg-red-50 hover:text-red-600 transition-colors"
                                        title="Eliminar proveedor"
                                        @click="deleteProveedor(proveedor)"
                                    >
                                        <AppIcon name="trash" class-name="h-4 w-4" />
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="proveedores.data.length === 0">
                                <td :colspan="canManageOperationalCatalogs ? 5 : 4" class="py-12 text-center text-[#757575]">
                                    <AppIcon name="truck" class-name="mx-auto h-8 w-8 text-[#B1B1B1] mb-2" />
                                    <p class="font-medium">No se encontraron proveedores registrados.</p>
                                    <p class="text-[11px] mt-0.5">Haga clic en "+ Nuevo Proveedor" para registrar distribuidores.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination footer -->
                <div v-if="proveedores.links.length > 3" class="border-t border-[#E5E5E5] px-4 pb-4">
                    <Pagination :links="proveedores.links" />
                </div>
            </div>

            <!-- Modal for Create / Edit -->
            <Modal
                :show="isModalOpen"
                :title="editingProveedor ? 'Editar Proveedor' : 'Nuevo Proveedor Mayorista'"
                max-width="3xl"
                @close="closeModal"
            >
                <form @submit.prevent="submitForm" class="space-y-6">
                    <!-- Section: Datos Fiscales y Generales -->
                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-[#221BE7] mb-3">
                            1. Datos Generales y Fiscales
                        </h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label for="prov-razon" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                    Razón Social *
                                </label>
                                <input
                                    id="prov-razon"
                                    v-model="form.razon_social"
                                    type="text"
                                    required
                                    maxlength="180"
                                    placeholder="Ej: Distribuidora Central de Neumáticos S.R.L."
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                                <p v-if="form.errors.razon_social" class="mt-1 text-xs text-red-600 font-medium">
                                    {{ form.errors.razon_social }}
                                </p>
                            </div>

                            <div>
                                <label for="prov-ruc" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                    RUC *
                                </label>
                                <input
                                    id="prov-ruc"
                                    v-model="form.ruc"
                                    type="text"
                                    required
                                    maxlength="30"
                                    placeholder="Ej: 80012345-6"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                                <p v-if="form.errors.ruc" class="mt-1 text-xs text-red-600 font-medium">
                                    {{ form.errors.ruc }}
                                </p>
                            </div>

                            <div>
                                <label for="prov-tel" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                    Teléfono Comercial
                                </label>
                                <input
                                    id="prov-tel"
                                    v-model="form.telefono"
                                    type="text"
                                    maxlength="30"
                                    placeholder="Ej: 021 555-1234 / 0981 123456"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                                <p v-if="form.errors.telefono" class="mt-1 text-xs text-red-600 font-medium">
                                    {{ form.errors.telefono }}
                                </p>
                            </div>

                            <div>
                                <label for="prov-email" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                    Correo Electrónico
                                </label>
                                <input
                                    id="prov-email"
                                    v-model="form.email"
                                    type="email"
                                    maxlength="150"
                                    placeholder="Ej: ventas@distribuidora.com"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                                <p v-if="form.errors.email" class="mt-1 text-xs text-red-600 font-medium">
                                    {{ form.errors.email }}
                                </p>
                            </div>

                            <div class="md:col-span-2">
                                <label for="prov-dir" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                    Dirección Física / Depósito
                                </label>
                                <input
                                    id="prov-dir"
                                    v-model="form.direccion"
                                    type="text"
                                    maxlength="500"
                                    placeholder="Ej: Av. Fernando de la Mora 1230 c/ Próceres de Mayo"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                            </div>

                            <div>
                                <label for="prov-dias" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                    Días de Crédito Habitual
                                </label>
                                <input
                                    id="prov-dias"
                                    v-model.number="form.dias_credito_habitual"
                                    type="number"
                                    min="0"
                                    max="365"
                                    placeholder="30"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                                <p class="mt-0.5 text-[10px] text-[#757575]">Plazo habitual para compras a crédito (días)</p>
                            </div>

                            <div>
                                <label for="prov-limite" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                    Límite de Crédito (Gs.)
                                </label>
                                <input
                                    id="prov-limite"
                                    v-model.number="form.limite_credito"
                                    type="number"
                                    min="0"
                                    placeholder="0 (Sin límite)"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                                <p class="mt-0.5 text-[10px] text-[#757575]">Línea de crédito concedida (0 = ilimitado)</p>
                            </div>
                        </div>
                    </div>

                    <!-- Section: Datos Bancarios -->
                    <div class="border-t border-[#E5E5E5] pt-4">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-[#221BE7] mb-3">
                            2. Datos Bancarios para Pagos (JSONB)
                        </h4>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div>
                                <label for="prov-banco" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                    Entidad Bancaria
                                </label>
                                <input
                                    id="prov-banco"
                                    v-model="form.datos_bancarios.banco"
                                    type="text"
                                    placeholder="Ej: Banco Continental / Itaú"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                            </div>

                            <div>
                                <label for="prov-cta" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                    Número de Cuenta
                                </label>
                                <input
                                    id="prov-cta"
                                    v-model="form.datos_bancarios.numero_cuenta"
                                    type="text"
                                    placeholder="Ej: 12-345678-01"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                            </div>

                            <div>
                                <label for="prov-tipo-cta" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                    Tipo de Cuenta
                                </label>
                                <select
                                    id="prov-tipo-cta"
                                    v-model="form.datos_bancarios.tipo_cuenta"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                >
                                    <option value="Cuenta Corriente">Cuenta Corriente</option>
                                    <option value="Caja de Ahorro">Caja de Ahorro</option>
                                    <option value="SIPAP / CBU">SIPAP / CBU</option>
                                </select>
                            </div>

                            <div class="md:col-span-2">
                                <label for="prov-titular" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                    Titular de la Cuenta
                                </label>
                                <input
                                    id="prov-titular"
                                    v-model="form.datos_bancarios.titular"
                                    type="text"
                                    placeholder="Razón Social o Nombre del Titular"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                            </div>

                            <div>
                                <label for="prov-alias" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                    Alias / CBU / Referencia
                                </label>
                                <input
                                    id="prov-alias"
                                    v-model="form.datos_bancarios.alias_cbu"
                                    type="text"
                                    placeholder="Opcional"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Section: Contactos Comerciales Vinculados -->
                    <div class="border-t border-[#E5E5E5] pt-4">
                        <div class="flex items-center justify-between mb-3">
                            <div>
                                <h4 class="text-xs font-bold uppercase tracking-wider text-[#221BE7]">
                                    3. Contactos Comerciales Vinculados
                                </h4>
                                <p class="text-[11px] text-[#757575]">
                                    Vendedores, asesores de cuentas y gerentes comerciales.
                                </p>
                            </div>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-[#221BE7] bg-white px-3 py-1.5 text-xs font-medium text-[#221BE7] hover:bg-[#ecebfe] transition-colors"
                                @click="addContactField"
                            >
                                <AppIcon name="plus" class-name="h-3.5 w-3.5" />
                                <span>Agregar Contacto</span>
                            </button>
                        </div>

                        <div v-if="form.contactos.length === 0" class="rounded-xl border border-dashed border-[#E5E5E5] p-4 text-center text-xs text-[#757575]">
                            No hay contactos agregados. Haga clic en "+ Agregar Contacto" para vincular un representante comercial.
                        </div>

                        <div v-else class="space-y-3">
                            <div
                                v-for="(contacto, idx) in form.contactos"
                                :key="idx"
                                class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 flex flex-col md:flex-row items-start md:items-center gap-2"
                            >
                                <div class="grid grid-cols-1 md:grid-cols-4 gap-2 flex-1 w-full">
                                    <div>
                                        <input
                                            v-model="contacto.nombre"
                                            type="text"
                                            required
                                            placeholder="Nombre completo *"
                                            class="w-full rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1.5 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none"
                                        />
                                    </div>
                                    <div>
                                        <input
                                            v-model="contacto.cargo"
                                            type="text"
                                            placeholder="Cargo (ej: Asesor Ventas)"
                                            class="w-full rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1.5 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none"
                                        />
                                    </div>
                                    <div>
                                        <input
                                            v-model="contacto.telefono"
                                            type="text"
                                            placeholder="Teléfono / WhatsApp"
                                            class="w-full rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1.5 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none"
                                        />
                                    </div>
                                    <div>
                                        <input
                                            v-model="contacto.email"
                                            type="email"
                                            placeholder="Correo electrónico"
                                            class="w-full rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-1.5 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none"
                                        />
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    class="rounded-lg p-1 text-[#757575] hover:bg-red-50 hover:text-red-600 transition-colors self-end md:self-auto"
                                    title="Quitar contacto"
                                    @click="removeContactField(idx)"
                                >
                                    <AppIcon name="trash" class-name="h-4 w-4" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="flex items-center justify-end gap-2 pt-4 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-medium text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                            @click="closeModal"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1a14b5] transition-colors disabled:opacity-50"
                        >
                            {{ form.processing ? 'Guardando...' : (editingProveedor ? 'Actualizar' : 'Guardar Proveedor') }}
                        </button>
                    </div>
                </form>
            </Modal>
        </div>
    </AppLayout>
</template>
