<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import Modal from '../../../components/ui/Modal.vue';
import Pagination from '../../../components/ui/Pagination.vue';
import ExcelImportModal from '../../../components/Inventario/ExcelImportModal.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import { usePermissions } from '../../../composables/usePermissions';
import { importMethod as importProductos } from '../../../routes/productos';
import { template as productosTemplate } from '../../../routes/productos/import';
import type { Categoria, Marca, PaginatedData, Producto, Proveedor } from '../../../types';

const { canManageInventory } = usePermissions();

const props = defineProps<{
    productos: PaginatedData<Producto>;
    categorias: Array<Pick<Categoria, 'id' | 'nombre'>>;
    marcas: Array<Pick<Marca, 'id' | 'nombre'>>;
    proveedores: Array<Pick<Proveedor, 'id' | 'razon_social'>>;
    filters: {
        search?: string;
        categoria_id?: number | null;
        marca_id?: number | null;
        bajo_stock?: boolean;
    };
    conteo_bajo_stock: number;
}>();

const search = ref(props.filters.search || '');
const selectedCategoria = ref(props.filters.categoria_id ? String(props.filters.categoria_id) : '');
const selectedMarca = ref(props.filters.marca_id ? String(props.filters.marca_id) : '');
const filterBajoStock = ref(Boolean(props.filters.bajo_stock));

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

const applyFilters = () => {
    router.get(
        '/productos',
        {
            search: search.value || undefined,
            categoria_id: selectedCategoria.value || undefined,
            marca_id: selectedMarca.value || undefined,
            bajo_stock: filterBajoStock.value ? 'true' : undefined,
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

const toggleBajoStock = () => {
    filterBajoStock.value = !filterBajoStock.value;
    applyFilters();
};

const isModalOpen = ref(false);
const isImportModalOpen = ref(false);
const editingProduct = ref<Producto | null>(null);

const form = useForm({
    nombre: '',
    codigo_sku: '',
    medida_cubierta: '',
    categoria_id: '' as string | number,
    marca_id: '' as string | number,
    proveedor_habitual_id: '' as string | number,
    costo_unitario_actual: 0,
    precio_venta_sugerido: 0,
    tasa_iva: 10,
    stock_minimo: 4,
    stock_inicial: 0,
    activo: true,
});

const openCreateModal = () => {
    editingProduct.value = null;
    form.reset();
    form.clearErrors();
    form.tasa_iva = 10;
    form.stock_minimo = 4;
    form.stock_inicial = 0;
    form.activo = true;
    isModalOpen.value = true;
};

const openEditModal = (producto: Producto) => {
    editingProduct.value = producto;
    form.clearErrors();
    form.nombre = producto.nombre;
    form.codigo_sku = producto.codigo_sku || '';
    form.medida_cubierta = producto.medida_cubierta || '';
    form.categoria_id = producto.categoria_id || '';
    form.marca_id = producto.marca_id || '';
    form.proveedor_habitual_id = producto.proveedor_habitual_id || '';
    form.costo_unitario_actual = Number(producto.costo_unitario_actual);
    form.precio_venta_sugerido = Number(producto.precio_venta_sugerido);
    form.tasa_iva = producto.tasa_iva;
    form.stock_minimo = Number(producto.stock_minimo);
    form.activo = producto.activo;
    isModalOpen.value = true;
};

const closeModal = () => {
    isModalOpen.value = false;
    editingProduct.value = null;
    form.reset();
    form.clearErrors();
};

const submitForm = () => {
    const payload = {
        nombre: form.nombre,
        codigo_sku: form.codigo_sku || null,
        medida_cubierta: form.medida_cubierta || null,
        categoria_id: form.categoria_id ? Number(form.categoria_id) : null,
        marca_id: form.marca_id ? Number(form.marca_id) : null,
        proveedor_habitual_id: form.proveedor_habitual_id ? Number(form.proveedor_habitual_id) : null,
        costo_unitario_actual: Number(form.costo_unitario_actual),
        precio_venta_sugerido: Number(form.precio_venta_sugerido),
        tasa_iva: Number(form.tasa_iva),
        stock_minimo: Number(form.stock_minimo),
        stock_inicial: Number(form.stock_inicial),
        activo: Boolean(form.activo),
    };

    if (editingProduct.value) {
        form.transform(() => payload).put(`/productos/${editingProduct.value.id}`, {
            onSuccess: () => closeModal(),
        });
    } else {
        form.transform(() => payload).post('/productos', {
            onSuccess: () => closeModal(),
        });
    }
};

const deleteProduct = (producto: Producto) => {
    if (confirm(`¿Está seguro de eliminar el producto "${producto.nombre}"?`)) {
        router.delete(`/productos/${producto.id}`, {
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
    <AppLayout title="Catálogo de Productos y Cubiertas">
        <div class="space-y-6">
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                        Catálogo de Productos y Cubiertas
                    </h2>
                    <p class="text-xs text-[#757575] mt-0.5">
                        Gestión de stock físico, medidas de cubiertas, precios de reposición y umbrales mínimos.
                    </p>
                </div>
                <div v-if="canManageInventory" class="flex flex-wrap items-center gap-2">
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
                        <span>Nuevo Producto</span>
                    </button>
                </div>
            </div>

            <!-- Filters Section -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4 space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <!-- Search Input -->
                    <div class="relative md:col-span-1">
                        <AppIcon
                            name="search"
                            class-name="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-[#757575]"
                        />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Buscar por nombre, SKU o medida..."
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

                    <!-- Brand Selector -->
                    <div>
                        <select
                            v-model="selectedMarca"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="applyFilters"
                        >
                            <option value="">Todas las marcas</option>
                            <option v-for="m in marcas" :key="m.id" :value="m.id">
                                {{ m.nombre }}
                            </option>
                        </select>
                    </div>

                    <!-- Low Stock Alert Toggle -->
                    <div>
                        <button
                            type="button"
                            class="w-full flex items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold transition-colors border"
                            :class="[
                                filterBajoStock
                                    ? 'border-red-600 bg-red-50 text-red-700'
                                    : 'border-[#E5E5E5] bg-white text-[#1A1A1A] hover:bg-[#F5F5F5]'
                            ]"
                            @click="toggleBajoStock"
                        >
                            <span class="flex items-center gap-1.5">
                                <AppIcon name="alert-triangle" class-name="h-4 w-4" />
                                <span>Solo Bajo Stock</span>
                            </span>
                            <span
                                class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                                :class="conteo_bajo_stock > 0 ? 'bg-red-600 text-white' : 'bg-[#E5E5E5] text-[#757575]'"
                            >
                                {{ conteo_bajo_stock }}
                            </span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Products Table Card -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th scope="col" class="py-3 px-4">Código / SKU</th>
                                <th scope="col" class="py-3 px-4">Producto & Medida</th>
                                <th scope="col" class="py-3 px-4">Marca & Categoría</th>
                                <th scope="col" class="py-3 px-4 text-right">Costo Reposición</th>
                                <th scope="col" class="py-3 px-4 text-right">Precio Venta</th>
                                <th scope="col" class="py-3 px-4 text-center">Stock Físico</th>
                                <th scope="col" class="py-3 px-4 text-center">Estado</th>
                                <th v-if="canManageInventory" scope="col" class="py-3 px-4 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5] text-[#1A1A1A]">
                            <tr
                                v-for="producto in productos.data"
                                :key="producto.id"
                                class="hover:bg-[#F5F5F5]/60 transition-colors"
                            >
                                <td class="py-3.5 px-4 font-mono font-medium text-[#757575]">
                                    {{ producto.codigo_sku || '—' }}
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-semibold text-[#1A1A1A]">
                                        {{ producto.nombre }}
                                    </div>
                                    <div v-if="producto.medida_cubierta" class="mt-0.5">
                                        <span class="inline-block rounded bg-[#221BE7]/10 text-[#221BE7] px-1.5 py-0.5 font-bold text-[10px]">
                                            {{ producto.medida_cubierta }}
                                        </span>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 text-[#757575]">
                                    <div>{{ producto.marca?.nombre || 'Sin marca' }}</div>
                                    <div class="text-[10px] text-[#B1B1B1]">
                                        {{ producto.categoria?.nombre || 'General' }}
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 text-right font-medium text-[#1A1A1A]">
                                    {{ formatGs(producto.costo_unitario_actual) }}
                                </td>
                                <td class="py-3.5 px-4 text-right font-bold text-[#221BE7]">
                                    {{ formatGs(producto.precio_venta_sugerido) }}
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <span
                                            class="font-bold text-sm"
                                            :class="Number(producto.stock_actual) <= Number(producto.stock_minimo) ? 'text-red-600' : 'text-[#1A1A1A]'"
                                        >
                                            {{ producto.stock_actual }}
                                        </span>
                                        <span class="text-[10px] text-[#757575]">
                                            / mín: {{ producto.stock_minimo }}
                                        </span>
                                    </div>
                                    <span
                                        v-if="Number(producto.stock_actual) <= Number(producto.stock_minimo)"
                                        class="inline-block mt-0.5 rounded px-1.5 py-0.2 text-[9px] font-bold uppercase tracking-wider bg-red-100 text-red-700"
                                    >
                                        Bajo Stock
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <span
                                        class="inline-block rounded-md px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider"
                                        :class="producto.activo ? 'bg-[#221BE7] text-white' : 'bg-[#B1B1B1] text-white'"
                                    >
                                        {{ producto.activo ? 'Activo' : 'Inactivo' }}
                                    </span>
                                </td>
                                <td v-if="canManageInventory" class="py-3.5 px-4 text-right space-x-1">
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#221BE7] transition-colors"
                                        title="Editar producto"
                                        @click="openEditModal(producto)"
                                    >
                                        <AppIcon name="edit" class-name="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-[#757575] hover:bg-red-50 hover:text-red-600 transition-colors"
                                        title="Eliminar producto"
                                        @click="deleteProduct(producto)"
                                    >
                                        <AppIcon name="trash" class-name="h-4 w-4" />
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="productos.data.length === 0">
                                <td :colspan="canManageInventory ? 8 : 7" class="py-12 text-center text-[#757575]">
                                    <AppIcon name="package" class-name="mx-auto h-8 w-8 text-[#B1B1B1] mb-2" />
                                    <p class="font-medium">No se encontraron productos registrados.</p>
                                    <p class="text-[11px] mt-0.5">Haga clic en "+ Nuevo Producto" para dar de alta el primero en el catálogo.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination footer -->
                <div v-if="productos.links.length > 3" class="border-t border-[#E5E5E5] px-4 pb-4">
                    <Pagination :links="productos.links" />
                </div>
            </div>

            <!-- Modal for Create / Edit -->
            <Modal
                :show="isModalOpen"
                :title="editingProduct ? 'Editar Producto' : 'Nuevo Producto / Cubierta'"
                max-width="2xl"
                @close="closeModal"
            >
                <form @submit.prevent="submitForm" class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="md:col-span-2">
                            <label for="p-nombre" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Nombre del Producto *
                            </label>
                            <input
                                id="p-nombre"
                                v-model="form.nombre"
                                type="text"
                                required
                                maxlength="200"
                                placeholder="Ej: Cubierta Pirelli Scorpion ATR"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                            <p v-if="form.errors.nombre" class="mt-1 text-xs text-red-600 font-medium">
                                {{ form.errors.nombre }}
                            </p>
                        </div>

                        <div>
                            <label for="p-sku" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Código SKU / Referencia
                            </label>
                            <input
                                id="p-sku"
                                v-model="form.codigo_sku"
                                type="text"
                                maxlength="50"
                                placeholder="Ej: CUB-PIR-1956515"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                            <p v-if="form.errors.codigo_sku" class="mt-1 text-xs text-red-600 font-medium">
                                {{ form.errors.codigo_sku }}
                            </p>
                        </div>

                        <div>
                            <label for="p-medida" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Medida de Cubierta
                            </label>
                            <input
                                id="p-medida"
                                v-model="form.medida_cubierta"
                                type="text"
                                maxlength="50"
                                placeholder="Ej: 195/65 R15 o 265/70 R16"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                            <p v-if="form.errors.medida_cubierta" class="mt-1 text-xs text-red-600 font-medium">
                                {{ form.errors.medida_cubierta }}
                            </p>
                        </div>

                        <div>
                            <label for="p-cat" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Categoría
                            </label>
                            <select
                                id="p-cat"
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
                            <label for="p-marca" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Marca
                            </label>
                            <select
                                id="p-marca"
                                v-model="form.marca_id"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            >
                                <option value="">Seleccione marca...</option>
                                <option v-for="m in marcas" :key="m.id" :value="m.id">
                                    {{ m.nombre }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label for="p-prov" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Proveedor Habitual
                            </label>
                            <select
                                id="p-prov"
                                v-model="form.proveedor_habitual_id"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            >
                                <option value="">Seleccione proveedor habitual...</option>
                                <option v-for="p in proveedores" :key="p.id" :value="p.id">
                                    {{ p.razon_social }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label for="p-tasa" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Tasa IVA
                            </label>
                            <select
                                id="p-tasa"
                                v-model="form.tasa_iva"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            >
                                <option :value="10">IVA 10% (General)</option>
                                <option :value="5">IVA 5%</option>
                                <option :value="0">Exenta (0%)</option>
                            </select>
                        </div>

                        <div>
                            <label for="p-costo" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Costo Reposición (Gs.)
                            </label>
                            <input
                                id="p-costo"
                                v-model.number="form.costo_unitario_actual"
                                type="number"
                                min="0"
                                step="1"
                                placeholder="0"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                            <p v-if="form.errors.costo_unitario_actual" class="mt-1 text-xs text-red-600 font-medium">
                                {{ form.errors.costo_unitario_actual }}
                            </p>
                        </div>

                        <div>
                            <label for="p-precio" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Precio Venta Sugerido (Gs.) *
                            </label>
                            <input
                                id="p-precio"
                                v-model.number="form.precio_venta_sugerido"
                                type="number"
                                min="0"
                                step="1"
                                required
                                placeholder="0"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                            <p v-if="form.errors.precio_venta_sugerido" class="mt-1 text-xs text-red-600 font-medium">
                                {{ form.errors.precio_venta_sugerido }}
                            </p>
                        </div>

                        <div>
                            <label for="p-min" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Stock Mínimo de Alerta
                            </label>
                            <input
                                id="p-min"
                                v-model.number="form.stock_minimo"
                                type="number"
                                min="0"
                                step="1"
                                placeholder="4"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>

                        <div v-if="!editingProduct">
                            <label for="p-stock-ini" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Stock Inicial (Asentado en Kardex)
                            </label>
                            <input
                                id="p-stock-ini"
                                v-model.number="form.stock_inicial"
                                type="number"
                                min="0"
                                step="1"
                                placeholder="0"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>

                        <div class="flex items-center gap-2 pt-5">
                            <input
                                id="p-activo"
                                v-model="form.activo"
                                type="checkbox"
                                class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                            />
                            <label for="p-activo" class="text-xs font-medium text-[#1A1A1A]">
                                Producto Activo para Ventas y Presupuestos
                            </label>
                        </div>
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
                            {{ form.processing ? 'Guardando...' : (editingProduct ? 'Actualizar Producto' : 'Registrar Producto') }}
                        </button>
                    </div>
                </form>
            </Modal>

            <!-- Excel Import Modal -->
            <ExcelImportModal
                :show="isImportModalOpen"
                tipo="productos"
                :upload-url="importProductos.url()"
                :template-url="productosTemplate.url()"
                @close="isImportModalOpen = false"
            />
        </div>
    </AppLayout>
</template>
