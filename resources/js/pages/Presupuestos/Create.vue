<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { CatalogoServicio, Cliente, Empleado, Producto, Vehiculo } from '../../types';

const props = defineProps<{
    clientes: Cliente[];
    vehiculos: Vehiculo[];
    vendedores: Empleado[];
    productos: Producto[];
    servicios: CatalogoServicio[];
    preselectedClienteId?: number | null;
    preselectedVehiculoId?: number | null;
}>();

const isProspectClient = ref(!props.preselectedClienteId);

interface ItemDraft {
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
    cliente_id: props.preselectedClienteId ? String(props.preselectedClienteId) : '',
    nombre_cliente: '',
    telefono_cliente: '',
    email_cliente: '',
    vehiculo_id: props.preselectedVehiculoId ? String(props.preselectedVehiculoId) : '',
    vehiculo_info: '',
    vendedor_id: '',
    fecha_emision: new Date().toISOString().split('T')[0],
    dias_validez: 15,
    observaciones: 'Precios válidos por 15 días o hasta agotar stock disponible. Incluyen IVA y montaje según detalle.',
    items: [] as ItemDraft[],
});

// Items Draft Selector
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

    // Reset inputs
    newItemId.value = '';
    newItemQty.value = 1;
    newItemPrice.value = 0;
    newItemDiscount.value = 0;
};

const removeItemDraft = (index: number) => {
    form.items.splice(index, 1);
};

// Auto-filter vehicles by client
const filteredVehiculos = computed(() => {
    if (!form.cliente_id) return props.vehiculos;
    return props.vehiculos.filter(v => String(v.cliente_id) === String(form.cliente_id));
});

// Live financial totals calculation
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
    form.post('/presupuestos');
};
</script>

<template>
    <AppLayout title="Nueva Cotización">
        <Head title="Nueva Cotización" />

        <div class="mx-auto max-w-4xl space-y-6">
            <!-- Breadcrumbs / Top Back -->
            <div class="flex items-center justify-between">
                <Link
                    href="/presupuestos"
                    class="inline-flex items-center gap-2 text-sm font-medium text-[#757575] hover:text-[#221BE7] transition-colors"
                >
                    <AppIcon name="arrow-left" class-name="h-4 w-4" />
                    <span>Volver a Presupuestos</span>
                </Link>

                <span class="rounded-full bg-[#221BE7]/10 px-3 py-1 text-xs font-semibold text-[#221BE7]">
                    Cotización Rápida
                </span>
            </div>

            <!-- Header Card -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm">
                <h1 class="text-xl font-bold tracking-tight text-[#1A1A1A]">
                    Nueva Cotización / Presupuesto
                </h1>
                <p class="mt-1 text-sm text-[#757575]">
                    Arma presupuestos detallados con precios de cubiertas y mano de obra con opción de transferir directamente a taller cuando el cliente apruebe.
                </p>
            </div>

            <form @submit.prevent="submitForm" class="space-y-6">
                <!-- Section 1: Customer & Vehicle Selection -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm space-y-6">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between border-b border-[#E5E5E5] pb-3 gap-2">
                        <h2 class="text-base font-bold text-[#1A1A1A] flex items-center gap-2">
                            <AppIcon name="users" class-name="h-5 w-5 text-[#221BE7]" />
                            <span>1. Cliente y Vehículo Solicitante</span>
                        </h2>

                        <!-- Mode Toggle: Registered vs Prospect -->
                        <div class="flex items-center rounded-lg border border-[#E5E5E5] p-0.5 bg-[#F5F5F5] text-xs font-semibold">
                            <button
                                type="button"
                                class="px-3 py-1.5 rounded-md transition-all cursor-pointer"
                                :class="!isProspectClient ? 'bg-[#221BE7] text-white shadow-sm' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                @click="isProspectClient = false"
                            >
                                Cliente Registrado
                            </button>
                            <button
                                type="button"
                                class="px-3 py-1.5 rounded-md transition-all cursor-pointer"
                                :class="isProspectClient ? 'bg-[#221BE7] text-white shadow-sm' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                @click="isProspectClient = true; form.cliente_id = '';"
                            >
                                Prospecto / Ocasional
                            </button>
                        </div>
                    </div>

                    <!-- Case A: Registered Client -->
                    <div v-if="!isProspectClient" class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Seleccionar Cliente <span class="text-red-500">*</span>
                            </label>
                            <select
                                v-model="form.cliente_id"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                :class="{ 'border-red-500': form.errors.cliente_id }"
                            >
                                <option value="">-- Seleccionar Cliente de la Cartera --</option>
                                <option v-for="c in clientes" :key="c.id" :value="c.id">
                                    {{ c.nombre_razon_social }} (RUC: {{ c.ruc_ci || 'S/D' }})
                                </option>
                            </select>
                            <p v-if="form.errors.cliente_id" class="mt-1 text-xs text-red-600">
                                {{ form.errors.cliente_id }}
                            </p>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Vehículo Asociado <span class="text-xs font-normal text-[#757575] normal-case">(Opcional)</span>
                            </label>
                            <select
                                v-model="form.vehiculo_id"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            >
                                <option value="">-- Seleccionar Vehículo (o dejar en blanco) --</option>
                                <option v-for="v in filteredVehiculos" :key="v.id" :value="v.id">
                                    {{ v.patente }} — {{ v.modelo }} ({{ v.cliente?.nombre_razon_social || 'S/D' }})
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Case B: Prospect / Walk-in Client -->
                    <div v-else class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    Nombre o Razón Social
                                </label>
                                <input
                                    v-model="form.nombre_cliente"
                                    type="text"
                                    placeholder="Ej: Carlos Benítez"
                                    class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    Teléfono / WhatsApp
                                </label>
                                <input
                                    v-model="form.telefono_cliente"
                                    type="text"
                                    placeholder="Ej: (0981) 123-456"
                                    class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    Email de Contacto
                                </label>
                                <input
                                    v-model="form.email_cliente"
                                    type="email"
                                    placeholder="cliente@ejemplo.com"
                                    class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Información del Vehículo a Cotizar
                            </label>
                            <input
                                v-model="form.vehiculo_info"
                                type="text"
                                placeholder="Ej: Toyota Hilux 2019 blanca - Cubiertas 265/65R17"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>
                    </div>

                    <!-- Commercial Conditions (Advisor & Validity) -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-4 border-t border-[#E5E5E5]">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Asesor / Vendedor
                            </label>
                            <select
                                v-model="form.vendedor_id"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            >
                                <option value="">-- Sin Asesor Específico --</option>
                                <option v-for="vend in vendedores" :key="vend.id" :value="vend.id">
                                    {{ vend.nombre_completo }} ({{ vend.cargo }})
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Fecha de Emisión
                            </label>
                            <input
                                v-model="form.fecha_emision"
                                type="date"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Validez de la Oferta (Días)
                            </label>
                            <div class="mt-1.5 flex items-center gap-2">
                                <input
                                    v-model.number="form.dias_validez"
                                    type="number"
                                    min="1"
                                    max="180"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                                <span class="text-xs font-semibold text-[#757575] shrink-0">días</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section 2: Items & Pricing -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between border-b border-[#E5E5E5] pb-3 gap-1">
                        <div class="flex items-center gap-2">
                            <AppIcon name="package" class-name="h-5 w-5 text-[#221BE7]" />
                            <h2 class="text-base font-bold text-[#1A1A1A]">
                                2. Carga de Ítems Cotizados (Productos y Mano de Obra)
                            </h2>
                        </div>
                        <span class="text-xs text-[#757575]">
                            Mínimo 1 ítem requerido
                        </span>
                    </div>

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
                                    <option value="producto">Producto / Cubierta</option>
                                </select>
                            </div>

                            <div class="sm:col-span-4">
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[#757575] mb-1">
                                    {{ newItemTipo === 'servicio' ? 'Servicio / Mano de Obra' : 'Cubierta / Repuesto' }}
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
                                    <option value="">-- Seleccionar Cubierta o Pieza --</option>
                                    <option v-for="p in productos" :key="p.id" :value="p.id">
                                        {{ p.nombre }} [Stock: {{ p.stock_actual }}] ({{ formatGs(p.precio_venta_sugerido) }})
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
                                    step="1"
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

                    <!-- Items List Table -->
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
                                <tr v-for="(item, idx) in form.items" :key="idx" class="hover:bg-[#F5F5F5]/50">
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

                                <tr v-if="form.items.length === 0">
                                    <td colspan="6" class="py-6 text-center text-[#757575]">
                                        No has agregado ningún ítem a la cotización aún.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-if="form.errors.items" class="text-xs text-red-600">
                        {{ form.errors.items }}
                    </p>

                    <!-- Financial Summary Breakdown -->
                    <div class="flex flex-col sm:flex-row justify-between items-start border-t border-[#E5E5E5] pt-4 gap-6 text-xs">
                        <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-[11px] space-y-1 min-w-[240px]">
                            <div class="font-bold text-[#1A1A1A] uppercase tracking-wider mb-1">
                                Liquidación Impositiva
                            </div>
                            <div class="flex justify-between">
                                <span class="text-[#757575]">Gravadas 10%:</span>
                                <span class="font-mono">{{ formatGs(totals.gravado10) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-[#757575]">IVA 10%:</span>
                                <span class="font-mono font-semibold">{{ formatGs(totals.iva10) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-[#757575]">Gravadas 5%:</span>
                                <span class="font-mono">{{ formatGs(totals.gravado5) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-[#757575]">Exentas:</span>
                                <span class="font-mono">{{ formatGs(totals.exento) }}</span>
                            </div>
                        </div>

                        <div class="space-y-1.5 text-right sm:min-w-[240px]">
                            <div class="flex justify-between text-sm">
                                <span class="text-[#757575]">Subtotal Bruto:</span>
                                <span class="font-mono font-medium">{{ formatGs(totals.subtotalBruto) }}</span>
                            </div>
                            <div class="flex justify-between items-center border-t-2 border-[#1A1A1A] pt-2 text-base font-black">
                                <span>TOTAL PRESUPUESTO:</span>
                                <span class="text-lg font-mono text-[#221BE7]">{{ formatGs(totals.totalGeneral) }}</span>
                            </div>
                            <p class="text-[11px] text-[#757575]">
                                Montos expresados en Guaraníes (PYG) con IVA incluido.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Section 3: Commercial Notes -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm space-y-4">
                    <h2 class="text-base font-bold text-[#1A1A1A] flex items-center gap-2 border-b border-[#E5E5E5] pb-3">
                        <AppIcon name="file-text" class-name="h-5 w-5 text-[#221BE7]" />
                        <span>3. Observaciones y Condiciones de la Cotización</span>
                    </h2>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Términos y Leyendas del Documento
                        </label>
                        <textarea
                            v-model="form.observaciones"
                            rows="2"
                            placeholder="Tiempos de entrega, formas de pago aceptadas (Transferencia, Tarjeta, Contado)..."
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        ></textarea>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="flex items-center justify-end gap-3">
                    <Link
                        href="/presupuestos"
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
                        <span>{{ form.processing ? 'Generando Cotización...' : 'Emitir Presupuesto' }}</span>
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
