<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppIcon from '../../components/ui/AppIcon.vue';
import type { Orden, Tenant } from '../../types';

const props = defineProps<{
    orden: Orden;
    tenant?: Tenant;
}>();

const formatGs = (amount: number | string | null | undefined) => {
    return new Intl.NumberFormat('es-PY', {
        style: 'currency',
        currency: 'PYG',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));
};

const formatDate = (isoStr: string | null | undefined) => {
    if (!isoStr) return '-';
    return new Date(isoStr).toLocaleDateString('es-PY', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const printDocument = () => {
    window.print();
};
</script>

<template>
    <div class="min-h-screen bg-[#F5F5F5] p-4 sm:p-8 flex flex-col items-center">
        <Head :title="`Voucher Orden #${orden.numero_orden}`" />

        <!-- Floating Controls (Hidden on print) -->
        <div class="mb-6 flex w-full max-w-4xl items-center justify-between print:hidden">
            <Link
                :href="`/taller/${orden.id}`"
                class="inline-flex items-center gap-2 text-xs font-semibold text-[#757575] hover:text-[#221BE7]"
            >
                <AppIcon name="arrow-left" class-name="h-4 w-4" />
                <span>Volver a la Orden</span>
            </Link>

            <div class="flex items-center gap-2">
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-bold text-white shadow hover:bg-[#1b15be] transition-colors"
                    @click="printDocument"
                >
                    <AppIcon name="printer" class-name="h-4 w-4" />
                    <span>Imprimir Comprobante (A4 / PDF)</span>
                </button>
            </div>
        </div>

        <!-- Voucher Sheet (A4 format) -->
        <div class="w-full max-w-4xl rounded-2xl border border-[#E5E5E5] bg-white p-8 shadow-sm print:border-none print:shadow-none print:p-0 print:max-w-none text-[#1A1A1A]">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row justify-between items-start border-b border-[#E5E5E5] pb-6 gap-4">
                <div>
                    <h1 class="text-xl font-extrabold tracking-tight text-[#1A1A1A]">
                        {{ tenant?.nombre_comercial || 'ÑANDE IRŨ CENTRO AUTOMOTRIZ' }}
                    </h1>
                    <p class="text-xs text-[#757575] mt-0.5">
                        {{ tenant?.razon_social || 'Especialistas en Mecánica Rápida, Alineación 3D y Gomería' }}
                    </p>
                    <p class="text-xs text-[#757575]">
                        RUC: {{ tenant?.ruc || '80012345-6' }} • Tel: {{ tenant?.telefono || '(0981) 000-000' }}
                    </p>
                    <p class="text-xs text-[#757575]">
                        {{ tenant?.direccion || 'Avda. Principal c/ Las Palmas - Asunción, Paraguay' }}
                    </p>
                </div>

                <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4 text-right min-w-[220px]">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">
                        Comprobante de Taller
                    </div>
                    <div class="text-lg font-black text-[#221BE7] font-mono mt-0.5">
                        ORDEN #{{ orden.numero_orden }}
                    </div>
                    <div class="text-xs text-[#1A1A1A] mt-1 font-medium">
                        Fecha: {{ formatDate(orden.fecha_emision) }}
                    </div>
                    <div class="text-[11px] text-[#757575] uppercase mt-0.5">
                        Estado: <span class="font-bold text-[#1A1A1A]">{{ orden.estado_operativo }}</span>
                    </div>
                </div>
            </div>

            <!-- Customer and Vehicle Section -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 py-6 border-b border-[#E5E5E5] text-xs">
                <!-- Customer Details -->
                <div class="space-y-1.5">
                    <h2 class="text-[11px] font-bold uppercase tracking-wider text-[#757575] border-b border-[#E5E5E5] pb-1">
                        Datos del Cliente
                    </h2>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Razón Social / Nombre:</span>
                        <span class="font-bold text-[#1A1A1A]">{{ orden.cliente?.nombre_razon_social || 'Cliente Ocasional' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">RUC / C.I.:</span>
                        <span class="font-mono font-medium text-[#1A1A1A]">{{ orden.cliente?.ruc_ci || 'S/D' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Teléfono de Contacto:</span>
                        <span class="font-medium text-[#1A1A1A]">{{ orden.cliente?.telefono || 'No registrado' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Dirección:</span>
                        <span class="text-[#1A1A1A] truncate max-w-[200px]">{{ orden.cliente?.direccion || 'Asunción' }}</span>
                    </div>
                </div>

                <!-- Vehicle Details -->
                <div class="space-y-1.5">
                    <h2 class="text-[11px] font-bold uppercase tracking-wider text-[#757575] border-b border-[#E5E5E5] pb-1">
                        Datos del Vehículo
                    </h2>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Chapa / Patente:</span>
                        <span class="font-mono font-extrabold text-[#221BE7] bg-indigo-50 px-2 py-0.5 rounded text-xs">
                            {{ orden.vehiculo?.patente || 'MOSTRADOR' }}
                        </span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Marca y Modelo:</span>
                        <span class="font-bold text-[#1A1A1A]">
                            {{ orden.vehiculo?.marca?.nombre || '' }} {{ orden.vehiculo?.modelo || 'Venta directa' }}
                        </span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Kilometraje de Entrada:</span>
                        <span class="font-mono font-medium text-[#1A1A1A]">
                            {{ orden.kilometraje_actual ? `${orden.kilometraje_actual.toLocaleString('es-PY')} Km` : 'N/A' }}
                        </span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Cubiertas Habituales:</span>
                        <span class="font-medium text-[#1A1A1A]">
                            {{ orden.vehiculo?.medida_cubierta_habitual || 'Estándar' }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Diagnostics & Observations -->
            <div
                v-if="orden.orden_trabajo?.diagnostico_ingreso || orden.observaciones"
                class="py-4 border-b border-[#E5E5E5] text-xs space-y-2 bg-[#F5F5F5] print:bg-white rounded-xl p-3 my-4"
            >
                <div v-if="orden.orden_trabajo?.diagnostico_ingreso">
                    <span class="font-bold text-[#1A1A1A]">Diagnóstico Técnico de Ingreso:</span>
                    <p class="text-[#757575] mt-0.5">{{ orden.orden_trabajo.diagnostico_ingreso }}</p>
                </div>
                <div v-if="orden.observaciones">
                    <span class="font-bold text-[#1A1A1A]">Observaciones Generales:</span>
                    <p class="text-[#757575] mt-0.5">{{ orden.observaciones }}</p>
                </div>
            </div>

            <!-- Reception Checklist & Vehicle Inspection (Printable) -->
            <div
                v-if="orden.orden_trabajo?.checklist_recepcion"
                class="my-4 rounded-xl border border-[#E5E5E5] p-3 text-xs bg-[#F5F5F5] print:bg-white print:border-neutral-300 space-y-2"
            >
                <div class="flex justify-between items-center border-b border-[#E5E5E5] print:border-neutral-300 pb-1.5 font-bold uppercase text-[11px] tracking-wider text-[#1A1A1A]">
                    <span>Checklist de Recepción e Inspección Inicial del Rodado</span>
                    <span v-if="orden.orden_trabajo.checklist_recepcion.nivel_combustible" class="text-[#221BE7] font-mono">
                        Combustible: {{ orden.orden_trabajo.checklist_recepcion.nivel_combustible.toUpperCase() }}
                    </span>
                </div>

                <!-- Grid of items -->
                <div class="grid grid-cols-4 gap-2 text-[11px]">
                    <div class="flex items-center gap-1.5">
                        <span class="font-mono font-bold">{{ orden.orden_trabajo.checklist_recepcion.rueda_auxilio ? '[✓]' : '[✗]' }}</span>
                        <span>Rueda Auxilio</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="font-mono font-bold">{{ orden.orden_trabajo.checklist_recepcion.llave_cruz ? '[✓]' : '[✗]' }}</span>
                        <span>Llave Cruz</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="font-mono font-bold">{{ orden.orden_trabajo.checklist_recepcion.gato_hidraulico ? '[✓]' : '[✗]' }}</span>
                        <span>Gato Hidráulico</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="font-mono font-bold">{{ orden.orden_trabajo.checklist_recepcion.tuerca_seguridad ? '[✓]' : '[✗]' }}</span>
                        <span>Tuerca Seguridad</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="font-mono font-bold">{{ orden.orden_trabajo.checklist_recepcion.documentos_vehiculo ? '[✓]' : '[✗]' }}</span>
                        <span>Cédula / Doc.</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="font-mono font-bold">{{ orden.orden_trabajo.checklist_recepcion.antena ? '[✓]' : '[✗]' }}</span>
                        <span>Antena Radio</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="font-mono font-bold">{{ orden.orden_trabajo.checklist_recepcion.taza_rueda ? '[✓]' : '[✗]' }}</span>
                        <span>Tazas Rueda</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="font-mono font-bold">{{ orden.orden_trabajo.checklist_recepcion.luces_funcionando ? '[✓]' : '[✗]' }}</span>
                        <span>Luces / Señaleros</span>
                    </div>
                </div>

                <!-- Scratches & remarks -->
                <div
                    v-if="orden.orden_trabajo.checklist_recepcion.rayones_abolladuras || orden.orden_trabajo.checklist_recepcion.observaciones_recepcion"
                    class="pt-1.5 border-t border-[#E5E5E5] print:border-neutral-300 text-[10px] space-y-1"
                >
                    <div v-if="orden.orden_trabajo.checklist_recepcion.rayones_abolladuras">
                        <strong class="text-[#757575]">Estado de Carrocería / Rayones previos:</strong>
                        <span class="text-[#1A1A1A] ml-1">{{ orden.orden_trabajo.checklist_recepcion.rayones_abolladuras }}</span>
                    </div>
                    <div v-if="orden.orden_trabajo.checklist_recepcion.observaciones_recepcion">
                        <strong class="text-[#757575]">Obs. de Recepción:</strong>
                        <span class="text-[#1A1A1A] ml-1">{{ orden.orden_trabajo.checklist_recepcion.observaciones_recepcion }}</span>
                    </div>
                </div>
            </div>

            <!-- Line Items Table -->
            <div class="py-4">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] font-bold uppercase text-[#757575]">
                        <tr>
                            <th class="py-2.5 px-3">Tipo</th>
                            <th class="py-2.5 px-3">Descripción del Trabajo / Repuesto</th>
                            <th class="py-2.5 px-3 text-center">Cant.</th>
                            <th class="py-2.5 px-3 text-right">Precio Unit.</th>
                            <th class="py-2.5 px-3 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E5E5E5]">
                        <tr v-for="item in orden.items" :key="item.id">
                            <td class="py-3 px-3 uppercase text-[10px] font-semibold text-[#757575]">
                                {{ item.tipo_item }}
                            </td>
                            <td class="py-3 px-3">
                                <div class="font-medium text-[#1A1A1A]">
                                    {{ item.producto?.nombre || item.servicio?.nombre || 'Item de orden' }}
                                </div>
                                <div v-if="item.tecnico_ejecutor" class="text-[10px] text-[#757575]">
                                    Ejecutado por: {{ item.tecnico_ejecutor.nombre_completo }}
                                </div>
                            </td>
                            <td class="py-3 px-3 text-center font-mono font-medium">
                                {{ item.cantidad }}
                            </td>
                            <td class="py-3 px-3 text-right font-mono text-[#757575]">
                                {{ formatGs(item.precio_unitario_con_iva) }}
                            </td>
                            <td class="py-3 px-3 text-right font-mono font-bold text-[#1A1A1A]">
                                {{ formatGs(item.subtotal_bruto) }}
                            </td>
                        </tr>

                        <tr v-if="!orden.items || orden.items.length === 0">
                            <td colspan="5" class="py-6 text-center text-[#757575]">
                                No se cargaron ítems a esta orden.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Totals Summary & Tax Breakdown -->
            <div class="flex flex-col sm:flex-row justify-between items-start border-t border-[#E5E5E5] pt-6 gap-6 text-xs">
                <!-- Tax breakdown box -->
                <div class="rounded-xl border border-[#E5E5E5] p-3 text-[11px] space-y-1 bg-[#F5F5F5] min-w-[260px]">
                    <div class="font-bold text-[#1A1A1A] uppercase tracking-wider mb-1">
                        Liquidación IVA del Servicio
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Gravadas 10%:</span>
                        <span class="font-mono">{{ formatGs(orden.total_gravado_10) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">IVA 10%:</span>
                        <span class="font-mono font-semibold">{{ formatGs(orden.total_iva_10) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Gravadas 5%:</span>
                        <span class="font-mono">{{ formatGs(orden.total_gravado_5) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Exentas:</span>
                        <span class="font-mono">{{ formatGs(orden.total_exento) }}</span>
                    </div>
                    <div class="flex justify-between border-t border-[#E5E5E5] pt-1 font-bold">
                        <span>Total Liquidación IVA:</span>
                        <span class="font-mono">{{ formatGs(Number(orden.total_iva_10 || 0) + Number(orden.total_iva_5 || 0)) }}</span>
                    </div>
                </div>

                <!-- Grand Total Box -->
                <div class="space-y-1.5 text-right sm:min-w-[240px]">
                    <div class="flex justify-between text-sm">
                        <span class="text-[#757575]">Subtotal Bruto:</span>
                        <span class="font-mono font-medium">{{ formatGs(orden.subtotal_bruto) }}</span>
                    </div>
                    <div v-if="Number(orden.descuento_total) > 0" class="flex justify-between text-xs text-rose-600">
                        <span>Descuentos:</span>
                        <span class="font-mono">-{{ formatGs(orden.descuento_total) }}</span>
                    </div>
                    <div class="flex justify-between items-center border-t-2 border-[#1A1A1A] pt-2 text-base font-black">
                        <span>TOTAL GENERAL:</span>
                        <span class="text-lg font-mono text-[#221BE7]">{{ formatGs(orden.total_general) }}</span>
                    </div>
                    <div class="text-[11px] text-[#757575] mt-1">
                        Condición de Pago: <span class="font-bold capitalize text-[#1A1A1A]">{{ orden.condicion_venta }}</span>
                    </div>
                    <div class="text-[11px] text-[#757575]">
                        Estado de Pago: <span class="font-bold capitalize text-[#1A1A1A]">{{ orden.estado_pago }}</span>
                    </div>
                </div>
            </div>

            <!-- Signatures Section -->
            <div class="grid grid-cols-2 gap-12 pt-16 mt-8 border-t border-[#E5E5E5] text-center text-xs">
                <div>
                    <div class="border-t border-dashed border-[#1A1A1A] pt-2 mx-8 font-semibold text-[#1A1A1A]">
                        Firma y Aclaración del Cliente
                    </div>
                    <p class="text-[10px] text-[#757575] mt-0.5">
                        C.I. / RUC: {{ orden.cliente?.ruc_ci || '____________________' }}
                    </p>
                </div>

                <div>
                    <div class="border-t border-dashed border-[#1A1A1A] pt-2 mx-8 font-semibold text-[#1A1A1A]">
                        Firma y Sello del Responsable Técnico
                    </div>
                    <p class="text-[10px] text-[#757575] mt-0.5">
                        {{ orden.orden_trabajo?.tecnico_principal?.nombre_completo || 'Jefe de Taller Ñande Irũ' }}
                    </p>
                </div>
            </div>

            <!-- Voucher Footer Disclaimer -->
            <div class="text-center text-[10px] text-[#B1B1B1] mt-8 pt-4 border-t border-[#E5E5E5]">
                Comprobante interno emitido por Sistema Ñande Irũ. La validez técnica y garantía de los trabajos rige según políticas del taller.
            </div>
        </div>
    </div>
</template>
