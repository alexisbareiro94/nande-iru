<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { quickStoreProducto } from '../../actions/App/Http/Controllers/PrecioController';
import type { Categoria, Marca, PrecioNoRegistradoItem, Proveedor } from '../../types';
import AppIcon from '../ui/AppIcon.vue';
import Modal from '../ui/Modal.vue';

export interface QuickCreatedProductoPayload {
    id: number;
    nombre: string;
    codigo_sku: string | null;
    medida_cubierta: string;
    marca: string | null;
    categoria: string | null;
    stock_actual: number;
    costo_unitario_actual: number;
    precio_venta_sugerido: number;
}

const props = defineProps<{
    show: boolean;
    item: PrecioNoRegistradoItem | null;
    proveedorId: number | string;
    proveedores: Array<Pick<Proveedor, 'id' | 'razon_social'>>;
    marcas: Array<Pick<Marca, 'id' | 'nombre'>>;
    categorias: Array<Pick<Categoria, 'id' | 'nombre' | 'tipo'>>;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'created', payload: { producto: QuickCreatedProductoPayload; item: PrecioNoRegistradoItem }): void;
}>();

const http = useHttp({
    nombre: '',
    codigo_sku: '',
    medida_cubierta: '',
    categoria_id: '' as number | string,
    marca_id: '' as number | string,
    proveedor_habitual_id: '' as number | string,
    costo_unitario_actual: 0,
    precio_venta_sugerido: 0,
    tasa_iva: 10,
    stock_minimo: 4,
    stock_inicial: 0,
});

const serverError = ref('');

const findDefaultCategoriaId = (): number | string => {
    const cubiertaCat = props.categorias.find(
        (cat) => cat.tipo === 'cubierta' || cat.nombre.toLowerCase().includes('cubierta')
    );

    return cubiertaCat ? cubiertaCat.id : '';
};

const populateFromItem = () => {
    http.clearErrors();
    serverError.value = '';

    if (!props.item) {
        return;
    }

    http.nombre = `Cubierta ${props.item.medida_display}`;
    http.codigo_sku = '';
    http.medida_cubierta = props.item.medida_display;
    http.categoria_id = findDefaultCategoriaId();
    http.marca_id = '';
    http.proveedor_habitual_id = props.proveedorId ? Number(props.proveedorId) : '';
    http.costo_unitario_actual = props.item.costo_nuevo_gs;
    http.precio_venta_sugerido = props.item.precio_venta_nuevo_gs;
    http.tasa_iva = 10;
    http.stock_minimo = 4;
    http.stock_inicial = 0;
};

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen) {
            populateFromItem();
        }
    }
);

const close = () => {
    emit('close');
};

const submit = () => {
    if (!props.item) {
        return;
    }

    const currentItem = props.item;
    serverError.value = '';
    http.clearErrors();

    const payload = {
        nombre: http.nombre.trim(),
        codigo_sku: http.codigo_sku.trim() || null,
        medida_cubierta: http.medida_cubierta.trim(),
        categoria_id: http.categoria_id ? Number(http.categoria_id) : null,
        marca_id: http.marca_id ? Number(http.marca_id) : null,
        proveedor_habitual_id: Number(http.proveedor_habitual_id),
        costo_unitario_actual: Number(http.costo_unitario_actual),
        precio_venta_sugerido: Number(http.precio_venta_sugerido),
        tasa_iva: Number(http.tasa_iva),
        stock_minimo: Number(http.stock_minimo),
        stock_inicial: Number(http.stock_inicial),
    };

    http.transform(() => payload).post(quickStoreProducto.url(), {
        onSuccess: (response: unknown) => {
            const data = response as { producto?: QuickCreatedProductoPayload };
            if (data?.producto) {
                emit('created', {
                    producto: data.producto,
                    item: currentItem,
                });
                close();
            }
        },
        onError: (errors: Record<string, string>) => {
            if (errors?.message) {
                serverError.value = errors.message;
            }
        },
    });
};
</script>

<template>
    <Modal :show="show" title="Agregar Cubierta al Catálogo" max-width="2xl" @close="close">
        <form class="space-y-4" @submit.prevent="submit">
            <div
                v-if="item"
                class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-[#221BE7]/20 bg-[#221BE7]/5 px-4 py-2.5 text-xs"
            >
                <div class="flex items-center gap-2">
                    <span class="font-bold text-[#221BE7]">{{ item.medida_display }}</span>
                    <span v-if="item.aro" class="rounded bg-white px-2 py-0.5 text-[11px] font-medium text-[#757575]">
                        Aro {{ item.aro }}
                    </span>
                </div>
                <span class="font-semibold text-[#1A1A1A]">
                    Lista distribuidor: {{ item.precio_usd }} USD
                </span>
            </div>

            <div
                v-if="serverError"
                class="flex items-center gap-2 rounded-xl border border-red-200 bg-red-50 p-3 text-xs font-medium text-red-700"
            >
                <AppIcon name="alert-circle" class-name="h-4 w-4 shrink-0" />
                <span>{{ serverError }}</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label for="qp-nombre" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                        Nombre del Producto *
                    </label>
                    <input
                        id="qp-nombre"
                        v-model="http.nombre"
                        type="text"
                        required
                        maxlength="180"
                        placeholder="Ej. Cubierta 275/60R20 HT"
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                    <p v-if="http.errors.nombre" class="mt-1 text-xs font-medium text-red-600">
                        {{ http.errors.nombre }}
                    </p>
                </div>

                <div>
                    <label for="qp-medida" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                        Medida de Cubierta *
                    </label>
                    <input
                        id="qp-medida"
                        v-model="http.medida_cubierta"
                        type="text"
                        required
                        maxlength="40"
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs font-mono text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                    <p v-if="http.errors.medida_cubierta" class="mt-1 text-xs font-medium text-red-600">
                        {{ http.errors.medida_cubierta }}
                    </p>
                </div>

                <div>
                    <label for="qp-sku" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                        Código / SKU (Opcional)
                    </label>
                    <input
                        id="qp-sku"
                        v-model="http.codigo_sku"
                        type="text"
                        maxlength="60"
                        placeholder="Ej. CUB-2756020"
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs font-mono text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                    <p v-if="http.errors.codigo_sku" class="mt-1 text-xs font-medium text-red-600">
                        {{ http.errors.codigo_sku }}
                    </p>
                </div>

                <div>
                    <label for="qp-marca" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                        Marca
                    </label>
                    <select
                        id="qp-marca"
                        v-model="http.marca_id"
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    >
                        <option value="">Sin marca específica...</option>
                        <option v-for="m in marcas" :key="m.id" :value="m.id">
                            {{ m.nombre }}
                        </option>
                    </select>
                </div>

                <div>
                    <label for="qp-categoria" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                        Categoría
                    </label>
                    <select
                        id="qp-categoria"
                        v-model="http.categoria_id"
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    >
                        <option value="">Seleccione categoría...</option>
                        <option v-for="cat in categorias" :key="cat.id" :value="cat.id">
                            {{ cat.nombre }}
                        </option>
                    </select>
                </div>

                <div>
                    <label for="qp-proveedor" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                        Distribuidor / Proveedor *
                    </label>
                    <select
                        id="qp-proveedor"
                        v-model="http.proveedor_habitual_id"
                        required
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    >
                        <option value="">Seleccione distribuidor...</option>
                        <option v-for="prov in proveedores" :key="prov.id" :value="prov.id">
                            {{ prov.razon_social }}
                        </option>
                    </select>
                </div>

                <div>
                    <label for="qp-iva" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                        Tasa IVA
                    </label>
                    <select
                        id="qp-iva"
                        v-model="http.tasa_iva"
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    >
                        <option :value="10">IVA 10% (General)</option>
                        <option :value="5">IVA 5%</option>
                        <option :value="0">Exenta (0%)</option>
                    </select>
                </div>

                <div>
                    <label for="qp-costo" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                        Costo Compra (Gs.) *
                    </label>
                    <input
                        id="qp-costo"
                        v-model.number="http.costo_unitario_actual"
                        type="number"
                        min="0"
                        step="1"
                        required
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs font-semibold text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                    <p v-if="http.errors.costo_unitario_actual" class="mt-1 text-xs font-medium text-red-600">
                        {{ http.errors.costo_unitario_actual }}
                    </p>
                </div>

                <div>
                    <label for="qp-venta" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                        Precio Venta Sugerido (Gs.) *
                    </label>
                    <input
                        id="qp-venta"
                        v-model.number="http.precio_venta_sugerido"
                        type="number"
                        min="0"
                        step="1"
                        required
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs font-bold text-[#221BE7] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                    <p v-if="http.errors.precio_venta_sugerido" class="mt-1 text-xs font-medium text-red-600">
                        {{ http.errors.precio_venta_sugerido }}
                    </p>
                </div>

                <div>
                    <label for="qp-stock-ini" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                        Stock Inicial
                    </label>
                    <input
                        id="qp-stock-ini"
                        v-model.number="http.stock_inicial"
                        type="number"
                        min="0"
                        step="1"
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                </div>

                <div>
                    <label for="qp-stock-min" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                        Stock Mínimo Alerta
                    </label>
                    <input
                        id="qp-stock-min"
                        v-model.number="http.stock_minimo"
                        type="number"
                        min="0"
                        step="1"
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-[#E5E5E5] pt-4">
                <button
                    type="button"
                    class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-medium text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                    @click="close"
                >
                    Cancelar
                </button>
                <button
                    type="submit"
                    :disabled="http.processing"
                    class="rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1a14b5] transition-colors disabled:opacity-50"
                >
                    {{ http.processing ? 'Agregando...' : 'Agregar al Catálogo' }}
                </button>
            </div>
        </form>
    </Modal>
</template>
