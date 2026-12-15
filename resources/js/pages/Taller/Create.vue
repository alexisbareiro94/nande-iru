<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import QuickClientVehicleModal from '../../components/taller/QuickClientVehicleModal.vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { CatalogoServicio, Cliente, Empleado, Marca, Producto, Vehiculo } from '../../types';

const props = defineProps<{
    clientes: Cliente[];
    mecanicos?: Cliente[];
    vehiculos: Vehiculo[];
    marcas?: Marca[];
    tecnicos: Empleado[];
    productos: Producto[];
    servicios: CatalogoServicio[];
    preselectedVehiculoId?: number | null;
    preselectedClienteId?: number | null;
}>();

// Local reactive arrays to allow inline additions without full page reload
const localClientes = ref<Cliente[]>([...props.clientes]);
const localVehiculos = ref<Vehiculo[]>([...props.vehiculos]);

watch(
    () => props.clientes,
    (newClientes) => {
        localClientes.value = [...newClientes];
    },
    { deep: true }
);

watch(
    () => props.vehiculos,
    (newVehiculos) => {
        localVehiculos.value = [...newVehiculos];
    },
    { deep: true }
);

interface ItemDraft {
    tipo_item: 'producto' | 'servicio';
    producto_id: number | null;
    catalogo_servicio_id: number | null;
    tecnico_ejecutor_id: number | null;
    cantidad: number;
    precio_unitario_con_iva: number;
    descuento_monto: number;
}

const initialVehiculo = props.preselectedVehiculoId
    ? props.vehiculos.find(v => v.id === props.preselectedVehiculoId)
    : null;

const initialClienteId = initialVehiculo
    ? String(initialVehiculo.cliente_id)
    : (props.preselectedClienteId ? String(props.preselectedClienteId) : '');

const form = useForm({
    cliente_id: initialClienteId,
    vehiculo_id: props.preselectedVehiculoId ? String(props.preselectedVehiculoId) : '',
    tecnico_principal_id: '',
    kilometraje_ingreso: initialVehiculo?.kilometraje_actual ? String(initialVehiculo.kilometraje_actual) : '',
    diagnostico_ingreso: '',
    observaciones: '',
    checklist_recepcion: null as Record<string, any> | null,
    items: [] as ItemDraft[],
});

// Quick Register Modal State
const isQuickRegisterModalOpen = ref(false);
const quickRegisterSuccessMessage = ref('');

const openQuickRegisterModal = () => {
    isQuickRegisterModalOpen.value = true;
};

const handleQuickRegisterCreated = (data: { cliente: Cliente; vehiculo: Vehiculo }) => {
    // Upsert client in local array
    const existingClientIndex = localClientes.value.findIndex(c => c.id === data.cliente.id);
    if (existingClientIndex === -1) {
        localClientes.value.unshift(data.cliente);
    } else {
        localClientes.value[existingClientIndex] = data.cliente;
    }

    // Upsert vehicle in local array
    const existingVehiculoIndex = localVehiculos.value.findIndex(v => v.id === data.vehiculo.id);
    if (existingVehiculoIndex === -1) {
        localVehiculos.value.unshift(data.vehiculo);
    } else {
        localVehiculos.value[existingVehiculoIndex] = data.vehiculo;
    }

    // Auto-select newly created/linked client and vehicle
    form.cliente_id = String(data.cliente.id);
    form.vehiculo_id = String(data.vehiculo.id);

    if (data.vehiculo.kilometraje_actual !== null && data.vehiculo.kilometraje_actual !== undefined) {
        form.kilometraje_ingreso = String(data.vehiculo.kilometraje_actual);
    }

    quickRegisterSuccessMessage.value = `¡Vehículo ${data.vehiculo.patente} (${data.vehiculo.modelo}) y cliente ${data.cliente.nombre_razon_social} registrados y seleccionados con éxito!`;
    setTimeout(() => {
        quickRegisterSuccessMessage.value = '';
    }, 6000);
};

// Filter vehicles by selected client, or show all
const filteredVehiculos = computed(() => {
    if (!form.cliente_id) {
        return localVehiculos.value;
    }
    return localVehiculos.value.filter(v => String(v.cliente_id) === String(form.cliente_id));
});

const selectedVehiculo = computed(() => {
    if (!form.vehiculo_id) return null;
    return localVehiculos.value.find(v => String(v.id) === String(form.vehiculo_id)) || null;
});

const selectedCliente = computed(() => {
    if (!form.cliente_id) return null;
    return localClientes.value.find(c => String(c.id) === String(form.cliente_id)) || null;
});

// When vehicle changes, auto-select client and prefill mileage
watch(() => form.vehiculo_id, (newVehiculoId) => {
    if (!newVehiculoId) return;
    const vehiculo = localVehiculos.value.find(v => String(v.id) === String(newVehiculoId));
    if (vehiculo) {
        if (!form.cliente_id || String(form.cliente_id) !== String(vehiculo.cliente_id)) {
            form.cliente_id = String(vehiculo.cliente_id);
        }
        if (vehiculo.kilometraje_actual !== null && vehiculo.kilometraje_actual !== undefined) {
            form.kilometraje_ingreso = String(vehiculo.kilometraje_actual);
        }
    }
});

// Quick diagnosis presets
const quickDiagnosticos = [
    'Alineación 3D y Balanceo Computarizado',
    'Cambio y montaje de 2 cubiertas delanteras',
    'Rotación de neumáticos y calibración con nitrógeno',
    'Revisión por vibración al frenar o a 80-100 km/h',
    'Pérdida de presión / Posible pinchadura o válvula',
    'Trabajo completo de tren delantero enviado por mecánico',
];

const fuelLevels = [
    { value: 'vacio', label: 'Vacío' },
    { value: 'reserva', label: 'Reserva' },
    { value: '1/4', label: '1/4' },
    { value: '1/2', label: '1/2' },
    { value: '3/4', label: '3/4' },
    { value: 'lleno', label: 'Lleno' },
];

// Reception Checklist (Optional & Collapsible)
const isChecklistOpen = ref(false);

const defaultChecklist = () => ({
    nivel_combustible: '1/2',
    rueda_auxilio: true,
    llave_cruz: true,
    gato_hidraulico: true,
    tuerca_seguridad: false,
    documentos_vehiculo: true,
    antena: true,
    taza_rueda: true,
    luces_funcionando: true,
    rayones_abolladuras: '',
    observaciones_recepcion: '',
});

const toggleChecklist = () => {
    isChecklistOpen.value = !isChecklistOpen.value;
    if (isChecklistOpen.value) {
        if (!form.checklist_recepcion) {
            form.checklist_recepcion = defaultChecklist();
        }
    } else {
        form.checklist_recepcion = null;
    }
};

const clearChecklist = () => {
    form.checklist_recepcion = null;
    isChecklistOpen.value = false;
};

const applyPreset = (preset: string) => {
    if (form.diagnostico_ingreso) {
        form.diagnostico_ingreso += `\n${preset}`;
    } else {
        form.diagnostico_ingreso = preset;
    }
};

// Item draft management
const newItemTipo = ref<'servicio' | 'producto'>('servicio');
const newItemId = ref('');
const newItemQty = ref(1);

const selectedItemPreview = computed(() => {
    if (!newItemId.value) return null;
    if (newItemTipo.value === 'servicio') {
        const serv = props.servicios.find(s => String(s.id) === String(newItemId.value));
        return serv ? { nombre: serv.nombre, precio: Number(serv.precio_base), tipo: 'servicio' as const } : null;
    }
    const prod = props.productos.find(p => String(p.id) === String(newItemId.value));
    return prod ? { nombre: `${prod.nombre} (${prod.medida_cubierta || 'Art.'})`, precio: Number(prod.precio_venta_sugerido), tipo: 'producto' as const } : null;
});

const totalDraft = computed(() => {
    return form.items.reduce((acc, it) => acc + (it.cantidad * it.precio_unitario_con_iva), 0);
});

const addItemDraft = () => {
    if (!newItemId.value) return;

    if (newItemTipo.value === 'servicio') {
        const serv = props.servicios.find(s => String(s.id) === String(newItemId.value));
        if (!serv) return;
        const newItem: ItemDraft = {
            tipo_item: 'servicio',
            producto_id: null,
            catalogo_servicio_id: serv.id,
            tecnico_ejecutor_id: form.tecnico_principal_id ? Number(form.tecnico_principal_id) : null,
            cantidad: Number(newItemQty.value) > 0 ? Number(newItemQty.value) : 1,
            precio_unitario_con_iva: Number(serv.precio_base),
            descuento_monto: 0,
        };
        form.items = [...form.items, newItem];
    } else {
        const prod = props.productos.find(p => String(p.id) === String(newItemId.value));
        if (!prod) return;
        const newItem: ItemDraft = {
            tipo_item: 'producto',
            producto_id: prod.id,
            catalogo_servicio_id: null,
            tecnico_ejecutor_id: null,
            cantidad: Number(newItemQty.value) > 0 ? Number(newItemQty.value) : 1,
            precio_unitario_con_iva: Number(prod.precio_venta_sugerido),
            descuento_monto: 0,
        };
        form.items = [...form.items, newItem];
    }

    newItemId.value = '';
    newItemQty.value = 1;
};

const removeItemDraft = (index: number) => {
    form.items = form.items.filter((_, i) => i !== index);
};

const getItemName = (item: ItemDraft) => {
    if (item.tipo_item === 'servicio') {
        const serv = props.servicios.find(s => s.id === item.catalogo_servicio_id);
        return serv ? serv.nombre : 'Servicio';
    }
    const prod = props.productos.find(p => p.id === item.producto_id);
    return prod ? `${prod.nombre} (${prod.medida_cubierta || 'Art.'})` : 'Producto';
};

const formatGs = (amount: number | string) => {
    return new Intl.NumberFormat('es-PY', {
        style: 'currency',
        currency: 'PYG',
        maximumFractionDigits: 0,
    }).format(Number(amount));
};

const submitForm = () => {
    // If the user selected an item in the selector but didn't click "+ Agregar", auto-add it before submitting
    if (newItemId.value) {
        addItemDraft();
    }
    if (!isChecklistOpen.value) {
        form.checklist_recepcion = null;
    }
    form.post('/taller');
};
</script>

<template>
    <AppLayout title="Nueva Recepción de Vehículo">
        <Head title="Nueva Recepción de Vehículo" />

        <div class="mx-auto max-w-4xl space-y-6">
            <!-- Breadcrumbs / Top Back -->
            <div class="flex items-center justify-between">
                <Link
                    href="/taller"
                    class="inline-flex items-center gap-2 text-sm font-medium text-[#757575] hover:text-[#221BE7] transition-colors"
                >
                    <AppIcon name="arrow-left" class-name="h-4 w-4" />
                    <span>Volver al listado de órdenes</span>
                </Link>

                <span class="rounded-full bg-[#221BE7]/10 px-3 py-1 text-xs font-semibold text-[#221BE7]">
                    Recepción de Pista
                </span>
            </div>

            <!-- Header Card -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm">
                <h1 class="text-xl font-bold tracking-tight text-[#1A1A1A]">
                    Recepción de Vehículo y Apertura de Orden
                </h1>
                <p class="mt-1 text-sm text-[#757575]">
                    Registra los datos de ingreso del rodado, kilometraje actual, técnico asignado y motivo del servicio.
                </p>
            </div>

            <!-- Form -->
            <form @submit.prevent="submitForm" class="space-y-6">
                <!-- Step 1: Vehicle & Customer Selection -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm space-y-6">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between border-b border-[#E5E5E5] pb-3 gap-2">
                        <h2 class="text-base font-bold text-[#1A1A1A] flex items-center gap-2">
                            <AppIcon name="car" class-name="h-5 w-5 text-[#221BE7]" />
                            <span>1. Datos del Vehículo y Propietario</span>
                        </h2>

                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[#221BE7]/10 px-3 py-1.5 text-xs font-bold text-[#221BE7] hover:bg-[#221BE7] hover:text-white transition-colors self-start sm:self-auto cursor-pointer"
                            @click="openQuickRegisterModal"
                        >
                            <AppIcon name="plus" class-name="h-3.5 w-3.5" />
                            <span>+ Alta Rápida Cliente y Vehículo</span>
                        </button>
                    </div>

                    <!-- Success Alert Banner if newly registered -->
                    <div
                        v-if="quickRegisterSuccessMessage"
                        class="flex items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-xs font-semibold text-emerald-800"
                    >
                        <div class="flex items-center gap-2">
                            <AppIcon name="check" class-name="h-4 w-4 shrink-0 text-emerald-600" />
                            <span>{{ quickRegisterSuccessMessage }}</span>
                        </div>
                        <button
                            type="button"
                            class="text-emerald-700 hover:text-emerald-900 cursor-pointer"
                            @click="quickRegisterSuccessMessage = ''"
                        >
                            <AppIcon name="x" class-name="h-3.5 w-3.5" />
                        </button>
                    </div>

                    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                        <!-- Vehicle Selection -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Vehículo / Chapa <span class="text-red-500">*</span>
                            </label>
                            <select
                                v-model="form.vehiculo_id"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                :class="{ 'border-red-500': form.errors.vehiculo_id }"
                            >
                                <option value="">-- Seleccionar Vehículo por Chapa o Modelo --</option>
                                <option
                                    v-for="v in filteredVehiculos"
                                    :key="v.id"
                                    :value="v.id"
                                >
                                    {{ v.patente }} — {{ v.modelo }} ({{ v.cliente?.nombre_razon_social || 'S/D' }})
                                </option>
                            </select>
                            <p v-if="form.errors.vehiculo_id" class="mt-1 text-xs text-red-600">
                                {{ form.errors.vehiculo_id }}
                            </p>
                            <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                                <button
                                    type="button"
                                    class="text-[#221BE7] hover:underline inline-flex items-center gap-1 font-semibold cursor-pointer"
                                    @click="openQuickRegisterModal"
                                >
                                    <AppIcon name="plus" class-name="h-3 w-3" />
                                    <span>¿Vehículo o cliente nuevo? Registrar en 1 paso</span>
                                </button>
                                <Link
                                    href="/vehiculos"
                                    class="text-[11px] text-[#757575] hover:text-[#1A1A1A] hover:underline"
                                    target="_blank"
                                >
                                    Ver catálogo general
                                </Link>
                            </div>
                        </div>

                        <!-- Customer Selection -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Cliente Titular <span class="text-xs font-normal text-[#757575] normal-case">(Opcional)</span>
                            </label>
                            <select
                                v-model="form.cliente_id"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                :class="{ 'border-red-500': form.errors.cliente_id }"
                            >
                                <option value="">-- Seleccionar Cliente --</option>
                                <option
                                    v-for="c in localClientes"
                                    :key="c.id"
                                    :value="c.id"
                                >
                                    {{ c.nombre_razon_social }} (RUC: {{ c.ruc_ci || 'S/D' }})
                                </option>
                            </select>
                            <p v-if="form.errors.cliente_id" class="mt-1 text-xs text-red-600">
                                {{ form.errors.cliente_id }}
                            </p>
                        </div>
                    </div>

                    <!-- Selected Vehicle Specs Banner -->
                    <div
                        v-if="selectedVehiculo"
                        class="rounded-xl border border-[#221BE7]/20 bg-[#221BE7]/5 p-4 text-xs space-y-2 text-[#1A1A1A]"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#221BE7]/10 pb-2">
                            <div class="flex items-center gap-2">
                                <span class="bg-black text-white px-2 py-0.5 rounded font-mono font-bold text-xs uppercase">
                                    {{ selectedVehiculo.patente }}
                                </span>
                                <span class="font-bold text-sm">{{ selectedVehiculo.modelo }}</span>
                                <span v-if="selectedVehiculo.marca?.nombre" class="text-[#757575]">
                                    ({{ selectedVehiculo.marca.nombre }})
                                </span>
                            </div>
                            <span v-if="selectedVehiculo.color" class="text-[#757575]">
                                Color: {{ selectedVehiculo.color }}
                            </span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <div>
                                <span class="text-[#757575]">Cubierta habitual:</span>
                                <p class="font-semibold text-[#221BE7]">
                                    {{ selectedVehiculo.medida_cubierta_habitual || 'No especificada' }}
                                </p>
                            </div>
                            <div>
                                <span class="text-[#757575]">Último kilometraje registrado:</span>
                                <p class="font-semibold">
                                    {{ selectedVehiculo.kilometraje_actual ? `${selectedVehiculo.kilometraje_actual.toLocaleString()} Km` : 'S/D' }}
                                </p>
                            </div>
                            <div>
                                <span class="text-[#757575]">Mecánico / Taller que trajo:</span>
                                <p class="font-semibold text-neutral-800">
                                    {{ selectedVehiculo.mecanico_nombre || selectedVehiculo.mecanico?.nombre_razon_social || 'Ninguno' }}
                                </p>
                            </div>
                        </div>

                        <div v-if="selectedCliente?.permite_cuenta_corriente" class="pt-1">
                            <span class="inline-flex items-center gap-1 rounded bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">
                                <AppIcon name="check" class-name="h-3 w-3" />
                                Cliente con Cuenta Corriente Habilitada
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Step 2: Workshop & Technical Assignment -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm space-y-6">
                    <h2 class="text-base font-bold text-[#1A1A1A] flex items-center gap-2 border-b border-[#E5E5E5] pb-3">
                        <AppIcon name="wrench" class-name="h-5 w-5 text-[#221BE7]" />
                        <span>2. Asignación Técnica e Ingreso a Pista</span>
                    </h2>

                    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                        <!-- Entry Mileage -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Kilometraje de Ingreso (Odómetro) <span class="text-xs font-normal text-[#757575] normal-case">(Opcional)</span>
                            </label>
                            <input
                                v-model="form.kilometraje_ingreso"
                                type="number"
                                min="0"
                                placeholder="Ej: 125400"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                :class="{ 'border-red-500': form.errors.kilometraje_ingreso }"
                            />
                            <p v-if="form.errors.kilometraje_ingreso" class="mt-1 text-xs text-red-600">
                                {{ form.errors.kilometraje_ingreso }}
                            </p>
                        </div>

                        <!-- Assigned Technician -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Técnico Principal Asignado
                            </label>
                            <select
                                v-model="form.tecnico_principal_id"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                :class="{ 'border-red-500': form.errors.tecnico_principal_id }"
                            >
                                <option value="">-- Sin asignar (se define en pista) --</option>
                                <option
                                    v-for="t in tecnicos"
                                    :key="t.id"
                                    :value="t.id"
                                >
                                    {{ t.nombre_completo }} — {{ t.cargo }}
                                </option>
                            </select>
                            <p v-if="form.errors.tecnico_principal_id" class="mt-1 text-xs text-red-600">
                                {{ form.errors.tecnico_principal_id }}
                            </p>
                        </div>
                    </div>

                    <!-- Diagnosis / Work requested -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Diagnóstico Preliminar / Solicitud del Cliente
                        </label>

                        <!-- Quick presets chips -->
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <button
                                v-for="(preset, i) in quickDiagnosticos"
                                :key="i"
                                type="button"
                                class="rounded-lg border border-[#E5E5E5] bg-[#F5F5F5] px-2.5 py-1 text-xs font-medium text-[#1A1A1A] hover:border-[#221BE7] hover:bg-[#221BE7]/5 hover:text-[#221BE7] transition-colors"
                                @click="applyPreset(preset)"
                            >
                                + {{ preset }}
                            </button>
                        </div>

                        <textarea
                            v-model="form.diagnostico_ingreso"
                            rows="3"
                            placeholder="Describa el problema manifestado, ruidos, desgastes o trabajos solicitados..."
                            class="mt-2.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            :class="{ 'border-red-500': form.errors.diagnostico_ingreso }"
                        ></textarea>
                        <p v-if="form.errors.diagnostico_ingreso" class="mt-1 text-xs text-red-600">
                            {{ form.errors.diagnostico_ingreso }}
                        </p>
                    </div>

                    <!-- General Observations -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Observaciones Técnicas Generales
                        </label>
                        <input
                            v-model="form.observaciones"
                            type="text"
                            placeholder="Ej: Cliente solicita revisar antes de las 17:00 hs, alineación con volante centrado..."
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>
                </div>

                <!-- Step 3: Reception Checklist & Initial Inspection (Collapsible & Optional) -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white shadow-sm overflow-hidden transition-all">
                    <!-- Collapsible Header Button -->
                    <button
                        type="button"
                        class="w-full p-6 text-left flex items-center justify-between hover:bg-[#F5F5F5]/60 transition-colors cursor-pointer"
                        @click="toggleChecklist"
                    >
                        <div class="flex items-center gap-3">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#221BE7]/10 text-[#221BE7]">
                                <AppIcon name="clipboard-check" class-name="h-5 w-5" />
                            </div>
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="text-base font-bold text-[#1A1A1A]">
                                        3. Checklist de Recepción e Inspección Inicial
                                    </h2>
                                    <span
                                        class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold transition-colors"
                                        :class="isChecklistOpen && form.checklist_recepcion ? 'bg-emerald-100 text-emerald-800' : 'bg-[#F5F5F5] text-[#757575] border border-[#E5E5E5]'"
                                    >
                                        {{ isChecklistOpen && form.checklist_recepcion ? 'Registrado / Activo' : 'Opcional (Desactivado)' }}
                                    </span>
                                </div>
                                <p class="text-xs text-[#757575] mt-0.5">
                                    Auxilio, herramientas, nivel de combustible y estado exterior. Por defecto no se registra (queda en blanco).
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 text-[#757575] shrink-0">
                            <span class="text-xs font-semibold hidden sm:inline" :class="isChecklistOpen ? 'text-[#757575]' : 'text-[#221BE7]'">
                                {{ isChecklistOpen ? 'Ocultar y descartar' : '+ Desplegar checklist' }}
                            </span>
                            <div class="flex h-8 w-8 items-center justify-center rounded-lg border border-[#E5E5E5] bg-white">
                                <AppIcon
                                    name="chevron-down"
                                    class-name="h-4 w-4 text-[#1A1A1A] transition-transform duration-200"
                                    :class="{ 'rotate-180': isChecklistOpen }"
                                />
                            </div>
                        </div>
                    </button>

                    <!-- Collapsible Content -->
                    <div
                        v-if="isChecklistOpen && form.checklist_recepcion"
                        class="border-t border-[#E5E5E5] p-6 space-y-6 bg-white animate-in fade-in duration-200"
                    >
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 rounded-xl bg-[#F5F5F5] p-3 text-xs border border-[#E5E5E5]">
                            <span class="text-[#757575]">
                                Complete los puntos de inspección para certificar la conformidad del vehículo en el comprobante impreso.
                            </span>
                            <button
                                type="button"
                                @click="clearChecklist"
                                class="inline-flex items-center gap-1 font-semibold text-red-600 hover:text-red-700 transition-colors cursor-pointer self-start sm:self-auto"
                            >
                                <AppIcon name="x" class-name="h-3.5 w-3.5" />
                                <span>Omitir checklist (dejar en blanco)</span>
                            </button>
                        </div>

                        <!-- Fuel Level Selector -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A] mb-2">
                                Nivel de Combustible al Ingreso
                            </label>
                            <div class="grid grid-cols-3 sm:grid-cols-6 gap-2">
                                <button
                                    v-for="fl in fuelLevels"
                                    :key="fl.value"
                                    type="button"
                                    class="flex flex-col items-center justify-center p-2.5 rounded-xl border text-xs font-bold transition-all cursor-pointer"
                                    :class="form.checklist_recepcion.nivel_combustible === fl.value
                                        ? 'bg-[#221BE7] text-white border-[#221BE7] shadow-sm'
                                        : 'bg-[#F5F5F5] text-[#1A1A1A] border-[#E5E5E5] hover:border-[#221BE7]/40'"
                                    @click="form.checklist_recepcion.nivel_combustible = fl.value"
                                >
                                    <span class="text-sm font-mono">{{ fl.label }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Items / Equipment Present in Vehicle -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A] mb-2.5">
                                Inventario y Elementos Presentes en el Vehículo
                            </label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3 text-xs">
                                <!-- Rueda de auxilio -->
                                <label
                                    class="flex items-center gap-2.5 rounded-xl border p-3 cursor-pointer transition-colors"
                                    :class="form.checklist_recepcion.rueda_auxilio ? 'border-[#221BE7] bg-[#221BE7]/5 font-semibold text-[#1A1A1A]' : 'border-[#E5E5E5] bg-[#F5F5F5] text-[#757575]'"
                                >
                                    <input
                                        v-model="form.checklist_recepcion.rueda_auxilio"
                                        type="checkbox"
                                        class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                    />
                                    <span>Rueda de auxilio</span>
                                </label>

                                <!-- Llave cruz -->
                                <label
                                    class="flex items-center gap-2.5 rounded-xl border p-3 cursor-pointer transition-colors"
                                    :class="form.checklist_recepcion.llave_cruz ? 'border-[#221BE7] bg-[#221BE7]/5 font-semibold text-[#1A1A1A]' : 'border-[#E5E5E5] bg-[#F5F5F5] text-[#757575]'"
                                >
                                    <input
                                        v-model="form.checklist_recepcion.llave_cruz"
                                        type="checkbox"
                                        class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                    />
                                    <span>Llave cruz</span>
                                </label>

                                <!-- Gato hidraulico -->
                                <label
                                    class="flex items-center gap-2.5 rounded-xl border p-3 cursor-pointer transition-colors"
                                    :class="form.checklist_recepcion.gato_hidraulico ? 'border-[#221BE7] bg-[#221BE7]/5 font-semibold text-[#1A1A1A]' : 'border-[#E5E5E5] bg-[#F5F5F5] text-[#757575]'"
                                >
                                    <input
                                        v-model="form.checklist_recepcion.gato_hidraulico"
                                        type="checkbox"
                                        class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                    />
                                    <span>Gato hidráulico</span>
                                </label>

                                <!-- Tuerca de seguridad -->
                                <label
                                    class="flex items-center gap-2.5 rounded-xl border p-3 cursor-pointer transition-colors"
                                    :class="form.checklist_recepcion.tuerca_seguridad ? 'border-[#221BE7] bg-[#221BE7]/5 font-semibold text-[#1A1A1A]' : 'border-[#E5E5E5] bg-[#F5F5F5] text-[#757575]'"
                                >
                                    <input
                                        v-model="form.checklist_recepcion.tuerca_seguridad"
                                        type="checkbox"
                                        class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                    />
                                    <span>Tuerca de seguridad</span>
                                </label>

                                <!-- Documentos -->
                                <label
                                    class="flex items-center gap-2.5 rounded-xl border p-3 cursor-pointer transition-colors"
                                    :class="form.checklist_recepcion.documentos_vehiculo ? 'border-[#221BE7] bg-[#221BE7]/5 font-semibold text-[#1A1A1A]' : 'border-[#E5E5E5] bg-[#F5F5F5] text-[#757575]'"
                                >
                                    <input
                                        v-model="form.checklist_recepcion.documentos_vehiculo"
                                        type="checkbox"
                                        class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                    />
                                    <span>Documentos / Cédula</span>
                                </label>

                                <!-- Antena -->
                                <label
                                    class="flex items-center gap-2.5 rounded-xl border p-3 cursor-pointer transition-colors"
                                    :class="form.checklist_recepcion.antena ? 'border-[#221BE7] bg-[#221BE7]/5 font-semibold text-[#1A1A1A]' : 'border-[#E5E5E5] bg-[#F5F5F5] text-[#757575]'"
                                >
                                    <input
                                        v-model="form.checklist_recepcion.antena"
                                        type="checkbox"
                                        class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                    />
                                    <span>Antena de radio</span>
                                </label>

                                <!-- Taza de rueda -->
                                <label
                                    class="flex items-center gap-2.5 rounded-xl border p-3 cursor-pointer transition-colors"
                                    :class="form.checklist_recepcion.taza_rueda ? 'border-[#221BE7] bg-[#221BE7]/5 font-semibold text-[#1A1A1A]' : 'border-[#E5E5E5] bg-[#F5F5F5] text-[#757575]'"
                                >
                                    <input
                                        v-model="form.checklist_recepcion.taza_rueda"
                                        type="checkbox"
                                        class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                    />
                                    <span>Tazas de rueda (4)</span>
                                </label>

                                <!-- Luces funcionando -->
                                <label
                                    class="flex items-center gap-2.5 rounded-xl border p-3 cursor-pointer transition-colors"
                                    :class="form.checklist_recepcion.luces_funcionando ? 'border-[#221BE7] bg-[#221BE7]/5 font-semibold text-[#1A1A1A]' : 'border-[#E5E5E5] bg-[#F5F5F5] text-[#757575]'"
                                >
                                    <input
                                        v-model="form.checklist_recepcion.luces_funcionando"
                                        type="checkbox"
                                        class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                    />
                                    <span>Luces / Señaleros OK</span>
                                </label>
                            </div>
                        </div>

                        <!-- Scratches, Dents & Bodywork -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    Rayones, Abolladuras o Daños Previos
                                </label>
                                <textarea
                                    v-model="form.checklist_recepcion.rayones_abolladuras"
                                    rows="2"
                                    placeholder="Indique rayones existentes en paragolpes, puertas o zócalos..."
                                    class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                ></textarea>
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                    Observaciones de Recepción
                                </label>
                                <textarea
                                    v-model="form.checklist_recepcion.observaciones_recepcion"
                                    rows="2"
                                    placeholder="Objetos de valor no dejados en el rodado, estado del tapizado, etc."
                                    class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                ></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 4: Optional Quick Items -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between border-b border-[#E5E5E5] pb-3 gap-1">
                        <div class="flex items-center gap-2">
                            <AppIcon name="package" class-name="h-5 w-5 text-[#221BE7]" />
                            <h2 class="text-base font-bold text-[#1A1A1A]">
                                4. Carga Inicial de Ítems (Opcional)
                            </h2>
                        </div>
                        <span class="text-xs text-[#757575]">
                            Puedes cargar ítems ahora o imputarlos más adelante en la terminal de taller
                        </span>
                    </div>

                    <!-- Item Selector Controls -->
                    <div class="space-y-3">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-12 items-end">
                            <div class="sm:col-span-3">
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[#757575] mb-1">
                                    Tipo
                                </label>
                                <select
                                    v-model="newItemTipo"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                    @change="newItemId = ''"
                                >
                                    <option value="servicio">Servicio (Mano de Obra)</option>
                                    <option value="producto">Producto / Cubierta</option>
                                </select>
                            </div>

                            <div class="sm:col-span-5">
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[#757575] mb-1">
                                    {{ newItemTipo === 'servicio' ? 'Servicio a Realizar' : 'Cubierta / Repuesto' }}
                                </label>
                                <select
                                    v-if="newItemTipo === 'servicio'"
                                    v-model="newItemId"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                >
                                    <option value="">-- Seleccionar Servicio --</option>
                                    <option
                                        v-for="s in servicios"
                                        :key="s.id"
                                        :value="s.id"
                                    >
                                        {{ s.nombre }} ({{ formatGs(s.precio_base) }})
                                    </option>
                                </select>

                                <select
                                    v-else
                                    v-model="newItemId"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                >
                                    <option value="">-- Seleccionar Cubierta / Producto --</option>
                                    <option
                                        v-for="p in productos"
                                        :key="p.id"
                                        :value="p.id"
                                    >
                                        {{ p.nombre }} [Stock: {{ p.stock_actual }}] — {{ formatGs(p.precio_venta_sugerido) }}
                                    </option>
                                </select>
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[#757575] mb-1 text-center">
                                    Cantidad
                                </label>
                                <input
                                    v-model.number="newItemQty"
                                    type="number"
                                    min="1"
                                    placeholder="Cant."
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7] text-center"
                                    @keydown.enter.prevent="addItemDraft"
                                />
                            </div>

                            <div class="sm:col-span-2">
                                <button
                                    type="button"
                                    class="w-full rounded-xl bg-neutral-900 px-4 py-2.5 text-sm font-bold text-white hover:bg-black transition-colors flex items-center justify-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed"
                                    :disabled="!newItemId"
                                    @click="addItemDraft"
                                >
                                    <AppIcon name="plus" class-name="h-4 w-4" />
                                    <span>Agregar</span>
                                </button>
                            </div>
                        </div>

                        <!-- Live selection alert / preview if an item is selected -->
                        <div
                            v-if="selectedItemPreview"
                            class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 rounded-xl border border-[#221BE7]/20 bg-[#221BE7]/5 p-3 text-xs"
                        >
                            <div class="flex items-center gap-2">
                                <span class="rounded bg-[#221BE7] px-2 py-0.5 text-[10px] font-bold uppercase text-white">
                                    {{ selectedItemPreview.tipo }}
                                </span>
                                <span class="font-bold text-[#1A1A1A]">{{ selectedItemPreview.nombre }}</span>
                                <span class="text-[#757575]">
                                    ({{ formatGs(selectedItemPreview.precio) }} c/u)
                                </span>
                            </div>

                            <div class="flex items-center gap-3 self-end sm:self-auto">
                                <span class="font-semibold text-[#757575]">
                                    Subtotal:
                                    <strong class="text-sm font-extrabold text-[#221BE7]">
                                        {{ formatGs(selectedItemPreview.precio * (newItemQty > 0 ? newItemQty : 1)) }}
                                    </strong>
                                </span>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg bg-[#221BE7] px-3 py-1.5 text-xs font-bold text-white shadow-sm hover:bg-[#1b15be] transition-colors"
                                    @click="addItemDraft"
                                >
                                    <AppIcon name="plus" class-name="h-3.5 w-3.5" />
                                    <span>Cargar a la lista</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- List of items added to draft -->
                    <div v-if="form.items.length > 0" class="overflow-hidden rounded-xl border border-[#E5E5E5]">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-[#F5F5F5] uppercase tracking-wider text-[#757575]">
                                <tr>
                                    <th class="px-4 py-2.5">Tipo</th>
                                    <th class="px-4 py-2.5">Descripción</th>
                                    <th class="px-4 py-2.5 text-center">Cant.</th>
                                    <th class="px-4 py-2.5 text-right">Precio Unit.</th>
                                    <th class="px-4 py-2.5 text-right">Subtotal</th>
                                    <th class="px-4 py-2.5 text-center">Quitar</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr v-for="(item, idx) in form.items" :key="idx" class="hover:bg-neutral-50/50">
                                    <td class="px-4 py-2.5 font-semibold">
                                        <span
                                            :class="[
                                                'rounded px-2 py-0.5 text-[10px] font-bold uppercase',
                                                item.tipo_item === 'servicio'
                                                    ? 'bg-blue-100 text-blue-800'
                                                    : 'bg-emerald-100 text-emerald-800',
                                            ]"
                                        >
                                            {{ item.tipo_item }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-2.5 font-medium text-[#1A1A1A]">
                                        {{ getItemName(item) }}
                                    </td>
                                    <td class="px-4 py-2.5 text-center font-bold">
                                        {{ item.cantidad }}
                                    </td>
                                    <td class="px-4 py-2.5 text-right text-[#757575]">
                                        {{ formatGs(item.precio_unitario_con_iva) }}
                                    </td>
                                    <td class="px-4 py-2.5 text-right font-bold text-[#1A1A1A]">
                                        {{ formatGs(item.cantidad * item.precio_unitario_con_iva) }}
                                    </td>
                                    <td class="px-4 py-2.5 text-center">
                                        <button
                                            type="button"
                                            class="rounded p-1 text-red-500 hover:bg-red-50 hover:text-red-700 transition-colors"
                                            title="Quitar de la lista"
                                            @click="removeItemDraft(idx)"
                                        >
                                            <AppIcon name="trash" class-name="h-4 w-4" />
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot class="border-t border-[#E5E5E5] bg-[#F5F5F5] font-bold">
                                <tr>
                                    <td colspan="4" class="px-4 py-2.5 text-right uppercase text-[11px] tracking-wider text-[#757575]">
                                        Total Inicial Estimado:
                                    </td>
                                    <td class="px-4 py-2.5 text-right text-sm text-[#221BE7]">
                                        {{ formatGs(totalDraft) }}
                                    </td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <!-- Submit Action Buttons -->
                <div class="flex items-center justify-end gap-3 pt-4">
                    <Link
                        href="/taller"
                        class="rounded-xl border border-[#E5E5E5] bg-white px-5 py-2.5 text-sm font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                    >
                        Cancelar
                    </Link>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-[#1b15be] focus:outline-none focus:ring-2 focus:ring-[#221BE7] focus:ring-offset-2 disabled:opacity-50 transition-colors"
                    >
                        <AppIcon name="check" class-name="h-4 w-4" />
                        <span>
                            {{ form.processing ? 'Creando Orden...' : (totalDraft > 0 ? `Crear Orden (${formatGs(totalDraft)}) y Abrir Terminal` : 'Crear Orden y Abrir Terminal de Taller') }}
                        </span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Quick Register Modal for Client & Vehicle -->
        <QuickClientVehicleModal
            :show="isQuickRegisterModalOpen"
            :clientes="localClientes"
            :mecanicos="mecanicos"
            :marcas="marcas"
            :initial-cliente-id="form.cliente_id"
            @close="isQuickRegisterModalOpen = false"
            @created="handleQuickRegisterCreated"
        />
    </AppLayout>
</template>
