<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { updateMovementDate, updateSaleDate } from '@/actions/App/Http/Controllers/CajaController';
import type { Cobro, MovimientoCaja, MovimientoCajaItemResumen } from '../../types';
import AppIcon from '../ui/AppIcon.vue';
import Modal from '../ui/Modal.vue';

const props = defineProps<{
    show: boolean;
    movimiento?: MovimientoCaja | null;
    cobro?: Cobro | null;
    isAdmin: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'updated'): void;
}>();

const fechaInput = ref('');
const horaInput = ref('');
const localValidationError = ref('');

const form = useForm({
    fecha_hora: '',
    motivo: '',
});

const pad2 = (n: number): string => String(n).padStart(2, '0');

const toLocalDateAndTime = (isoStr: string | null | undefined): { date: string; time: string } => {
    const d = isoStr ? new Date(isoStr) : new Date();
    if (Number.isNaN(d.getTime())) {
        const now = new Date();
        return {
            date: `${now.getFullYear()}-${pad2(now.getMonth() + 1)}-${pad2(now.getDate())}`,
            time: `${pad2(now.getHours())}:${pad2(now.getMinutes())}`,
        };
    }

    return {
        date: `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`,
        time: `${pad2(d.getHours())}:${pad2(d.getMinutes())}`,
    };
};

const todayDateStr = computed(() => toLocalDateAndTime(new Date().toISOString()).date);

const toLocalIsoWithOffset = (dateStr: string, timeStr: string): string | null => {
    if (!dateStr || !timeStr) {
        return null;
    }

    const [year, month, day] = dateStr.split('-').map(Number);
    const [hours, minutes] = timeStr.split(':').map(Number);

    if (
        Number.isNaN(year) ||
        Number.isNaN(month) ||
        Number.isNaN(day) ||
        Number.isNaN(hours) ||
        Number.isNaN(minutes)
    ) {
        return null;
    }

    const localDate = new Date(year, month - 1, day, hours, minutes, 0, 0);
    if (Number.isNaN(localDate.getTime())) {
        return null;
    }

    // getTimezoneOffset returns minutes behind UTC (e.g. +180 for -03:00)
    const offsetMinutes = -localDate.getTimezoneOffset();
    const sign = offsetMinutes >= 0 ? '+' : '-';
    const absOffset = Math.abs(offsetMinutes);
    const offsetHours = pad2(Math.floor(absOffset / 60));
    const offsetMins = pad2(absOffset % 60);

    return `${dateStr}T${pad2(hours)}:${pad2(minutes)}:00${sign}${offsetHours}:${offsetMins}`;
};

const currentIsoTimestamp = computed(() => {
    if (props.movimiento) {
        return props.movimiento.created_at;
    }
    if (props.cobro) {
        return props.cobro.fecha_cobro || props.cobro.created_at;
    }
    return null;
});

watch(
    () => [props.show, props.movimiento?.id, props.cobro?.id],
    ([isOpen]) => {
        if (!isOpen) {
            return;
        }
        const { date, time } = toLocalDateAndTime(currentIsoTimestamp.value);
        fechaInput.value = date;
        horaInput.value = time;
        localValidationError.value = '';
        form.reset();
        form.clearErrors();
    },
    { immediate: true }
);

const formatGs = (amount: number | string | null | undefined) => {
    return new Intl.NumberFormat('es-PY', {
        style: 'currency',
        currency: 'PYG',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));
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

const metodoPagoLabel = (metodo: string | null | undefined) => {
    switch (metodo) {
        case 'efectivo':
            return 'Efectivo';
        case 'transferencia':
            return 'Transferencia';
        case 'pos_debito':
            return 'POS Débito';
        case 'pos_credito':
            return 'POS Crédito';
        case 'qr':
            return 'Pago QR';
        case 'cheque':
            return 'Cheque';
        case 'mixto':
            return 'Mixto';
        default:
            return metodo ? metodo.replace(/_/g, ' ') : '-';
    }
};

const saleItems = computed<MovimientoCajaItemResumen[]>(() => {
    if (props.movimiento?.cobro_referencia?.items) {
        return props.movimiento.cobro_referencia.items;
    }
    if (props.cobro?.imputaciones) {
        const seenOrdenIds = new Set<number>();
        const list: MovimientoCajaItemResumen[] = [];
        for (const imp of props.cobro.imputaciones) {
            if (!imp.orden || seenOrdenIds.has(imp.orden.id)) {
                continue;
            }
            seenOrdenIds.add(imp.orden.id);
            for (const item of imp.orden.items || []) {
                list.push({
                    descripcion: item.descripcion_historica,
                    tipo_item: String(item.tipo_item),
                    cantidad: Number(item.cantidad),
                    precio_unitario: Number(item.precio_final_unitario),
                    subtotal: Number(item.subtotal_bruto),
                });
            }
        }
        return list;
    }
    return [];
});

const saleInfo = computed(() => {
    if (props.movimiento?.cobro_referencia) {
        return {
            cobroId: props.movimiento.cobro_referencia.id,
            numeroRecibo: props.movimiento.cobro_referencia.numero_recibo,
            estado: props.movimiento.cobro_referencia.estado,
            clienteNombre: props.movimiento.cobro_referencia.cliente_nombre,
            numerosOrden: props.movimiento.cobro_referencia.numeros_orden,
            vehiculos: props.movimiento.cobro_referencia.vehiculos || [],
            metodos: props.movimiento.cobro_referencia.metodos || [],
            tieneFactura: Boolean(props.movimiento.cobro_referencia.tiene_factura),
            facturas: props.movimiento.cobro_referencia.facturas || [],
        };
    }

    if (props.cobro) {
        const ordenes = (props.cobro.imputaciones || [])
            .map(i => i.orden)
            .filter((o): o is NonNullable<typeof o> => Boolean(o));
        const uniqueOrdenes = Array.from(new Map(ordenes.map(o => [o.id, o])).values());
        const vehiculos = uniqueOrdenes
            .map(o => o.vehiculo)
            .filter((v): v is NonNullable<typeof v> => Boolean(v));
        const uniqueVehiculos = Array.from(new Map(vehiculos.map(v => [v.id, v])).values()).map(v => ({
            patente: v.patente,
            modelo: v.modelo,
        }));
        const facturas = (props.cobro.imputaciones || [])
            .map(i => i.factura)
            .filter((f): f is NonNullable<typeof f> => Boolean(f))
            .map(f => ({
                numero: `${f.establecimiento}-${f.punto_expedicion}-${f.numero_factura}`,
                estado: String(f.estado),
            }));

        return {
            cobroId: props.cobro.id,
            numeroRecibo: props.cobro.numero_recibo,
            estado: props.cobro.estado,
            clienteNombre: props.cobro.cliente?.nombre_razon_social || 'Consumidor Final',
            numerosOrden: uniqueOrdenes.map(o => o.numero_orden),
            vehiculos: uniqueVehiculos,
            metodos: (props.cobro.metodos || []).map(m => ({
                metodo_pago: m.metodo_pago,
                monto: Number(m.monto),
                referencia_comprobante: m.referencia_comprobante,
            })),
            tieneFactura: facturas.some(f => f.estado !== 'anulada'),
            facturas,
        };
    }

    return null;
});

const modalTitle = computed(() => {
    if (props.movimiento) {
        return saleInfo.value
            ? `Detalles de Movimiento · ${saleInfo.value.numeroRecibo}`
            : 'Detalles de Movimiento de Caja';
    }
    if (props.cobro) {
        return `Detalles de Venta · ${props.cobro.numero_recibo}`;
    }
    return 'Detalles';
});

const submitDateUpdate = () => {
    localValidationError.value = '';
    const isoValue = toLocalIsoWithOffset(fechaInput.value, horaInput.value);

    if (!isoValue) {
        localValidationError.value = 'Debe seleccionar una fecha y hora válidas.';
        return;
    }

    if (new Date(isoValue).getTime() > Date.now()) {
        localValidationError.value = 'La fecha y hora no pueden ser posteriores al momento actual.';
        return;
    }

    form.fecha_hora = isoValue;

    const targetUrl = props.movimiento
        ? updateMovementDate.url(props.movimiento.id)
        : props.cobro
          ? updateSaleDate.url(props.cobro.id)
          : null;

    if (!targetUrl) {
        return;
    }

    form.patch(targetUrl, {
        preserveScroll: true,
        onSuccess: () => {
            emit('updated');
            emit('close');
        },
    });
};
</script>

<template>
    <Modal :show="show" :title="modalTitle" max-width="2xl" @close="emit('close')">
        <div v-if="movimiento || cobro" class="space-y-5">
            <!-- Resumen Principal -->
            <div class="grid grid-cols-1 gap-3 rounded-xl border border-[#E5E5E5] bg-[#FAFAFA] p-4 sm:grid-cols-2">
                <div>
                    <span class="block text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                        Fecha y Hora Registrada
                    </span>
                    <span class="mt-0.5 block text-sm font-bold text-[#1A1A1A]">
                        {{ formatDateTime(currentIsoTimestamp) }}
                    </span>
                </div>

                <div>
                    <span class="block text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                        Monto
                    </span>
                    <span
                        class="mt-0.5 block text-sm font-bold"
                        :class="
                            movimiento
                                ? movimiento.tipo === 'ingreso'
                                    ? 'text-emerald-600'
                                    : 'text-red-600'
                                : cobro?.estado === 'anulado'
                                  ? 'text-red-500 line-through'
                                  : 'text-[#1A1A1A]'
                        "
                    >
                        <template v-if="movimiento">
                            {{ movimiento.tipo === 'ingreso' ? '+' : '-' }} {{ formatGs(movimiento.monto) }}
                        </template>
                        <template v-else-if="cobro">
                            {{ formatGs(cobro.monto_total_cobrado) }}
                        </template>
                    </span>
                </div>

                <div v-if="movimiento">
                    <span class="block text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                        Tipo y Categoría
                    </span>
                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                        <span
                            :class="[
                                'rounded px-2 py-0.5 text-[10px] font-bold uppercase',
                                movimiento.tipo === 'ingreso' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800',
                            ]"
                        >
                            {{ movimiento.tipo === 'ingreso' ? 'Ingreso' : 'Salida' }}
                        </span>
                        <span class="text-xs font-medium text-[#1A1A1A] capitalize">
                            {{ movimiento.categoria_movimiento.replace(/_/g, ' ') }}
                        </span>
                    </div>
                </div>

                <div>
                    <span class="block text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                        Caja / Registrado por
                    </span>
                    <span class="mt-0.5 block text-xs font-medium text-[#1A1A1A]">
                        {{
                            movimiento?.sesion_caja?.caja?.nombre ||
                            cobro?.sesion_caja?.caja?.nombre ||
                            'Caja'
                        }}
                        ·
                        {{ movimiento?.creator?.name || cobro?.creator?.name || 'Sistema' }}
                    </span>
                </div>

                <div v-if="movimiento" class="sm:col-span-2">
                    <span class="block text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                        Concepto
                    </span>
                    <p class="mt-0.5 text-xs font-medium text-[#1A1A1A]">
                        {{ movimiento.concepto }}
                    </p>
                </div>
            </div>

            <!-- Detalle de Venta / Cobro asociado -->
            <div v-if="saleInfo" class="space-y-3 rounded-xl border border-[#E5E5E5] bg-white p-4">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#E5E5E5] pb-2.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded bg-[#221BE7]/10 px-2.5 py-1 font-mono text-xs font-bold text-[#221BE7]">
                            Recibo {{ saleInfo.numeroRecibo }}
                        </span>
                        <span
                            v-for="numOrd in saleInfo.numerosOrden"
                            :key="numOrd"
                            class="rounded bg-neutral-100 px-2 py-0.5 font-mono text-xs font-semibold text-[#1A1A1A]"
                        >
                            Orden #{{ numOrd }}
                        </span>
                        <span
                            class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                            :class="saleInfo.estado === 'anulado' ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700'"
                        >
                            {{ saleInfo.estado === 'anulado' ? 'Anulado' : 'Confirmado' }}
                        </span>
                    </div>

                    <Link
                        :href="`/caja/cobros/${saleInfo.cobroId}/recibo`"
                        target="_blank"
                        class="inline-flex items-center gap-1 rounded-lg border border-[#E5E5E5] px-2.5 py-1 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                    >
                        <AppIcon name="file-text" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                        <span>Ver Recibo</span>
                    </Link>
                </div>

                <div class="grid grid-cols-1 gap-3 text-xs sm:grid-cols-2">
                    <div>
                        <span class="font-semibold text-[#757575]">Cliente:</span>
                        <span class="ml-1 font-medium text-[#1A1A1A]">{{ saleInfo.clienteNombre }}</span>
                    </div>
                    <div v-if="saleInfo.vehiculos.length > 0">
                        <span class="font-semibold text-[#757575]">Vehículo:</span>
                        <span
                            v-for="(veh, idx) in saleInfo.vehiculos"
                            :key="`${veh.patente}-${idx}`"
                            class="ml-1 inline-flex items-center gap-1 rounded bg-neutral-100 px-2 py-0.5 font-mono text-[11px] font-semibold text-[#1A1A1A]"
                        >
                            {{ veh.patente }}<template v-if="veh.modelo"> · {{ veh.modelo }}</template>
                        </span>
                    </div>
                </div>

                <!-- Métodos de Pago -->
                <div v-if="saleInfo.metodos.length > 0" class="flex flex-wrap items-center gap-1.5">
                    <span class="text-xs font-semibold text-[#757575]">Métodos:</span>
                    <span
                        v-for="(m, idx) in saleInfo.metodos"
                        :key="idx"
                        class="rounded bg-neutral-100 px-2 py-0.5 text-[11px] font-semibold text-neutral-800"
                    >
                        {{ metodoPagoLabel(m.metodo_pago) }}: {{ formatGs(m.monto) }}
                        <template v-if="m.referencia_comprobante">({{ m.referencia_comprobante }})</template>
                    </span>
                </div>

                <!-- Ítems vendidos -->
                <div v-if="saleItems.length > 0" class="overflow-hidden rounded-lg border border-[#E5E5E5]">
                    <div class="bg-[#F5F5F5] px-3 py-2 text-[11px] font-bold uppercase tracking-wider text-[#757575]">
                        Qué se vendió ({{ saleItems.length }} {{ saleItems.length === 1 ? 'ítem' : 'ítems' }})
                    </div>
                    <div class="max-h-52 overflow-y-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b border-[#E5E5E5] bg-white text-[11px] font-semibold text-[#757575]">
                                <tr>
                                    <th class="px-3 py-2">Producto / Servicio</th>
                                    <th class="px-3 py-2 text-right">Cant.</th>
                                    <th class="px-3 py-2 text-right">Precio Unit.</th>
                                    <th class="px-3 py-2 text-right">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr v-for="(item, idx) in saleItems" :key="idx">
                                    <td class="px-3 py-2 font-medium text-[#1A1A1A]">
                                        {{ item.descripcion }}
                                        <span class="ml-1 rounded bg-neutral-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-[#757575]">
                                            {{ item.tipo_item === 'producto' ? 'Prod.' : 'Serv.' }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 text-right tabular-nums text-[#757575]">
                                        {{ Number(item.cantidad) }}
                                    </td>
                                    <td class="px-3 py-2 text-right tabular-nums text-[#757575]">
                                        {{ formatGs(item.precio_unitario) }}
                                    </td>
                                    <td class="px-3 py-2 text-right font-semibold tabular-nums text-[#1A1A1A]">
                                        {{ formatGs(item.subtotal) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Sección Solo Admin: Modificar Fecha y Hora -->
            <form
                v-if="isAdmin"
                class="space-y-4 rounded-xl border border-[#221BE7]/25 bg-[#221BE7]/[0.03] p-4"
                @submit.prevent="submitDateUpdate"
            >
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <h4 class="flex items-center gap-1.5 text-sm font-bold text-[#1A1A1A]">
                            <AppIcon name="clock" class-name="h-4 w-4 text-[#221BE7]" />
                            <span>Modificar Fecha y Hora</span>
                        </h4>
                        <p class="mt-0.5 text-xs text-[#757575]">
                            Solo se permiten fechas y horas iguales o anteriores al momento actual. Los reportes se recalcularán con la nueva fecha y el cambio quedará en Auditoría.
                        </p>
                    </div>
                </div>

                <div
                    v-if="saleInfo?.tieneFactura"
                    class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-2.5 text-xs text-amber-800"
                >
                    <AppIcon name="alert-triangle" class-name="h-4 w-4 shrink-0 mt-0.5" />
                    <span>
                        Esta venta tiene factura legal emitida ({{ saleInfo.facturas.map(f => f.numero).join(', ') }}). Se actualizará la fecha del cobro/venta y reportes internos, pero la fecha fiscal del timbrado de la factura permanecerá intacta.
                    </span>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-[#1A1A1A]">
                            Nueva Fecha
                        </label>
                        <input
                            v-model="fechaInput"
                            type="date"
                            :max="todayDateStr"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-[#1A1A1A]">
                            Nueva Hora
                        </label>
                        <input
                            v-model="horaInput"
                            type="time"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-semibold text-[#1A1A1A]">
                        Motivo del ajuste (opcional, recomendado para Auditoría)
                    </label>
                    <input
                        v-model="form.motivo"
                        type="text"
                        maxlength="255"
                        placeholder="Ej: Venta realizada ayer que se registró hoy al cierre..."
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                    <p v-if="form.errors.motivo" class="mt-1 text-xs font-medium text-red-600">
                        {{ form.errors.motivo }}
                    </p>
                </div>

                <p v-if="localValidationError || form.errors.fecha_hora" class="text-xs font-semibold text-red-600">
                    {{ localValidationError || form.errors.fecha_hora }}
                </p>

                <div class="flex items-center justify-end gap-2 pt-1">
                    <button
                        type="button"
                        class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                        @click="emit('close')"
                    >
                        Cerrar
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1b15c2] disabled:opacity-50 transition-colors"
                    >
                        <AppIcon name="check" class-name="h-3.5 w-3.5" />
                        <span>{{ form.processing ? 'Guardando...' : 'Guardar nueva fecha y hora' }}</span>
                    </button>
                </div>
            </form>

            <!-- Footer de solo lectura si no es Admin -->
            <div v-else class="flex justify-end pt-1">
                <button
                    type="button"
                    class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                    @click="emit('close')"
                >
                    Cerrar
                </button>
            </div>
        </div>
    </Modal>
</template>
