<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import type { Producto, Proveedor } from '../../../types';

interface ItemForm {
    producto_id: number | '';
    cantidad: number;
    costo_unitario_compra: number;
    tasa_iva: number;
}

const props = defineProps<{
    proveedores: Array<Pick<Proveedor, 'id' | 'razon_social' | 'ruc'>>;
    productos: Array<Pick<Producto, 'id' | 'nombre' | 'codigo_sku' | 'medida_cubierta' | 'costo_unitario_actual' | 'stock_actual'>>;
}>();

const form = useForm({
    proveedor_id: '' as number | '',
    nro_factura_compra: '',
    fecha_compra: new Date().toISOString().substring(0, 10),
    condicion_compra: 'contado',
    fecha_vencimiento: '',
    items: [
        {
            producto_id: '' as number | '',
            cantidad: 1,
            costo_unitario_compra: 0,
            tasa_iva: 10,
        },
    ] as ItemForm[],
});

const addItem = () => {
    form.items.push({
        producto_id: '',
        cantidad: 1,
        costo_unitario_compra: 0,
        tasa_iva: 10,
    });
};

const removeItem = (index: number) => {
    if (form.items.length > 1) {
        form.items.splice(index, 1);
    }
};

const onProductSelected = (index: number) => {
    const pId = form.items[index].producto_id;
    if (pId) {
        const prod = props.productos.find((p) => p.id === Number(pId));
        if (prod && form.items[index].costo_unitario_compra === 0) {
            form.items[index].costo_unitario_compra = Number(prod.costo_unitario_actual) || 0;
        }
    }
};

const calculations = computed(() => {
    let total = 0;
    let totalIva10 = 0;
    let totalIva5 = 0;

    form.items.forEach((item) => {
        const qty = Number(item.cantidad) || 0;
        const cost = Number(item.costo_unitario_compra) || 0;
        const lineTotal = Math.round(qty * cost);

        total += lineTotal;
        if (item.tasa_iva === 10) {
            totalIva10 += Math.round(lineTotal / 11);
        } else if (item.tasa_iva === 5) {
            totalIva5 += Math.round(lineTotal / 21);
        }
    });

    const totalIva = totalIva10 + totalIva5;
    const subtotalNeto = total - totalIva;

    return {
        total,
        totalIva10,
        totalIva5,
        totalIva,
        subtotalNeto,
    };
});

const submit = () => {
    form.post('/compras');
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
    <AppLayout title="Registrar Factura de Compra">
        <div class="space-y-6 max-w-5xl mx-auto">
            <!-- Header Section -->
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                        Registrar Factura de Compra
                    </h2>
                    <p class="text-xs text-[#757575] mt-0.5">
                        Incremente el stock de productos y actualice el costo de reposición con base en la factura legal del proveedor.
                    </p>
                </div>
                <Link
                    href="/compras"
                    class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                >
                    Volver a Compras
                </Link>
            </div>

            <form @submit.prevent="submit" class="space-y-6">
                <!-- Invoice Header Card -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-4">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-[#757575] border-b border-[#E5E5E5] pb-2">
                        Datos del Comprobante
                    </h3>
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div class="md:col-span-2">
                            <label for="c-proveedor" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Proveedor *
                            </label>
                            <select
                                id="c-proveedor"
                                v-model="form.proveedor_id"
                                required
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            >
                                <option value="">Seleccione el proveedor...</option>
                                <option v-for="prov in proveedores" :key="prov.id" :value="prov.id">
                                    {{ prov.razon_social }} (RUC: {{ prov.ruc }})
                                </option>
                            </select>
                            <p v-if="form.errors.proveedor_id" class="mt-1 text-xs text-red-600 font-medium">
                                {{ form.errors.proveedor_id }}
                            </p>
                        </div>

                        <div>
                            <label for="c-nro" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                N° Factura Legal *
                            </label>
                            <input
                                id="c-nro"
                                v-model="form.nro_factura_compra"
                                type="text"
                                required
                                maxlength="50"
                                placeholder="001-001-0001234"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                            <p v-if="form.errors.nro_factura_compra" class="mt-1 text-xs text-red-600 font-medium">
                                {{ form.errors.nro_factura_compra }}
                            </p>
                        </div>

                        <div>
                            <label for="c-fecha" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Fecha de Emisión *
                            </label>
                            <input
                                id="c-fecha"
                                v-model="form.fecha_compra"
                                type="date"
                                required
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                            <p v-if="form.errors.fecha_compra" class="mt-1 text-xs text-red-600 font-medium">
                                {{ form.errors.fecha_compra }}
                            </p>
                        </div>

                        <div>
                            <label for="c-condicion" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Condición de Venta
                            </label>
                            <select
                                id="c-condicion"
                                v-model="form.condicion_compra"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            >
                                <option value="contado">Contado</option>
                                <option value="credito">Crédito</option>
                            </select>
                        </div>

                        <div v-if="form.condicion_compra === 'credito'">
                            <label for="c-vencimiento" class="block text-xs font-semibold uppercase tracking-wider text-[#757575] mb-1">
                                Vencimiento (Opcional)
                            </label>
                            <input
                                id="c-vencimiento"
                                v-model="form.fecha_vencimiento"
                                type="date"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                            <p class="mt-0.5 text-[10px] text-[#757575]">
                                Por defecto: 30 días o crédito del proveedor.
                            </p>
                            <p v-if="form.errors.fecha_vencimiento" class="mt-1 text-xs text-red-600 font-medium">
                                {{ form.errors.fecha_vencimiento }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Invoice Line Items Card -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 space-y-4">
                    <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-3">
                        <h3 class="text-sm font-bold uppercase tracking-wider text-[#757575]">
                            Ítems de la Factura (Cubiertas y Productos)
                        </h3>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-[#221BE7] bg-white px-3 py-1.5 text-xs font-semibold text-[#221BE7] hover:bg-[#ecebfe] transition-colors"
                            @click="addItem"
                        >
                            <AppIcon name="plus" class-name="h-4 w-4" />
                            <span>Agregar Producto</span>
                        </button>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                                <tr>
                                    <th scope="col" class="py-2.5 px-3 min-w-[260px]">Producto / Medida</th>
                                    <th scope="col" class="py-2.5 px-3 text-center w-24">Cantidad</th>
                                    <th scope="col" class="py-2.5 px-3 text-right w-36">Costo Unit. (Gs.)</th>
                                    <th scope="col" class="py-2.5 px-3 text-center w-28">IVA</th>
                                    <th scope="col" class="py-2.5 px-3 text-right w-36">Total Línea</th>
                                    <th scope="col" class="py-2.5 px-3 text-center w-12"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr v-for="(item, idx) in form.items" :key="idx">
                                    <td class="py-3 px-3">
                                        <select
                                            v-model="item.producto_id"
                                            required
                                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                            @change="onProductSelected(idx)"
                                        >
                                            <option value="">Seleccione producto...</option>
                                            <option v-for="prod in productos" :key="prod.id" :value="prod.id">
                                                {{ prod.nombre }}
                                                {{ prod.medida_cubierta ? `[${prod.medida_cubierta}]` : '' }}
                                                (Stock actual: {{ prod.stock_actual }})
                                            </option>
                                        </select>
                                    </td>
                                    <td class="py-3 px-3">
                                        <input
                                            v-model.number="item.cantidad"
                                            type="number"
                                            min="0.01"
                                            step="any"
                                            required
                                            placeholder="1"
                                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-center text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                        />
                                    </td>
                                    <td class="py-3 px-3">
                                        <input
                                            v-model.number="item.costo_unitario_compra"
                                            type="number"
                                            min="0"
                                            step="1"
                                            required
                                            placeholder="0"
                                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-right text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                        />
                                    </td>
                                    <td class="py-3 px-3">
                                        <select
                                            v-model="item.tasa_iva"
                                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-2 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                        >
                                            <option :value="10">IVA 10%</option>
                                            <option :value="5">IVA 5%</option>
                                            <option :value="0">Exenta</option>
                                        </select>
                                    </td>
                                    <td class="py-3 px-3 text-right font-bold text-[#1A1A1A]">
                                        {{ formatGs((Number(item.cantidad) || 0) * (Number(item.costo_unitario_compra) || 0)) }}
                                    </td>
                                    <td class="py-3 px-3 text-center">
                                        <button
                                            type="button"
                                            :disabled="form.items.length <= 1"
                                            class="rounded-lg p-1.5 text-[#757575] hover:bg-red-50 hover:text-red-600 disabled:opacity-30 transition-colors"
                                            title="Eliminar fila"
                                            @click="removeItem(idx)"
                                        >
                                            <AppIcon name="trash" class-name="h-4 w-4" />
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <p v-if="form.errors.items" class="text-xs text-red-600 font-medium">
                        {{ form.errors.items }}
                    </p>
                </div>

                <!-- Totals & Confirmation Card -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6">
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-6">
                        <div class="space-y-1 text-xs text-[#757575]">
                            <p>• Al confirmar la compra, el stock físico de los productos se incrementará inmediatamente.</p>
                            <p>• El costo unitario de reposición se actualizará al nuevo costo de compra.</p>
                            <p>• Se creará un asiento de entrada inmutable en el Kardex de inventario.</p>
                        </div>

                        <!-- Calculation breakdown -->
                        <div class="w-full md:w-80 space-y-2 rounded-xl bg-[#F5F5F5] p-4 text-xs">
                            <div class="flex justify-between text-[#757575]">
                                <span>Subtotal Neto:</span>
                                <span>{{ formatGs(calculations.subtotalNeto) }}</span>
                            </div>
                            <div class="flex justify-between text-[#757575]">
                                <span>IVA 10%:</span>
                                <span>{{ formatGs(calculations.totalIva10) }}</span>
                            </div>
                            <div v-if="calculations.totalIva5 > 0" class="flex justify-between text-[#757575]">
                                <span>IVA 5%:</span>
                                <span>{{ formatGs(calculations.totalIva5) }}</span>
                            </div>
                            <div class="border-t border-[#E5E5E5] pt-2 flex justify-between font-bold text-sm text-[#1A1A1A]">
                                <span>Total Factura:</span>
                                <span class="text-[#221BE7]">{{ formatGs(calculations.total) }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Action buttons -->
                    <div class="flex items-center justify-end gap-3 mt-6 pt-4 border-t border-[#E5E5E5]">
                        <Link
                            href="/compras"
                            class="rounded-xl border border-[#E5E5E5] bg-white px-5 py-2.5 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                        >
                            Cancelar
                        </Link>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="rounded-xl bg-[#221BE7] px-6 py-2.5 text-xs font-bold text-white hover:bg-[#1a14b5] transition-colors disabled:opacity-50"
                        >
                            {{ form.processing ? 'Registrando Compra...' : 'Confirmar y Asentar Stock' }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
