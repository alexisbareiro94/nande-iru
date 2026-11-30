<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import Modal from '../../../components/ui/Modal.vue';
import Pagination from '../../../components/ui/Pagination.vue';
import ExcelImportModal from '../../../components/Inventario/ExcelImportModal.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import { usePermissions } from '../../../composables/usePermissions';
import { importMethod as importServicios } from '../../../routes/servicios';
import { template as serviciosTemplate } from '../../../routes/servicios/import';
import type { CatalogoServicio, Categoria, PaginatedData } from '../../../types';

const { canManageOperationalCatalogs } = usePermissions();

const props = defineProps<{
    servicios: PaginatedData<CatalogoServicio>;
    categorias: Array<Pick<Categoria, 'id' | 'nombre'>>;
    filters: {
        search?: string;
        categoria_id?: number | null;
        solo_activos?: boolean;
    };
}>();

const search = ref(props.filters.search || '');
const selectedCategoria = ref(props.filters.categoria_id ? String(props.filters.categoria_id) : '');
const filterSoloActivos = ref(Boolean(props.filters.solo_activos));

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

const applyFilters = () => {
    router.get(
        '/servicios',
        {
            search: search.value || undefined,
            categoria_id: selectedCategoria.value || undefined,
            solo_activos: filterSoloActivos.value ? 'true' : undefined,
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

const toggleSoloActivos = () => {
    filterSoloActivos.value = !filterSoloActivos.value;
    applyFilters();
};

const isModalOpen = ref(false);
const isImportModalOpen = ref(false);
const editingService = ref<CatalogoServicio | null>(null);

const form = useForm({
    nombre: '',
    codigo: '',
    categoria_id: '' as string | number,
    descripcion: '',
    precio_base: 0,
    costo_operativo_estimado: 0,
    tasa_iva: 10,
    duracion_estimada_min: 30,
    activo: true,
});

const openCreateModal = () => {
    editingService.value = null;
    form.reset();
    form.clearErrors();
    form.tasa_iva = 10;
    form.duracion_estimada_min = 30;
    form.activo = true;
    isModalOpen.value = true;
};

const openEditModal = (servicio: CatalogoServicio) => {
    editingService.value = servicio;
    form.clearErrors();
    form.nombre = servicio.nombre;
    form.codigo = servicio.codigo || '';
    form.categoria_id = servicio.categoria_id || '';
    form.descripcion = servicio.descripcion || '';
    form.precio_base = Number(servicio.precio_base);
    form.costo_operativo_estimado = Number(servicio.costo_operativo_estimado);
    form.tasa_iva = servicio.tasa_iva;
    form.duracion_estimada_min = servicio.duracion_estimada_min ?? 30;
    form.activo = servicio.activo;
    isModalOpen.value = true;
};

const closeModal = () => {
    isModalOpen.value = false;
    editingService.value = null;
    form.reset();
    form.clearErrors();
};

const submitForm = () => {
    const payload = {
        nombre: form.nombre,
        codigo: form.codigo || null,
        categoria_id: form.categoria_id ? Number(form.categoria_id) : null,
        descripcion: form.descripcion || null,
        precio_base: Number(form.precio_base),
        costo_operativo_estimado: Number(form.costo_operativo_estimado),
        tasa_iva: Number(form.tasa_iva),
        duracion_estimada_min: form.duracion_estimada_min ? Number(form.duracion_estimada_min) : null,
        activo: Boolean(form.activo),
    };

    if (editingService.value) {
        form.transform(() => payload).put(`/servicios/${editingService.value.id}`, {
            onSuccess: () => closeModal(),
        });
    } else {
        form.transform(() => payload).post('/servicios', {
            onSuccess: () => closeModal(),
        });
    }
};

const deleteService = (servicio: CatalogoServicio) => {
    if (confirm(`¿Está seguro de eliminar el servicio "${servicio.nombre}"?`)) {
        router.delete(`/servicios/${servicio.id}`, {
            preserveScroll: true,
        });
    }
};

const formatGs = (amount: number | string) => {
    return new Intl.NumberFormat('es-PY', {
        style: 'currency',
        currency: 'PYG',
        maximumFractionDigits: 0,
    }).format(Number(amount));
};
</script>

<template>
    <AppLayout title="Catálogo de Servicios de Taller">
        <div class="space-y-6">
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                        Catálogo de Servicios de Taller
                    </h2>
                    <p class="text-xs text-[#757575] mt-0.5">
                        Definición de mano de obra técnica (Alineación, Balanceo, Rotación, Parches, Vulcanizado) y tiempos estándar.
                    </p>
                </div>
                <div v-if="canManageOperationalCatalogs" class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center justify-center gap-2 rounded-xl border border-[#E5E5E5] bg-white px-4 py-2.5 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors focus:outline-none focus:ring-2 focus:ring-[#221BE7]"
                        @click="isImportModalOpen = true"
                    >
                        <AppIcon name="upload" class-name="h-4 w-4 text-[#221BE7]" />
                        <span>Importar Excel</span>
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-semibold text-white hover:bg-[#1a14b5] transition-colors focus:outline-none focus:ring-2 focus:ring-[#221BE7]"
                        @click="openCreateModal"
                    >
                        <AppIcon name="plus" class-name="h-4 w-4" />
                        <span>Nuevo Servicio</span>
                    </button>
                </div>
            </div>

            <!-- Filters Section -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4 space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <!-- Search Input -->
                    <div class="relative">
                        <AppIcon
                            name="search"
                            class-name="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-[#757575]"
                        />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Buscar por servicio, código o descripción..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] pl-9 pr-3 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @input="handleSearchInput"
                        />
                    </div>

                    <!-- Category Selector -->
                    <div>
                        <select
                            v-model="selectedCategoria"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        >
                            <option value="">Todas las categorías</option>
                            <option v-for="cat in categorias" :key="cat.id" :value="cat.id">
                                {{ cat.nombre }}
                            </option>
                        </select>
                    </div>

                    <!-- Solo Activos Toggle -->
                    <div>
                        <button
                            type="button"
                            class="w-full flex items-center justify-center gap-2 rounded-xl px-3 py-2 text-xs font-semibold transition-colors border"
                            :class="[
                                filterSoloActivos
                                    ? 'border-[#221BE7] bg-[#ecebfe] text-[#221BE7]'
                                    : 'border-[#E5E5E5] bg-white text-[#1A1A1A] hover:bg-[#F5F5F5]'
                            ]"
                            @click="toggleSoloActivos"
                        >
                            <span>{{ filterSoloActivos ? '✓ Mostrando Solo Activos' : 'Mostrar Todos los Estados' }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Services Table Card -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th scope="col" class="py-3 px-4">Código</th>
                                <th scope="col" class="py-3 px-4">Servicio & Descripción</th>
                                <th scope="col" class="py-3 px-4">Categoría</th>
                                <th scope="col" class="py-3 px-4 text-center">Duración Estimada</th>
                                <th scope="col" class="py-3 px-4 text-right">Costo Operativo</th>
                                <th scope="col" class="py-3 px-4 text-right">Precio Base</th>
                                <th scope="col" class="py-3 px-4 text-center">Estado</th>
                                <th v-if="canManageOperationalCatalogs" scope="col" class="py-3 px-4 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5] text-[#1A1A1A]">
                            <tr
                                v-for="servicio in servicios.data"
                                :key="servicio.id"
                                class="hover:bg-[#F5F5F5]/60 transition-colors"
                            >
                                <td class="py-3.5 px-4 font-mono font-medium text-[#757575]">
                                    {{ servicio.codigo || '—' }}
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-semibold text-[#1A1A1A]">
                                        {{ servicio.nombre }}
                                    </div>
                                    <div v-if="servicio.descripcion" class="text-[11px] text-[#757575] mt-0.5 max-w-sm truncate">
                                        {{ servicio.descripcion }}
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 text-[#757575]">
                                    {{ servicio.categoria?.nombre || 'General' }}
                                </td>
                                <td class="py-3.5 px-4 text-center font-medium text-[#1A1A1A]">
                                    <span v-if="servicio.duracion_estimada_min" class="inline-flex items-center rounded-md bg-[#F5F5F5] px-2 py-0.5 text-xs text-[#1A1A1A] border border-[#E5E5E5]">
                                        {{ servicio.duracion_estimada_min }} min
                                    </span>
                                    <span v-else class="text-[#B1B1B1]">Variable</span>
                                </td>
                                <td class="py-3.5 px-4 text-right font-medium text-[#757575]">
                                    {{ formatGs(servicio.costo_operativo_estimado) }}
                                </td>
                                <td class="py-3.5 px-4 text-right font-bold text-[#221BE7]">
                                    {{ formatGs(servicio.precio_base) }}
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <span
                                        class="inline-block rounded-md px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider"
                                        :class="servicio.activo ? 'bg-[#221BE7] text-white' : 'bg-[#B1B1B1] text-white'"
                                    >
                                        {{ servicio.activo ? 'Activo' : 'Inactivo' }}
                                    </span>
                                </td>
                                <td v-if="canManageOperationalCatalogs" class="py-3.5 px-4 text-right space-x-1">
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#221BE7] transition-colors"
                                        title="Editar servicio"
                                        @click="openEditModal(servicio)"
                                    >
                                        <AppIcon name="edit" class-name="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-[#757575] hover:bg-red-50 hover:text-red-600 transition-colors"
                                        title="Eliminar servicio"
                                        @click="deleteService(servicio)"
                                    >
                                        <AppIcon name="trash" class-name="h-4 w-4" />
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="servicios.data.length === 0">
                                <td :colspan="canManageOperationalCatalogs ? 8 : 7" class="py-12 text-center text-[#757575]">
                                    <AppIcon name="wrench" class-name="mx-auto h-8 w-8 text-[#B1B1B1] mb-2" />
                                    <p class="font-medium">No se encontraron servicios registrados.</p>
                                    <p class="text-[11px] mt-0.5">Haga clic en "+ Nuevo Servicio" para registrar mano de obra técnica.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination footer -->
                <div v-if="servicios.links.length > 3" class="border-t border-[#E5E5E5] px-4 pb-4">
                    <Pagination :links="servicios.links" />
                </div>
            </div>

            <!-- Modal for Create / Edit -->
            <Modal
                :show="isModalOpen"
                :title="editingService ? 'Editar Servicio' : 'Nuevo Servicio de Taller'"
                max-width="xl"
                @close="closeModal"
            >
                <form @submit.prevent="submitForm" class="space-y-4">
                    <div>
                        <label for="s-nombre" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                            Nombre del Servicio *
                        </label>
                        <input
                            id="s-nombre"
                            v-model="form.nombre"
                            type="text"
                            required
                            maxlength="150"
                            placeholder="Ej: Alineación Delantera Láser"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="form.errors.nombre" class="mt-1 text-xs text-red-600 font-medium">
                            {{ form.errors.nombre }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="s-codigo" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Código de Servicio
                            </label>
                            <input
                                id="s-codigo"
                                v-model="form.codigo"
                                type="text"
                                maxlength="40"
                                placeholder="Ej: SRV-ALIN-01"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                            <p v-if="form.errors.codigo" class="mt-1 text-xs text-red-600 font-medium">
                                {{ form.errors.codigo }}
                            </p>
                        </div>

                        <div>
                            <label for="s-cat" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Categoría
                            </label>
                            <select
                                id="s-cat"
                                v-model="form.categoria_id"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            >
                                <option value="">Seleccione categoría...</option>
                                <option v-for="cat in categorias" :key="cat.id" :value="cat.id">
                                    {{ cat.nombre }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label for="s-precio" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Precio Base (Gs.) *
                            </label>
                            <input
                                id="s-precio"
                                v-model.number="form.precio_base"
                                type="number"
                                min="0"
                                step="1"
                                required
                                placeholder="0"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                            <p v-if="form.errors.precio_base" class="mt-1 text-xs text-red-600 font-medium">
                                {{ form.errors.precio_base }}
                            </p>
                        </div>

                        <div>
                            <label for="s-costo" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Costo Estimado (Gs.)
                            </label>
                            <input
                                id="s-costo"
                                v-model.number="form.costo_operativo_estimado"
                                type="number"
                                min="0"
                                step="1"
                                placeholder="0"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>

                        <div>
                            <label for="s-duracion" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Duración Estimada (Minutos)
                            </label>
                            <input
                                id="s-duracion"
                                v-model.number="form.duracion_estimada_min"
                                type="number"
                                min="1"
                                placeholder="30"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>

                        <div>
                            <label for="s-tasa" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Tasa IVA
                            </label>
                            <select
                                id="s-tasa"
                                v-model="form.tasa_iva"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            >
                                <option :value="10">IVA 10% (General)</option>
                                <option :value="5">IVA 5%</option>
                                <option :value="0">Exenta (0%)</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="s-desc" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                            Descripción / Procedimiento
                        </label>
                        <textarea
                            id="s-desc"
                            v-model="form.descripcion"
                            rows="2"
                            placeholder="Detalles sobre lo que incluye el servicio..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>

                    <div class="flex items-center gap-2">
                        <input
                            id="s-activo"
                            v-model="form.activo"
                            type="checkbox"
                            class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                        />
                        <label for="s-activo" class="text-xs font-medium text-[#1A1A1A]">
                            Servicio Activo para Presupuestos y Órdenes de Trabajo
                        </label>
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
                            {{ form.processing ? 'Guardando...' : (editingService ? 'Actualizar Servicio' : 'Guardar Servicio') }}
                        </button>
                    </div>
                </form>
            </Modal>

            <!-- Excel Import Modal -->
            <ExcelImportModal
                :show="isImportModalOpen"
                tipo="servicios"
                :upload-url="importServicios.url()"
                :template-url="serviciosTemplate.url()"
                @close="isImportModalOpen = false"
            />
        </div>
    </AppLayout>
</template>
