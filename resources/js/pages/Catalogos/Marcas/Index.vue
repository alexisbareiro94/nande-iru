<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import Modal from '../../../components/ui/Modal.vue';
import Pagination from '../../../components/ui/Pagination.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import { usePermissions } from '../../../composables/usePermissions';
import type { Marca, PaginatedData } from '../../../types';

const { canManageOperationalCatalogs } = usePermissions();

const props = defineProps<{
    marcas: PaginatedData<Marca>;
    tipos: { value: string; label: string }[];
    filters: {
        search?: string;
        tipo?: string | null;
    };
}>();

const search = ref(props.filters.search || '');
const tipoFilter = ref(props.filters.tipo || '');

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

const applyFilters = () => {
    router.get(
        '/marcas',
        {
            search: search.value || undefined,
            tipo: tipoFilter.value || undefined,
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
const editingMarca = ref<Marca | null>(null);

const form = useForm({
    nombre: '',
    tipo: 'producto' as 'producto' | 'vehiculo',
});

const openCreateModal = () => {
    editingMarca.value = null;
    form.reset();
    form.clearErrors();
    form.tipo = 'producto';
    isModalOpen.value = true;
};

const openEditModal = (marca: Marca) => {
    editingMarca.value = marca;
    form.clearErrors();
    form.nombre = marca.nombre;
    form.tipo = marca.tipo || 'producto';
    isModalOpen.value = true;
};

const closeModal = () => {
    isModalOpen.value = false;
    editingMarca.value = null;
    form.reset();
    form.clearErrors();
};

const submitForm = () => {
    if (editingMarca.value) {
        form.put(`/marcas/${editingMarca.value.id}`, {
            onSuccess: () => closeModal(),
        });
    } else {
        form.post('/marcas', {
            onSuccess: () => closeModal(),
        });
    }
};

const deleteMarca = (marca: Marca) => {
    if (confirm(`¿Está seguro de eliminar la marca "${marca.nombre}"?`)) {
        router.delete(`/marcas/${marca.id}`, {
            preserveScroll: true,
        });
    }
};
</script>

<template>
    <AppLayout title="Marcas">
        <div class="space-y-6">
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                        Marcas
                    </h2>
                    <p class="text-xs text-[#757575] mt-0.5">
                        Fabricantes de neumáticos, repuestos, insumos y marcas de vehículos.
                    </p>
                </div>
                <button
                    v-if="canManageOperationalCatalogs"
                    type="button"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-semibold text-white hover:bg-[#1a14b5] transition-colors focus:outline-none focus:ring-2 focus:ring-[#221BE7]"
                    @click="openCreateModal"
                >
                    <AppIcon name="plus" class-name="h-4 w-4" />
                    <span>Nueva Marca</span>
                </button>
            </div>

            <!-- Filters Section -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4">
                <div class="flex flex-col sm:flex-row items-center gap-3">
                    <div class="relative w-full sm:w-80">
                        <AppIcon
                            name="search"
                            class-name="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-[#757575]"
                        />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Buscar marca (ej: Pirelli, Toyota)..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] pl-9 pr-3 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @input="handleSearchInput"
                        />
                    </div>
                    <div class="w-full sm:w-64">
                        <select
                            v-model="tipoFilter"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        >
                            <option value="">Todos los tipos</option>
                            <option v-for="t in tipos" :key="t.value" :value="t.value">
                                {{ t.label }}
                            </option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Table Card -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th scope="col" class="py-3 px-4">Nombre de la Marca</th>
                                <th scope="col" class="py-3 px-4 text-center">Tipo</th>
                                <th scope="col" class="py-3 px-4 text-center">Productos en Catálogo</th>
                                <th scope="col" class="py-3 px-4 text-center">Vehículos Registrados</th>
                                <th v-if="canManageOperationalCatalogs" scope="col" class="py-3 px-4 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5] text-[#1A1A1A]">
                            <tr
                                v-for="marca in marcas.data"
                                :key="marca.id"
                                class="hover:bg-[#F5F5F5]/60 transition-colors"
                            >
                                <td class="py-3.5 px-4 font-semibold text-[#1A1A1A]">
                                    {{ marca.nombre }}
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <span
                                        class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-medium"
                                        :class="marca.tipo === 'vehiculo' ? 'bg-[#ecebfe] text-[#221BE7]' : 'bg-[#F5F5F5] text-[#1A1A1A]'"
                                    >
                                        {{ marca.tipo === 'vehiculo' ? 'Vehículo / Auto' : 'Neumático / Insumo' }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-center text-[#757575]">
                                    {{ marca.productos_count || 0 }}
                                </td>
                                <td class="py-3.5 px-4 text-center text-[#757575]">
                                    {{ marca.vehiculos_count || 0 }}
                                </td>
                                <td v-if="canManageOperationalCatalogs" class="py-3.5 px-4 text-right space-x-1">
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#221BE7] transition-colors"
                                        title="Editar marca"
                                        @click="openEditModal(marca)"
                                    >
                                        <AppIcon name="edit" class-name="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-[#757575] hover:bg-red-50 hover:text-red-600 transition-colors"
                                        title="Eliminar marca"
                                        @click="deleteMarca(marca)"
                                    >
                                        <AppIcon name="trash" class-name="h-4 w-4" />
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="marcas.data.length === 0">
                                <td :colspan="canManageOperationalCatalogs ? 5 : 4" class="py-12 text-center text-[#757575]">
                                    <AppIcon name="tag" class-name="mx-auto h-8 w-8 text-[#B1B1B1] mb-2" />
                                    <p class="font-medium">No se encontraron marcas registradas.</p>
                                    <p class="text-[11px] mt-0.5">Haga clic en "+ Nueva Marca" para registrar un fabricante.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination footer -->
                <div v-if="marcas.links.length > 3" class="border-t border-[#E5E5E5] px-4 pb-4">
                    <Pagination :links="marcas.links" />
                </div>
            </div>

            <!-- Modal for Create / Edit -->
            <Modal
                :show="isModalOpen"
                :title="editingMarca ? 'Editar Marca' : 'Nueva Marca'"
                @close="closeModal"
            >
                <form @submit.prevent="submitForm" class="space-y-4">
                    <div>
                        <label for="marca-nombre" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1.5">
                            Nombre del Fabricante / Marca *
                        </label>
                        <input
                            id="marca-nombre"
                            v-model="form.nombre"
                            type="text"
                            required
                            maxlength="100"
                            placeholder="Ej: Michelin, Pirelli, Toyota, Ford"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="form.errors.nombre" class="mt-1 text-xs text-red-600 font-medium">
                            {{ form.errors.nombre }}
                        </p>
                    </div>

                    <div>
                        <label for="marca-tipo" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1.5">
                            Tipo de Marca / Aplicación *
                        </label>
                        <select
                            id="marca-tipo"
                            v-model="form.tipo"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option value="producto">Neumático / Insumo / Producto (Pirelli, Michelin, etc.)</option>
                            <option value="vehiculo">Vehículo / Parque Automotor (Toyota, Ford, etc.)</option>
                        </select>
                        <p v-if="form.errors.tipo" class="mt-1 text-xs text-red-600 font-medium">
                            {{ form.errors.tipo }}
                        </p>
                    </div>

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
                            {{ form.processing ? 'Guardando...' : (editingMarca ? 'Actualizar' : 'Guardar') }}
                        </button>
                    </div>
                </form>
            </Modal>
        </div>
    </AppLayout>
</template>
