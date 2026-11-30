<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { usePermissions } from '../../composables/usePermissions';
import type { Empleado, Presupuesto, Vehiculo } from '../../types';

const props = defineProps<{
    presupuesto: Presupuesto;
    vehiculos: Vehiculo[];
    tecnicos: Empleado[];
}>();

const { canCreateWorkOrder } = usePermissions();

const formatGs = (amount: number | string | null | undefined) => {
    return new Intl.NumberFormat('es-PY', {
        style: 'currency',
        currency: 'PYG',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));
};

const formatDate = (dateStr: string | null | undefined) => {
    if (!dateStr) return '-';
    return new Date(dateStr).toLocaleDateString('es-PY', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    });
};

const formatDateTime = (isoStr: string | null | undefined) => {
    if (!isoStr) return '-';
    return new Date(isoStr).toLocaleDateString('es-PY', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

// Expiration and validity calculations
const isExpired = computed(() => {
    if (props.presupuesto.estado === 'convertido') return false;
    const today = new Date().toISOString().split('T')[0];
    return props.presupuesto.fecha_vencimiento < today;
});

const statusBadge = computed(() => {
    switch (props.presupuesto.estado) {
        case 'emitido':
            return {
                label: 'Emitido / Pendiente',
                classes: 'bg-[#221BE7]/10 text-[#221BE7] border border-[#221BE7]/30',
            };
        case 'aprobado':
            return {
                label: 'Aprobado por Cliente',
                classes: 'bg-emerald-100 text-emerald-800 border border-emerald-300 font-semibold',
            };
        case 'convertido':
            return {
                label: 'Convertido a Taller (OT)',
                classes: 'bg-blue-100 text-blue-800 border border-blue-300 font-bold',
            };
        case 'rechazado':
            return {
                label: 'Rechazado',
                classes: 'bg-red-100 text-red-700 border border-red-300',
            };
        case 'vencido':
            return {
                label: 'Vencido',
                classes: 'bg-neutral-100 text-neutral-600 border border-neutral-300',
            };
        default:
            return {
                label: props.presupuesto.estado,
                classes: 'bg-neutral-100 text-neutral-600 border border-neutral-200',
            };
    }
});

// Conversion to Workshop Order Modal & Form
const isConvertModalOpen = ref(false);
const convertForm = useForm({
    vehiculo_id: props.presupuesto.vehiculo_id ? String(props.presupuesto.vehiculo_id) : '',
    cliente_id: props.presupuesto.cliente_id ? String(props.presupuesto.cliente_id) : '',
    tecnico_principal_id: '',
    kilometraje_ingreso: '',
    diagnostico_ingreso: `Trabajos según Cotización #${props.presupuesto.numero_presupuesto}`,
    observaciones: props.presupuesto.observaciones || '',
    checklist_recepcion: {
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
    },
});

const openConvertModal = () => {
    isConvertModalOpen.value = true;
};

const submitConvert = () => {
    convertForm.post(`/presupuestos/${props.presupuesto.id}/convertir`, {
        onSuccess: () => {
            isConvertModalOpen.value = false;
        },
    });
};

const updateStatus = (newEstado: string) => {
    router.patch(`/presupuestos/${props.presupuesto.id}/estado`, {
        estado: newEstado,
    });
};

// WhatsApp Direct Share generator
const whatsappUrl = computed(() => {
    const phone = props.presupuesto.cliente?.telefono || props.presupuesto.telefono_cliente || '';
    const cleanPhone = phone.replace(/\D/g, '');
    const clientName = props.presupuesto.cliente?.nombre_razon_social || props.presupuesto.nombre_cliente || 'Estimado cliente';
    const vehicle = props.presupuesto.vehiculo?.modelo || props.presupuesto.vehiculo_info || 'su vehículo';

    const text = encodeURIComponent(
        `¡Hola ${clientName}! Le hacemos llegar su presupuesto #${props.presupuesto.numero_presupuesto} para ${vehicle} por un total de ${formatGs(props.presupuesto.total_general)}. Válido hasta el ${formatDate(props.presupuesto.fecha_vencimiento)}. Quedamos atentos para reservar su turno en el taller.`
    );

    return `https://wa.me/${cleanPhone.startsWith('595') ? cleanPhone : '595' + cleanPhone.replace(/^0/, '')}?text=${text}`;
});
</script>

<template>
    <AppLayout title="Detalle del Presupuesto">
        <Head :title="`Cotización #${presupuesto.numero_presupuesto}`" />

        <div class="mx-auto max-w-5xl space-y-6">
            <!-- Breadcrumbs / Top Controls -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <Link
                    href="/presupuestos"
                    class="inline-flex items-center gap-2 text-sm font-semibold text-[#757575] hover:text-[#221BE7] transition-colors"
                >
                    <AppIcon name="arrow-left" class-name="h-4 w-4" />
                    <span>Volver a Presupuestos</span>
                </Link>

                <div class="flex flex-wrap items-center gap-2">
                    <!-- Status Actions -->
                    <button
                        v-if="presupuesto.estado === 'emitido'"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100 transition-colors cursor-pointer"
                        @click="updateStatus('aprobado')"
                    >
                        <AppIcon name="check" class-name="h-3.5 w-3.5" />
                        <span>Aprobar Cotización</span>
                    </button>

                    <button
                        v-if="presupuesto.estado === 'emitido'"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-red-300 bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-100 transition-colors cursor-pointer"
                        @click="updateStatus('rechazado')"
                    >
                        <AppIcon name="x" class-name="h-3.5 w-3.5" />
                        <span>Rechazar</span>
                    </button>

                    <!-- WhatsApp share -->
                    <a
                        :href="whatsappUrl"
                        target="_blank"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-500 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-50 transition-colors"
                    >
                        <AppIcon name="message-circle" class-name="h-3.5 w-3.5 text-emerald-600" />
                        <span>WhatsApp</span>
                    </a>

                    <!-- Print Voucher -->
                    <Link
                        :href="`/presupuestos/${presupuesto.id}/imprimir`"
                        target="_blank"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs font-semibold text-[#1A1A1A] hover:border-[#221BE7] hover:text-[#221BE7] transition-colors shadow-sm"
                    >
                        <AppIcon name="printer" class-name="h-3.5 w-3.5" />
                        <span>Imprimir</span>
                    </Link>

                    <!-- Edit if not converted -->
                    <Link
                        v-if="presupuesto.estado !== 'convertido' && canCreateWorkOrder"
                        :href="`/presupuestos/${presupuesto.id}/editar`"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                    >
                        <AppIcon name="edit" class-name="h-3.5 w-3.5" />
                        <span>Editar</span>
                    </Link>

                    <!-- Star Conversion Button -->
                    <button
                        v-if="presupuesto.estado !== 'convertido' && canCreateWorkOrder"
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-[#1b15be] transition-colors cursor-pointer"
                        @click="openConvertModal"
                    >
                        <AppIcon name="wrench" class-name="h-4 w-4" />
                        <span>Convertir en Orden de Trabajo</span>
                    </button>
                </div>
            </div>

            <!-- Conversion Banner if already converted -->
            <div
                v-if="presupuesto.estado === 'convertido'"
                class="rounded-xl border border-blue-300 bg-blue-50 p-4 text-xs font-medium text-blue-900 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
            >
                <div class="flex items-center gap-2.5">
                    <AppIcon name="check-circle" class-name="h-5 w-5 text-blue-700 shrink-0" />
                    <div>
                        <p class="font-bold">Este presupuesto ya fue transferido al taller operativo.</p>
                        <p class="text-blue-700 mt-0.5">
                            Generado el {{ formatDateTime(presupuesto.converted_at) }}
                            <span v-if="presupuesto.converted_by_user">por {{ presupuesto.converted_by_user.name }}</span>.
                        </p>
                    </div>
                </div>

                <Link
                    v-if="presupuesto.orden_id"
                    :href="`/taller/${presupuesto.orden_id}`"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-3 py-1.5 text-xs font-bold text-white hover:bg-blue-800 transition-colors self-start sm:self-auto"
                >
                    <span>Ver Orden de Taller #{{ presupuesto.orden?.numero_orden || presupuesto.orden_id }}</span>
                    <AppIcon name="arrow-right" class-name="h-3.5 w-3.5" />
                </Link>
            </div>

            <!-- Expired Alert Banner -->
            <div
                v-else-if="isExpired"
                class="rounded-xl border border-amber-300 bg-amber-50 p-3.5 text-xs font-semibold text-amber-900 flex items-center gap-2"
            >
                <AppIcon name="alert-triangle" class-name="h-4 w-4 text-amber-700 shrink-0" />
                <span>Esta cotización superó su fecha límite de validez legal ({{ formatDate(presupuesto.fecha_vencimiento) }}). Puedes renovarla o editar los precios.</span>
            </div>

            <!-- Header Card -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm">
                <div class="flex flex-col sm:flex-row justify-between items-start gap-4 border-b border-[#E5E5E5] pb-5">
                    <div>
                        <div class="flex items-center gap-3">
                            <h1 class="text-2xl font-black font-mono text-[#221BE7]">
                                {{ presupuesto.numero_presupuesto }}
                            </h1>
                            <span :class="[statusBadge.classes, 'rounded-full px-2.5 py-0.5 text-xs']">
                                {{ statusBadge.label }}
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-[#757575]">
                            Cotización emitida el {{ formatDate(presupuesto.fecha_emision) }} • Validez legal de {{ presupuesto.dias_validez }} días
                        </p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-right min-w-[200px]">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">
                            Total Cotizado
                        </div>
                        <div class="text-xl font-black font-mono text-[#1A1A1A] mt-0.5">
                            {{ formatGs(presupuesto.total_general) }}
                        </div>
                    </div>
                </div>

                <!-- Customer and Vehicle Metadata Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 pt-5 text-xs">
                    <!-- Client -->
                    <div class="space-y-1.5">
                        <h2 class="text-[11px] font-bold uppercase tracking-wider text-[#757575] border-b border-[#E5E5E5] pb-1">
                            Datos del Cliente
                        </h2>
                        <div class="flex justify-between">
                            <span class="text-[#757575]">Cliente / Titular:</span>
                            <span class="font-bold text-[#1A1A1A] text-right">
                                {{ presupuesto.cliente?.nombre_razon_social || presupuesto.nombre_cliente || 'Cliente General' }}
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-[#757575]">RUC / C.I.:</span>
                            <span class="font-mono text-[#1A1A1A]">{{ presupuesto.cliente?.ruc_ci || 'S/D' }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-[#757575]">Teléfono / WhatsApp:</span>
                            <span class="text-[#1A1A1A]">{{ presupuesto.cliente?.telefono || presupuesto.telefono_cliente || 'No registrado' }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-[#757575]">Email:</span>
                            <span class="text-[#1A1A1A]">{{ presupuesto.cliente?.email || presupuesto.email_cliente || 'No registrado' }}</span>
                        </div>
                    </div>

                    <!-- Vehicle -->
                    <div class="space-y-1.5">
                        <h2 class="text-[11px] font-bold uppercase tracking-wider text-[#757575] border-b border-[#E5E5E5] pb-1">
                            Datos del Vehículo
                        </h2>
                        <div class="flex justify-between">
                            <span class="text-[#757575]">Chapa / Patente:</span>
                            <span v-if="presupuesto.vehiculo" class="rounded bg-black px-1.5 py-0.5 font-mono text-[11px] font-bold text-white uppercase">
                                {{ presupuesto.vehiculo.patente }}
                            </span>
                            <span v-else class="text-[#757575]">No registrada</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-[#757575]">Marca y Modelo:</span>
                            <span class="font-bold text-[#1A1A1A] text-right">
                                {{ presupuesto.vehiculo ? `${presupuesto.vehiculo.marca?.nombre || ''} ${presupuesto.vehiculo.modelo}` : (presupuesto.vehiculo_info || 'S/D') }}
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-[#757575]">Asesor Comercial:</span>
                            <span class="text-[#1A1A1A]">{{ presupuesto.vendedor?.nombre_completo || 'Equipo de Ventas' }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-[#757575]">Fecha de Vencimiento:</span>
                            <span class="font-medium text-[#1A1A1A]">{{ formatDate(presupuesto.fecha_vencimiento) }}</span>
                        </div>
                    </div>
                </div>

                <!-- Observations -->
                <div v-if="presupuesto.observaciones" class="mt-5 rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-xs">
                    <span class="font-bold text-[#1A1A1A] uppercase tracking-wider text-[10px]">Condiciones Comerciales y Observaciones:</span>
                    <p class="text-[#757575] mt-0.5">{{ presupuesto.observaciones }}</p>
                </div>
            </div>

            <!-- Items Table Card -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white shadow-sm overflow-hidden">
                <div class="p-5 border-b border-[#E5E5E5]">
                    <h2 class="text-base font-bold text-[#1A1A1A] flex items-center gap-2">
                        <AppIcon name="package" class-name="h-5 w-5 text-[#221BE7]" />
                        <span>Detalle de Ítems Cotizados</span>
                    </h2>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] font-bold uppercase text-[#757575]">
                            <tr>
                                <th class="py-3 px-4">Tipo</th>
                                <th class="py-3 px-4">Descripción del Trabajo / Cubierta</th>
                                <th class="py-3 px-4 text-center">Cant.</th>
                                <th class="py-3 px-4 text-right">Precio Unit. (IVA Inc.)</th>
                                <th class="py-3 px-4 text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr v-for="item in presupuesto.items" :key="item.id">
                                <td class="py-3 px-4 uppercase text-[10px] font-semibold text-[#757575]">
                                    <span class="rounded px-2 py-0.5 font-bold" :class="item.tipo_item === 'servicio' ? 'bg-amber-100 text-amber-800' : 'bg-blue-100 text-blue-800'">
                                        {{ item.tipo_item }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 font-semibold text-[#1A1A1A]">
                                    {{ item.descripcion }}
                                </td>
                                <td class="py-3 px-4 text-center font-mono font-medium">
                                    {{ item.cantidad }}
                                </td>
                                <td class="py-3 px-4 text-right font-mono text-[#757575]">
                                    {{ formatGs(item.precio_unitario_con_iva) }}
                                </td>
                                <td class="py-3 px-4 text-right font-mono font-bold text-[#1A1A1A]">
                                    {{ formatGs(item.subtotal_bruto) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Totals & IVA Breakdown -->
                <div class="flex flex-col sm:flex-row justify-between items-start border-t border-[#E5E5E5] p-5 gap-6 text-xs bg-[#F5F5F5]/50">
                    <div class="rounded-xl border border-[#E5E5E5] bg-white p-3 text-[11px] space-y-1 min-w-[240px]">
                        <div class="font-bold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Liquidación IVA Prevista
                        </div>
                        <div class="flex justify-between">
                            <span class="text-[#757575]">Gravadas 10%:</span>
                            <span class="font-mono">{{ formatGs(presupuesto.total_gravado_10) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-[#757575]">IVA 10%:</span>
                            <span class="font-mono font-semibold">{{ formatGs(presupuesto.total_iva_10) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-[#757575]">Gravadas 5%:</span>
                            <span class="font-mono">{{ formatGs(presupuesto.total_gravado_5) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-[#757575]">Exentas:</span>
                            <span class="font-mono">{{ formatGs(presupuesto.total_exento) }}</span>
                        </div>
                    </div>

                    <div class="space-y-1.5 text-right sm:min-w-[240px]">
                        <div class="flex justify-between text-sm">
                            <span class="text-[#757575]">Subtotal Bruto:</span>
                            <span class="font-mono font-medium">{{ formatGs(presupuesto.subtotal_bruto) }}</span>
                        </div>
                        <div class="flex justify-between items-center border-t-2 border-[#1A1A1A] pt-2 text-base font-black">
                            <span>TOTAL PRESUPUESTO:</span>
                            <span class="text-xl font-mono text-[#221BE7]">{{ formatGs(presupuesto.total_general) }}</span>
                        </div>
                        <p class="text-[11px] text-[#757575]">
                            Precios finales en Guaraníes con IVA incluido.
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Conversion to Work Order Modal -->
        <Modal :show="isConvertModalOpen" max-width="2xl" @close="isConvertModalOpen = false">
            <form @submit.prevent="submitConvert" class="p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-3">
                    <div class="flex items-center gap-2">
                        <AppIcon name="wrench" class-name="h-5 w-5 text-[#221BE7]" />
                        <h3 class="text-base font-bold text-[#1A1A1A]">
                            Convertir Presupuesto a Orden de Trabajo
                        </h3>
                    </div>
                    <button
                        type="button"
                        class="text-[#757575] hover:text-[#1A1A1A] cursor-pointer"
                        @click="isConvertModalOpen = false"
                    >
                        <AppIcon name="x" class-name="h-5 w-5" />
                    </button>
                </div>

                <p class="text-xs text-[#757575]">
                    Todos los ítems cotizados ({{ presupuesto.items?.length || 0 }} productos/servicios) y precios acordados se transferirán directamente a la terminal técnica del taller.
                </p>

                <!-- Vehicle Selection -->
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                        Vehículo que Ingresa a Pista <span class="text-red-500">*</span>
                    </label>
                    <select
                        v-model="convertForm.vehiculo_id"
                        class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                        required
                    >
                        <option value="">-- Seleccionar Vehículo por Patente --</option>
                        <option v-for="v in vehiculos" :key="v.id" :value="v.id">
                            {{ v.patente }} — {{ v.modelo }} ({{ v.cliente?.nombre_razon_social || 'S/D' }})
                        </option>
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <!-- Mileage -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Kilometraje de Ingreso (Odómetro)
                        </label>
                        <input
                            v-model="convertForm.kilometraje_ingreso"
                            type="number"
                            placeholder="Ej: 85200"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                        />
                    </div>

                    <!-- Assigned Mechanic -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Técnico Responsable Asignado
                        </label>
                        <select
                            v-model="convertForm.tecnico_principal_id"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                        >
                            <option value="">-- Sin asignar (se define en box) --</option>
                            <option v-for="t in tecnicos" :key="t.id" :value="t.id">
                                {{ t.nombre_completo }} ({{ t.cargo }})
                            </option>
                        </select>
                    </div>
                </div>

                <!-- Diagnosis -->
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                        Diagnóstico / Solicitud de Entrada
                    </label>
                    <textarea
                        v-model="convertForm.diagnostico_ingreso"
                        rows="2"
                        class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-3 pt-3 border-t border-[#E5E5E5]">
                    <button
                        type="button"
                        class="rounded-xl border border-[#E5E5E5] px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] cursor-pointer"
                        @click="isConvertModalOpen = false"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        :disabled="convertForm.processing || !convertForm.vehiculo_id"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-[#221BE7] px-5 py-2 text-xs font-bold text-white hover:bg-[#1b15be] transition-colors disabled:opacity-50 cursor-pointer"
                    >
                        <AppIcon name="check" class-name="h-4 w-4" />
                        <span>{{ convertForm.processing ? 'Transfiriendo...' : 'Confirmar y Abrir Orden' }}</span>
                    </button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
