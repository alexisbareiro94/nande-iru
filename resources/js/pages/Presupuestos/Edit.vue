<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { CatalogoServicio, Cliente, Empleado, Presupuesto, Producto, Vehiculo } from '../../types';

const props = defineProps<{
    presupuesto: Presupuesto;
    clientes: Cliente[];
    vehiculos: Vehiculo[];
    vendedores: Empleado[];
    productos: Producto[];
    servicios: CatalogoServicio[];
}>();

const isProspectClient = ref(!props.presupuesto.cliente_id);

interface ItemDraft {
    id?: number;
    tipo_item: 'producto' | 'servicio';
    producto_id: number | null;
    catalogo_servicio_id: number | null;
    descripcion: string;
    cantidad: number;
    precio_unitario_con_iva: number;
    descuento_monto: number;
    tasa_iva: number;
}

const form = useForm({
    cliente_id: props.presupuesto.cliente_id ? String(props.presupuesto.cliente_id) : '',
    nombre_cliente: props.presupuesto.nombre_cliente || '',
    telefono_cliente: props.presupuesto.telefono_cliente || '',
    email_cliente: props.presupuesto.email_cliente || '',
    vehiculo_id: props.presupuesto.vehiculo_id ? String(props.presupuesto.vehiculo_id) : '',
    vehiculo_info: props.presupuesto.vehiculo_info || '',
    vendedor_id: props.presupuesto.vendedor_id ? String(props.presupuesto.vendedor_id) : '',
    dias_validez: props.presupuesto.dias_validez || 15,
    estado: props.presupuesto.estado,
    observaciones: props.presupuesto.observaciones || '',
    items: (props.presupuesto.items || []).map(it => ({
        id: it.id,
        tipo_item: it.tipo_item,
        producto_id: it.producto_id,
        catalogo_servicio_id: it.catalogo_servicio_id,
        descripcion: it.descripcion,
        cantidad: Number(it.cantidad),
        precio_unitario_con_iva: Number(it.precio_unitario_con_iva),
        descuento_monto: Number(it.descuento_monto),
        tasa_iva: it.tasa_iva || 10,
    })) as ItemDraft[],
});

// Draft Selector
const newItemTipo = ref<'servicio' | 'producto'>('servicio');
const newItemId = ref('');
const newItemQty = ref(1);
const newItemPrice = ref(0);
const newItemDiscount = ref(0);

const onItemSelected = () => {
    if (!newItemId.value) {
        newItemPrice.value = 0;
        return;
    }

    if (newItemTipo.value === 'servicio') {
        const s = props.servicios.find(serv => String(serv.id) === String(newItemId.value));
        if (s) {
            newItemPrice.value = Number(s.precio_base);
        }
    } else {
        const p = props.productos.find(prod => String(prod.id) === String(newItemId.value));
        if (p) {
            newItemPrice.value = Number(p.precio_venta_sugerido);
        }
    }
};

const addItemDraft = () => {
    if (!newItemId.value) return;

    if (newItemTipo.value === 'servicio') {
        const s = props.servicios.find(serv => String(serv.id) === String(newItemId.value));
        if (!s) return;
        form.items.push({
            tipo_item: 'servicio',
            producto_id: null,
            catalogo_servicio_id: s.id,
            descripcion: s.nombre,
            cantidad: Number(newItemQty.value) > 0 ? Number(newItemQty.value) : 1,
            precio_unitario_con_iva: Number(newItemPrice.value) >= 0 ? Number(newItemPrice.value) : Number(s.precio_base),
            descuento_monto: Number(newItemDiscount.value) >= 0 ? Number(newItemDiscount.value) : 0,
            tasa_iva: s.tasa_iva || 10,
        });
    } else {
        const p = props.productos.find(prod => String(prod.id) === String(newItemId.value));
        if (!p) return;
        form.items.push({
            tipo_item: 'producto',
            producto_id: p.id,
            catalogo_servicio_id: null,
            descripcion: p.nombre + (p.medida_cubierta ? ` (${p.medida_cubierta})` : ''),
            cantidad: Number(newItemQty.value) > 0 ? Number(newItemQty.value) : 1,
            precio_unitario_con_iva: Number(newItemPrice.value) >= 0 ? Number(newItemPrice.value) : Number(p.precio_venta_sugerido),
            descuento_monto: Number(newItemDiscount.value) >= 0 ? Number(newItemDiscount.value) : 0,
            tasa_iva: p.tasa_iva || 10,
        });
    }

    newItemId.value = '';
    newItemQty.value = 1;
    newItemPrice.value = 0;
    newItemDiscount.value = 0;
};

const removeItemDraft = (index: number) => {
    form.items.splice(index, 1);
};

// Filter vehicles by client
const filteredVehiculos = computed(() => {
    if (!form.cliente_id) return props.vehiculos;
    return props.vehiculos.filter(v => String(v.cliente_id) === String(form.cliente_id));
});

// Live totals calculation
const totals = computed(() => {
    let subtotalBruto = 0;
    let descuentoTotal = 0;
    let gravado10 = 0;
    let iva10 = 0;
    let gravado5 = 0;
    let iva5 = 0;
    let exento = 0;

    for (const it of form.items) {
        const qty = Number(it.cantidad);
        const price = Number(it.precio_unitario_con_iva);
        const desc = Number(it.descuento_monto);
        const finalUnit = Math.max(0, price - desc);
        const lineBruto = qty * finalUnit;

        subtotalBruto += qty * price;
        descuentoTotal += qty * desc;

        if (it.tasa_iva === 10) {
            const lineIva = lineBruto / 11;
            gravado10 += (lineBruto - lineIva);
            iva10 += lineIva;
        } else if (it.tasa_iva === 5) {
            const lineIva = lineBruto / 21;
            gravado5 += (lineBruto - lineIva);
            iva5 += lineIva;
        } else {
            exento += lineBruto;
        }
    }

    const totalGeneral = gravado10 + gravado5 + exento + iva10 + iva5;

    return {
        subtotalBruto: Math.round(subtotalBruto),
        descuentoTotal: Math.round(descuentoTotal),
        gravado10: Math.round(gravado10),
        iva10: Math.round(iva10),
        gravado5: Math.round(gravado5),
        iva5: Math.round(iva5),
        exento: Math.round(exento),
        totalGeneral: Math.round(totalGeneral),
    };
});

const formatGs = (amount: number | string) => {
    return new Intl.NumberFormat('es-PY', {
        style: 'currency',
        currency: 'PYG',
        maximumFractionDigits: 0,
    }).format(Number(amount));
};

const submitForm = () => {
    if (newItemId.value) {
        addItemDraft();
    }
    form.put(`/presupuestos/${props.presupuesto.id}`);
};
</script>

<template>
    <AppLayout title="Editar Cotización">
        <Head :title="`Editar Cotización #${presupuesto.numero_presupuesto}`" />

        <div class="mx-auto max-w-4xl space-y-6">
            <div class="flex items-center justify-between">
                <Link
                    :href="`/presupuestos/${presupuesto.id}`"
                    class="inline-flex items-center gap-2 text-sm font-medium text-[#757575] hover:text-[#221BE7] transition-colors"
                >
                    <AppIcon name="arrow-left" class-name="h-4 w-4" />
                    <span>Volver al Presupuesto</span>
                </Link>

                <span class="rounded-full bg-[#221BE7]/10 px-3 py-1 text-xs font-semibold text-[#221BE7]">
                    Edición de Cotización
                </span>
            </div>

            <!-- Header Card -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm">
                <h1 class="text-xl font-bold tracking-tight text-[#1A1A1A]">
                    Editar Presupuesto #{{ presupuesto.numero_presupuesto }}
                </h1>
                <p class="mt-1 text-sm text-[#757575]">
                    Actualiza ítems, descuentos o condiciones comerciales antes de confirmarlo al cliente.
                </p>
            </div>

            <form @submit.prevent="submitForm" class="space-y-6">
                <!-- Section 1: Customer & Vehicle -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm space-y-6">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between border-b border-[#E5E5E5] pb-3 gap-2">
                        <h2 class="text-base font-bold text-[#1A1A1A] flex items-center gap-2">
                            <AppIcon name="users" class-name="h-5 w-5 text-[#221BE7]" />
                            <span>1. Cliente y Vehículo</span>
                        </h2>

                        <div class="flex items-center rounded-lg border border-[#E5E5E5] p-0.5 bg-[#F5F5F5] text-xs font-semibold">
                            <button
                                type="button"
                                class="px-3 py-1.5 rounded-md transition-all cursor-pointer"
                                :class="!isProspectClient ? 'bg-[#221BE7] text-white shadow-sm' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                @click="isProspectClient = false"
                            >
                                Registrado
                            </button>
                            <button
                                type="button"
                                class="px-3 py-1.5 rounded-md transition-all cursor-pointer"
                                :class="isProspectClient ? 'bg-[#221BE7] text-white shadow-sm' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                @click="isProspectClient = true; form.cliente_id = '';"
                            >
                                Prospecto
                            </button>
                        </div>
                    </div>

                    <div v-if="!isProspectClient" class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Cliente
                            </label>
                            <select
                                v-model="form.cliente_id"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                            >
                                <option value="">-- Seleccionar Cliente --</option>
                                <option v-for="c in clientes" :key="c.id" :value="c.id">
                                    {{ c.nombre_razon_social }} (RUC: {{ c.ruc_ci || 'S/D' }})
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Vehículo
                            </label>
                            <select
                                v-model="form.vehiculo_id"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                            >
                                <option value="">-- Seleccionar Vehículo --</option>
                                <option v-for="v in filteredVehiculos" :key="v.id" :value="v.id">
                                    {{ v.patente }} — {{ v.modelo }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <div v-else class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    Nombre del Cliente
                                </label>
                                <input
                                    v-model="form.nombre_cliente"
                                    type="text"
                                    class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    Teléfono / WhatsApp
                                </label>
                                <input
                                    v-model="form.telefono_cliente"
                                    type="text"
                                    class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    Email
                                </label>
                                <input
                                    v-model="form.email_cliente"
                                    type="email"
                                    class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                                />
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Vehículo / Rodado
                            </label>
                            <input
                                v-model="form.vehiculo_info"
                                type="text"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                            />
                        </div>
                    </div>

                    <!-- Commercial Conditions -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-4 border-t border-[#E5E5E5]">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Asesor / Vendedor
                            </label>
                            <select
                                v-model="form.vendedor_id"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                            >
                                <option value="">-- Sin Asesor Específico --</option>
                                <option v-for="vend in vendedores" :key="vend.id" :value="vend.id">
                                    {{ vend.nombre_completo }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Validez (Días)
                            </label>
                            <input
                                v-model.number="form.dias_validez"
                                type="number"
                                min="1"
                                max="180"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Estado
                            </label>
                            <select
                                v-model="form.estado"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                            >
                                <option value="emitido">Emitido</option>
                                <option value="aprobado">Aprobado</option>
                                <option value="rechazado">Rechazado</option>
                                <option value="borrador">Borrador</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Section 2: Items -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm space-y-4">
                    <h2 class="text-base font-bold text-[#1A1A1A] flex items-center gap-2 border-b border-[#E5E5E5] pb-3">
                        <AppIcon name="package" class-name="h-5 w-5 text-[#221BE7]" />
                        <span>2. Ítems de la Cotización</span>
                    </h2>

                    <!-- Item Selector Controls -->
                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4 space-y-3">
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[#757575] mb-1">
                                    Tipo
                                </label>
                                <select
                                    v-model="newItemTipo"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                                    @change="newItemId = ''; newItemPrice = 0;"
                                >
                                    <option value="servicio">Servicio</option>
                                    <option value="producto">Producto</option>
                                </select>
                            </div>

                            <div class="sm:col-span-4">
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[#757575] mb-1">
                                    {{ newItemTipo === 'servicio' ? 'Servicio' : 'Cubierta / Pieza' }}
                                </label>
                                <select
                                    v-if="newItemTipo === 'servicio'"
                                    v-model="newItemId"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                                    @change="onItemSelected"
                                >
                                    <option value="">-- Seleccionar Servicio --</option>
                                    <option v-for="s in servicios" :key="s.id" :value="s.id">
                                        {{ s.nombre }} ({{ formatGs(s.precio_base) }})
                                    </option>
                                </select>
                                <select
                                    v-else
                                    v-model="newItemId"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                                    @change="onItemSelected"
                                >
                                    <option value="">-- Seleccionar Cubierta --</option>
                                    <option v-for="p in productos" :key="p.id" :value="p.id">
                                        {{ p.nombre }} ({{ formatGs(p.precio_venta_sugerido) }})
                                    </option>
                                </select>
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[#757575] mb-1">
                                    Cant.
                                </label>
                                <input
                                    v-model.number="newItemQty"
                                    type="number"
                                    min="1"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                                />
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[#757575] mb-1">
                                    Precio Unit. (Gs)
                                </label>
                                <input
                                    v-model.number="newItemPrice"
                                    type="number"
                                    min="0"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none"
                                />
                            </div>

                            <div class="sm:col-span-2">
                                <button
                                    type="button"
                                    class="w-full rounded-xl bg-[#221BE7] py-2 text-xs font-bold text-white hover:bg-[#1b15be] transition-colors cursor-pointer"
                                    @click="addItemDraft"
                                >
                                    + Agregar
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Items Table -->
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] font-bold uppercase text-[#757575]">
                                <tr>
                                    <th class="py-2.5 px-3">Tipo</th>
                                    <th class="py-2.5 px-3">Descripción</th>
                                    <th class="py-2.5 px-3 text-center">Cant.</th>
                                    <th class="py-2.5 px-3 text-right">Precio Unit.</th>
                                    <th class="py-2.5 px-3 text-right">Subtotal</th>
                                    <th class="py-2.5 px-3 text-center">Quitar</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr v-for="(item, idx) in form.items" :key="idx">
                                    <td class="py-2.5 px-3 uppercase text-[10px] font-bold text-[#757575]">
                                        {{ item.tipo_item }}
                                    </td>
                                    <td class="py-2.5 px-3 font-semibold text-[#1A1A1A]">
                                        {{ item.descripcion }}
                                    </td>
                                    <td class="py-2.5 px-3 text-center font-mono font-medium">
                                        {{ item.cantidad }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono text-[#757575]">
                                        {{ formatGs(item.precio_unitario_con_iva) }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right font-mono font-bold text-[#1A1A1A]">
                                        {{ formatGs(item.cantidad * item.precio_unitario_con_iva) }}
                                    </td>
                                    <td class="py-2.5 px-3 text-center">
                                        <button
                                            type="button"
                                            class="text-red-500 hover:text-red-700 cursor-pointer p-1"
                                            @click="removeItemDraft(idx)"
                                        >
                                            <AppIcon name="trash" class-name="h-4 w-4" />
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Totals -->
                    <div class="flex justify-end border-t border-[#E5E5E5] pt-4">
                        <div class="text-right space-y-1">
                            <div class="text-sm font-bold text-[#1A1A1A]">
                                TOTAL PRESUPUESTO: <span class="text-lg font-mono text-[#221BE7]">{{ formatGs(totals.totalGeneral) }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section 3: Observaciones -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm space-y-4">
                    <h2 class="text-base font-bold text-[#1A1A1A] flex items-center gap-2 border-b border-[#E5E5E5] pb-3">
                        <AppIcon name="file-text" class-name="h-5 w-5 text-[#221BE7]" />
                        <span>3. Observaciones y Condiciones</span>
                    </h2>

                    <textarea
                        v-model="form.observaciones"
                        rows="2"
                        class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                    ></textarea>
                </div>

                <!-- Actions -->
                <div class="flex items-center justify-end gap-3">
                    <Link
                        :href="`/presupuestos/${presupuesto.id}`"
                        class="rounded-xl border border-[#E5E5E5] bg-white px-5 py-2.5 text-sm font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                    >
                        Cancelar
                    </Link>

                    <button
                        type="submit"
                        :disabled="form.processing || form.items.length === 0"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-6 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-[#1b15be] transition-colors disabled:opacity-50 cursor-pointer"
                    >
                        <AppIcon name="check" class-name="h-4 w-4" />
                        <span>{{ form.processing ? 'Guardando Cambios...' : 'Actualizar Presupuesto' }}</span>
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
