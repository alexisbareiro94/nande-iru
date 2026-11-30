<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppIcon from '../../components/ui/AppIcon.vue';
import type { Factura, Tenant } from '../../types';

const props = defineProps<{
    factura: Factura;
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

const printInvoice = () => {
    window.print();
};
</script>

<template>
    <div class="min-h-screen bg-[#F5F5F5] p-4 sm:p-8 flex flex-col items-center">
        <Head :title="`Factura #${factura.nro_completo}`" />

        <!-- Floating Controls (Hidden on print) -->
        <div class="mb-6 flex w-full max-w-4xl items-center justify-between print:hidden">
            <Link
                :href="`/facturas/${factura.id}`"
                class="inline-flex items-center gap-2 text-xs font-semibold text-[#757575] hover:text-[#221BE7]"
            >
                <AppIcon name="arrow-left" class-name="h-4 w-4" />
                <span>Volver a la Factura</span>
            </Link>

            <div class="flex items-center gap-2">
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-bold text-white shadow hover:bg-[#1b15be] transition-colors"
                    @click="printInvoice"
                >
                    <AppIcon name="printer" class-name="h-4 w-4" />
                    <span>Imprimir Factura Legal (A4 / Formulario)</span>
                </button>
            </div>
        </div>

        <!-- Official Invoice Sheet (DNIT / SET Paraguayan Layout) -->
        <div class="w-full max-w-4xl rounded-2xl border-2 border-[#1A1A1A] bg-white p-8 shadow-sm print:border-none print:shadow-none print:p-0 print:max-w-none text-[#1A1A1A] font-sans">
            <!-- Header Section -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 border-b-2 border-[#1A1A1A] pb-4">
                <!-- Company Info -->
                <div class="md:col-span-2 space-y-1">
                    <h1 class="text-xl font-black uppercase tracking-tight text-[#1A1A1A]">
                        {{ tenant?.nombre_comercial || 'ÑANDE IRŨ CENTRO AUTOMOTRIZ' }}
                    </h1>
                    <p class="text-xs font-semibold text-[#757575]">
                        De: {{ tenant?.razon_social || 'Ñande Irũ Servicios Automotrices S.A.' }}
                    </p>
                    <p class="text-[11px] text-[#757575]">
                        Venta de Neumáticos Nuevos • Alineación y Balanceo Computarizado • Mecánica Ligera
                    </p>
                    <p class="text-[11px] text-[#757575]">
                        Casa Central: {{ tenant?.direccion || 'Avda. Eusebio Ayala c/ Choferes del Chaco - Asunción' }}
                    </p>
                    <p class="text-[11px] text-[#757575]">
                        Teléfono: {{ tenant?.telefono || '(021) 500-123 / (0981) 123-456' }}
                    </p>
                </div>

                <!-- Timbrado & Invoice Number Box -->
                <div class="rounded-xl border-2 border-[#1A1A1A] p-3 text-center space-y-1 bg-[#F5F5F5]">
                    <div class="text-xs font-bold tracking-wider text-[#1A1A1A]">
                        TIMBRADO N° {{ factura.timbrado }}
                    </div>
                    <div class="text-[10px] text-[#757575]">
                        Válido hasta: 31/12/2026
                    </div>
                    <div class="text-xs font-black text-[#1A1A1A] pt-1 border-t border-[#1A1A1A]">
                        RUC: {{ tenant?.ruc || '80012345-6' }}
                    </div>
                    <div class="text-sm font-black tracking-widest text-[#221BE7] font-mono pt-1">
                        FACTURA
                    </div>
                    <div class="text-sm font-mono font-bold text-[#1A1A1A]">
                        {{ factura.nro_completo }}
                    </div>
                </div>
            </div>

            <!-- Customer Details & Sale Conditions -->
            <div class="py-4 border-b-2 border-[#1A1A1A] text-xs space-y-2">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                    <div class="md:col-span-2">
                        <span class="font-bold text-[#757575]">Fecha de Emisión:</span>
                        <span class="font-mono font-bold ml-2">{{ formatDate(factura.fecha_emision) }}</span>
                    </div>
                    <div>
                        <span class="font-bold text-[#757575]">Condición de Venta:</span>
                        <span class="ml-2 font-bold uppercase">
                            [{{ factura.condicion_venta === 'contado' ? 'X' : ' ' }}] Contado
                            &nbsp;&nbsp;
                            [{{ factura.condicion_venta === 'credito' ? 'X' : ' ' }}] Crédito
                        </span>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                    <div class="md:col-span-2">
                        <span class="font-bold text-[#757575]">Nombre o Razón Social:</span>
                        <span class="font-bold ml-2 text-sm uppercase">{{ factura.cliente?.nombre_razon_social || 'CONSUMIDOR FINAL' }}</span>
                    </div>
                    <div>
                        <span class="font-bold text-[#757575]">RUC / C.I. N°:</span>
                        <span class="font-mono font-bold ml-2 text-sm">{{ factura.cliente?.ruc_ci || '44444401-7' }}</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                    <div class="md:col-span-2">
                        <span class="font-bold text-[#757575]">Dirección:</span>
                        <span class="ml-2 text-[#1A1A1A]">{{ factura.cliente?.direccion || 'Asunción, Paraguay' }}</span>
                    </div>
                    <div>
                        <span class="font-bold text-[#757575]">Teléfono:</span>
                        <span class="ml-2 font-mono">{{ factura.cliente?.telefono || 'S/D' }}</span>
                    </div>
                </div>

                <!-- Consolidated Orders Reference -->
                <div v-if="factura.ordenes && factura.ordenes.length > 0" class="pt-1 text-[11px] text-[#757575]">
                    <span class="font-bold">Órdenes de Trabajo Agrupadas:</span>
                    <span class="ml-1 font-mono">
                        {{ factura.ordenes.map(o => `#${o.numero_orden}`).join(', ') }}
                    </span>
                </div>
            </div>

            <!-- Tax Invoice Items Table -->
            <div class="py-2">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="border-b-2 border-[#1A1A1A] bg-[#F5F5F5] font-bold text-[#1A1A1A]">
                        <tr>
                            <th class="py-2 px-2 border-r border-[#E5E5E5] w-12 text-center">Cant.</th>
                            <th class="py-2 px-2 border-r border-[#E5E5E5]">Descripción de las Mercaderías y/o Servicios</th>
                            <th class="py-2 px-2 border-r border-[#E5E5E5] text-right w-24">Precio Unit.</th>
                            <th class="py-2 px-2 border-r border-[#E5E5E5] text-right w-24">Exentas</th>
                            <th class="py-2 px-2 border-r border-[#E5E5E5] text-right w-24">5%</th>
                            <th class="py-2 px-2 text-right w-24">10%</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E5E5E5]">
                        <template v-for="orden in factura.ordenes" :key="orden.id">
                            <tr v-for="item in orden.items" :key="item.id" class="text-[11px]">
                                <td class="py-2 px-2 border-r border-[#E5E5E5] text-center font-mono">
                                    {{ item.cantidad }}
                                </td>
                                <td class="py-2 px-2 border-r border-[#E5E5E5]">
                                    <span class="font-medium">
                                        {{ item.producto?.nombre || item.servicio?.nombre || 'Item de orden' }}
                                    </span>
                                    <span class="text-[10px] text-[#757575] ml-1">
                                        (OT #{{ orden.numero_orden }})
                                    </span>
                                </td>
                                <td class="py-2 px-2 border-r border-[#E5E5E5] text-right font-mono text-[#757575]">
                                    {{ formatGs(item.precio_unitario_con_iva) }}
                                </td>
                                <td class="py-2 px-2 border-r border-[#E5E5E5] text-right font-mono">
                                    {{ item.tasa_iva === 0 ? formatGs(item.subtotal_bruto) : '-' }}
                                </td>
                                <td class="py-2 px-2 border-r border-[#E5E5E5] text-right font-mono">
                                    {{ item.tasa_iva === 5 ? formatGs(item.subtotal_bruto) : '-' }}
                                </td>
                                <td class="py-2 px-2 text-right font-mono font-medium">
                                    {{ item.tasa_iva === 10 ? formatGs(item.subtotal_bruto) : '-' }}
                                </td>
                            </tr>
                        </template>

                        <!-- Fallback single summary row if orders not nested with items -->
                        <tr v-if="!factura.ordenes || factura.ordenes.length === 0" class="text-xs">
                            <td class="py-3 px-2 border-r border-[#E5E5E5] text-center font-mono">1</td>
                            <td class="py-3 px-2 border-r border-[#E5E5E5] font-medium">
                                Consolidación de Servicios de Taller y Cubiertas
                            </td>
                            <td class="py-3 px-2 border-r border-[#E5E5E5] text-right font-mono">
                                {{ formatGs(factura.total_factura) }}
                            </td>
                            <td class="py-3 px-2 border-r border-[#E5E5E5] text-right font-mono">
                                {{ Number(factura.total_exento) > 0 ? formatGs(factura.total_exento) : '-' }}
                            </td>
                            <td class="py-3 px-2 border-r border-[#E5E5E5] text-right font-mono">
                                {{ Number(factura.total_iva_5) > 0 ? formatGs(factura.total_gravado_5) : '-' }}
                            </td>
                            <td class="py-3 px-2 text-right font-mono font-medium">
                                {{ formatGs(factura.total_gravado_10) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Subtotals by Tax Base -->
            <div class="border-t-2 border-[#1A1A1A] py-2 text-xs flex justify-between font-mono bg-[#F5F5F5] px-2 font-bold">
                <span>SUBTOTALES:</span>
                <div class="flex gap-12">
                    <span>Exentas: {{ formatGs(factura.total_exento) }}</span>
                    <span>5%: {{ formatGs(factura.total_gravado_5) }}</span>
                    <span>10%: {{ formatGs(factura.total_gravado_10) }}</span>
                </div>
            </div>

            <!-- Grand Total Section -->
            <div class="border-t-2 border-[#1A1A1A] py-3 text-xs space-y-2">
                <div class="flex justify-between items-center text-sm">
                    <span class="font-bold text-[#757575]">TOTAL A PAGAR (GUARANÍES):</span>
                    <span class="text-lg font-black font-mono text-[#221BE7]">
                        {{ formatGs(factura.total_factura) }}
                    </span>
                </div>
            </div>

            <!-- Fiscal Tax Breakdown (Liquidación del IVA) -->
            <div class="border-t-2 border-[#1A1A1A] pt-3 text-xs grid grid-cols-1 md:grid-cols-4 gap-4 bg-[#F5F5F5] p-3 rounded-xl">
                <div>
                    <span class="font-bold text-[#757575] text-[10px] uppercase">Liquidación IVA (5%):</span>
                    <div class="font-mono font-bold">{{ formatGs(factura.total_iva_5) }}</div>
                </div>
                <div>
                    <span class="font-bold text-[#757575] text-[10px] uppercase">Liquidación IVA (10%):</span>
                    <div class="font-mono font-bold">{{ formatGs(factura.total_iva_10) }}</div>
                </div>
                <div>
                    <span class="font-bold text-[#757575] text-[10px] uppercase">Total IVA Liquidado:</span>
                    <div class="font-mono font-black text-[#221BE7]">{{ formatGs(factura.total_iva) }}</div>
                </div>
                <div class="text-right text-[10px] text-[#757575] self-center">
                    Original: Cliente • Duplicado: Archivo Tributario
                </div>
            </div>
        </div>
    </div>
</template>
