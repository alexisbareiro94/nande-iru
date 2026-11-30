<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import Modal from '../../../components/ui/Modal.vue';
import Pagination from '../../../components/ui/Pagination.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import { usePermissions } from '../../../composables/usePermissions';
import type { Categoria, PaginatedData } from '../../../types';

const { canManageOperationalCatalogs } = usePermissions();

const props = defineProps<{
    categorias: PaginatedData<Categoria>;
    filters: {
        search?: string;
        tipo?: string;
    };
    tipos: Array<{ value: string; label: string }>;
}>();

const search = ref(props.filters.search || '');
const selectedTipo = ref(props.filters.tipo || '');

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

const applyFilters = () => {
    router.get(
        '/categorias',
        {
            search: search.value || undefined,
            tipo: selectedTipo.value || undefined,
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

const handleTipoFilter = (tipo: string) => {
    selectedTipo.value = tipo;
    applyFilters();
};

// Modal and Form State
const isModalOpen = ref(false);
const editingCategory = ref<Categoria | null>(null);

const form = useForm({
    nombre: '',
    tipo: 'cubierta',
});

const openCreateModal = () => {
    editingCategory.value = null;
    form.reset();
    form.clearErrors();
    form.tipo = selectedTipo.value || 'cubierta';
    isModalOpen.value = true;
};

const openEditModal = (categoria: Categoria) => {
    editingCategory.value = categoria;
    form.clearErrors();
    form.nombre = categoria.nombre;
    form.tipo = categoria.tipo;
    isModalOpen.value = true;
};

const closeModal = () => {
    isModalOpen.value = false;
    editingCategory.value = null;
    form.reset();
    form.clearErrors();
};

const submitForm = () => {
    if (editingCategory.value) {
        form.put(`/categorias/${editingCategory.value.id}`, {
            onSuccess: () => closeModal(),
        });
    } else {
        form.post('/categorias', {
            onSuccess: () => closeModal(),
        });
    }
};

const deleteCategory = (categoria: Categoria) => {
    if (confirm(`¿Está seguro de eliminar la categoría "${categoria.nombre}"?`)) {
        router.delete(`/categorias/${categoria.id}`, {
            preserveScroll: true,
        });
    }
};

const tipoBadgeColor = (tipo: string) => {
    switch (tipo) {
        case 'cubierta':
            return 'bg-[#221BE7] text-white';
        case 'accesorio':
            return 'bg-emerald-700 text-white';
        case 'servicio':
            return 'bg-amber-700 text-white';
        case 'insumo_taller':
            return 'bg-purple-700 text-white';
        default:
            return 'bg-[#757575] text-white';
    }
};
</script>

<template>
    <AppLayout title="Categorías">
        <div class="space-y-6">
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                        Categorías
                    </h2>
                    <p class="text-xs text-[#757575] mt-0.5">
                        Familias tipificadas de cubiertas, accesorios, servicios de taller e insumos.
                    </p>
                </div>
                <button
                    v-if="canManageOperationalCatalogs"
                    type="button"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-semibold text-white hover:bg-[#1a14b5] transition-colors focus:outline-none focus:ring-2 focus:ring-[#221BE7]"
                    @click="openCreateModal"
                >
                    <AppIcon name="plus" class-name="h-4 w-4" />
                    <span>Nueva Categoría</span>
                </button>
            </div>

            <!-- Filters Section -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4 space-y-4">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <!-- Search Input -->
                    <div class="relative w-full md:w-80">
                        <AppIcon
                            name="search"
                            class-name="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-[#757575]"
                        />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Buscar categoría..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] pl-9 pr-3 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @input="handleSearchInput"
                        />
                    </div>

                    <!-- Tipo Pills Filter -->
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            class="rounded-lg px-3 py-1.5 text-xs font-medium transition-colors"
                            :class="[
                                selectedTipo === ''
                                    ? 'bg-[#221BE7] text-white'
                                    : 'border border-[#E5E5E5] bg-white text-[#1A1A1A] hover:bg-[#F5F5F5]'
                            ]"
                            @click="handleTipoFilter('')"
                        >
                            Todos
                        </button>
                        <button
                            v-for="tipo in tipos"
                            :key="tipo.value"
                            type="button"
                            class="rounded-lg px-3 py-1.5 text-xs font-medium transition-colors"
                            :class="[
                                selectedTipo === tipo.value
                                    ? 'bg-[#221BE7] text-white'
                                    : 'border border-[#E5E5E5] bg-white text-[#1A1A1A] hover:bg-[#F5F5F5]'
                            ]"
                            @click="handleTipoFilter(tipo.value)"
                        >
                            {{ tipo.label }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Table Card -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th scope="col" class="py-3 px-4">Nombre</th>
                                <th scope="col" class="py-3 px-4">Tipo</th>
                                <th scope="col" class="py-3 px-4 text-center">Productos</th>
                                <th scope="col" class="py-3 px-4 text-center">Servicios</th>
                                <th v-if="canManageOperationalCatalogs" scope="col" class="py-3 px-4 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5] text-[#1A1A1A]">
                            <tr
                                v-for="categoria in categorias.data"
                                :key="categoria.id"
                                class="hover:bg-[#F5F5F5]/60 transition-colors"
                            >
                                <td class="py-3.5 px-4 font-semibold text-[#1A1A1A]">
                                    {{ categoria.nombre }}
                                </td>
                                <td class="py-3.5 px-4">
                                    <span
                                        class="inline-block rounded-md px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider"
                                        :class="tipoBadgeColor(categoria.tipo)"
                                    >
                                        {{ categoria.tipo.replace('_', ' ') }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-center text-[#757575]">
                                    {{ categoria.productos_count || 0 }}
                                </td>
                                <td class="py-3.5 px-4 text-center text-[#757575]">
                                    {{ categoria.servicios_count || 0 }}
                                </td>
                                <td v-if="canManageOperationalCatalogs" class="py-3.5 px-4 text-right space-x-1">
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#221BE7] transition-colors"
                                        title="Editar categoría"
                                        @click="openEditModal(categoria)"
                                    >
                                        <AppIcon name="edit" class-name="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-[#757575] hover:bg-red-50 hover:text-red-600 transition-colors"
                                        title="Eliminar categoría"
                                        @click="deleteCategory(categoria)"
                                    >
                                        <AppIcon name="trash" class-name="h-4 w-4" />
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="categorias.data.length === 0">
                                <td :colspan="canManageOperationalCatalogs ? 5 : 4" class="py-12 text-center text-[#757575]">
                                    <AppIcon name="layers" class-name="mx-auto h-8 w-8 text-[#B1B1B1] mb-2" />
                                    <p class="font-medium">No se encontraron categorías registradas.</p>
                                    <p class="text-[11px] mt-0.5">Haga clic en "+ Nueva Categoría" para crear la primera.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination footer -->
                <div v-if="categorias.links.length > 3" class="border-t border-[#E5E5E5] px-4 pb-4">
                    <Pagination :links="categorias.links" />
                </div>
            </div>

            <!-- Modal for Create / Edit -->
            <Modal
                :show="isModalOpen"
                :title="editingCategory ? 'Editar Categoría' : 'Nueva Categoría'"
                @close="closeModal"
            >
                <form @submit.prevent="submitForm" class="space-y-4">
                    <div>
                        <label for="cat-nombre" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1.5">
                            Nombre de la Categoría
                        </label>
                        <input
                            id="cat-nombre"
                            v-model="form.nombre"
                            type="text"
                            required
                            maxlength="100"
                            placeholder="Ej: Cubiertas Camioneta"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="form.errors.nombre" class="mt-1 text-xs text-red-600 font-medium">
                            {{ form.errors.nombre }}
                        </p>
                    </div>

                    <div>
                        <label for="cat-tipo" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1.5">
                            Tipo de Familia
                        </label>
                        <select
                            id="cat-tipo"
                            v-model="form.tipo"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option
                                v-for="tipo in tipos"
                                :key="tipo.value"
                                :value="tipo.value"
                            >
                                {{ tipo.label }}
                            </option>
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
                            {{ form.processing ? 'Guardando...' : (editingCategory ? 'Actualizar' : 'Guardar') }}
                        </button>
                    </div>
                </form>
            </Modal>
        </div>
    </AppLayout>
</template>
