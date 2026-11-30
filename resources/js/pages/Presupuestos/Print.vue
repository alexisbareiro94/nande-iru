<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppIcon from '../../components/ui/AppIcon.vue';
import type { Presupuesto, Tenant } from '../../types';

const props = defineProps<{
    presupuesto: Presupuesto;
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
    });
};

const printDocument = () => {
    window.print();
};
</script>

<template>
    <div class="min-h-screen bg-[#F5F5F5] p-4 sm:p-8 flex flex-col items-center">
        <Head :title="`Cotización #${presupuesto.numero_presupuesto}`" />

        <!-- Floating Controls (Hidden on print) -->
        <div class="mb-6 flex w-full max-w-4xl items-center justify-between print:hidden">
            <Link
                :href="`/presupuestos/${presupuesto.id}`"
                class="inline-flex items-center gap-2 text-xs font-semibold text-[#757575] hover:text-[#221BE7]"
            >
                <AppIcon name="arrow-left" class-name="h-4 w-4" />
                <span>Volver a la Cotización</span>
            </Link>

            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-bold text-white shadow hover:bg-[#1b15be] transition-colors cursor-pointer"
                @click="printDocument"
            >
                <AppIcon name="printer" class-name="h-4 w-4" />
                <span>Imprimir Presupuesto (A4 / PDF)</span>
            </button>
        </div>

        <!-- Sheet (A4 format) -->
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

                <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4 text-right min-w-[240px]">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">
                        Presupuesto / Cotización
                    </div>
                    <div class="text-lg font-black text-[#221BE7] font-mono mt-0.5">
                        {{ presupuesto.numero_presupuesto }}
                    </div>
                    <div class="text-xs text-[#1A1A1A] mt-1 font-medium">
                        Emisión: {{ formatDate(presupuesto.fecha_emision) }}
                    </div>
                    <div class="text-[11px] font-bold text-amber-700 mt-0.5">
                        Válido por {{ presupuesto.dias_validez }} días (Hasta: {{ formatDate(presupuesto.fecha_vencimiento) }})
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
                        <span class="text-[#757575]">Cliente / Razón Social:</span>
                        <span class="font-bold text-[#1A1A1A] text-right">
                            {{ presupuesto.cliente?.nombre_razon_social || presupuesto.nombre_cliente || 'Cliente General' }}
                        </span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">RUC / C.I.:</span>
                        <span class="font-mono font-medium text-[#1A1A1A]">{{ presupuesto.cliente?.ruc_ci || 'S/D' }}</span>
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

                <!-- Vehicle Details -->
                <div class="space-y-1.5">
                    <h2 class="text-[11px] font-bold uppercase tracking-wider text-[#757575] border-b border-[#E5E5E5] pb-1">
                        Datos del Vehículo Cotizado
                    </h2>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Chapa / Patente:</span>
                        <span class="font-mono font-bold text-[#221BE7]">
                            {{ presupuesto.vehiculo?.patente || 'S/D' }}
                        </span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Marca y Modelo:</span>
                        <span class="font-bold text-[#1A1A1A] text-right">
                            {{ presupuesto.vehiculo ? `${presupuesto.vehiculo.marca?.nombre || ''} ${presupuesto.vehiculo.modelo}` : (presupuesto.vehiculo_info || 'Vehículo particular') }}
                        </span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#757575]">Asesor de Venta:</span>
                        <span class="text-[#1A1A1A]">{{ presupuesto.vendedor?.nombre_completo || 'Dpto. Comercial' }}</span>
                    </div>
                </div>
            </div>

            <!-- Commercial Notes -->
            <div v-if="presupuesto.observaciones" class="py-3 border-b border-[#E5E5E5] text-xs bg-[#F5F5F5] print:bg-white rounded-xl p-3 my-4">
                <span class="font-bold text-[#1A1A1A] text-[10px] uppercase tracking-wider">Condiciones y Observaciones:</span>
                <p class="text-[#757575] mt-0.5">{{ presupuesto.observaciones }}</p>
            </div>

            <!-- Line Items Table -->
            <div class="py-4">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] font-bold uppercase text-[#757575]">
                        <tr>
                            <th class="py-2.5 px-3">Tipo</th>
                            <th class="py-2.5 px-3">Descripción del Trabajo / Cubierta</th>
                            <th class="py-2.5 px-3 text-center">Cant.</th>
                            <th class="py-2.5 px-3 text-right">Precio Unitario</th>
                            <th class="py-2.5 px-3 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E5E5E5]">
                        <tr v-for="item in presupuesto.items" :key="item.id">
                            <td class="py-3 px-3 uppercase text-[10px] font-semibold text-[#757575]">
                                {{ item.tipo_item }}
                            </td>
                            <td class="py-3 px-3 font-semibold text-[#1A1A1A]">
                                {{ item.descripcion }}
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
                    </tbody>
                </table>
            </div>

            <!-- Totals & IVA -->
            <div class="flex flex-col sm:flex-row justify-between items-start border-t border-[#E5E5E5] pt-6 gap-6 text-xs">
                <div class="rounded-xl border border-[#E5E5E5] p-3 text-[11px] space-y-1 bg-[#F5F5F5] print:bg-white min-w-[240px]">
                    <div class="font-bold text-[#1A1A1A] uppercase tracking-wider mb-1">
                        Liquidación Tributaria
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
                    <div class="text-[11px] text-[#757575] mt-1">
                        Precios finales en Guaraníes con IVA incluido.
                    </div>
                </div>
            </div>

            <!-- Signatures Section -->
            <!-- <div class="grid grid-cols-2 gap-12 pt-16 mt-8 border-t border-[#E5E5E5] text-center text-xs">
                <div>
                    <div class="border-t border-dashed border-[#1A1A1A] pt-2 mx-8 font-semibold text-[#1A1A1A]">
                        Aceptación y Conformidad del Cliente
                    </div>
                    <p class="text-[10px] text-[#757575] mt-0.5">
                        C.I. / RUC: {{ presupuesto.cliente?.ruc_ci || '____________________' }}
                    </p>
                </div>

                <div>
                    <div class="border-t border-dashed border-[#1A1A1A] pt-2 mx-8 font-semibold text-[#1A1A1A]">
                        Firma y Sello de Asesor / Taller
                    </div>
                    <p class="text-[10px] text-[#757575] mt-0.5">
                        {{ presupuesto.vendedor?.nombre_completo || 'Ñande Irũ Centro Automotriz' }}
                    </p>
                </div>
            </div> -->

            <!-- Footer Disclaimer -->
            <div class="text-center text-[10px] text-[#B1B1B1] mt-8 pt-4 border-t border-[#E5E5E5]">
                Documento de presupuesto informativo sin valor tributario de factura. La disponibilidad de cubiertas y repuestos rige según stock a la fecha de confirmación.
            </div>
        </div>
    </div>
</template>
