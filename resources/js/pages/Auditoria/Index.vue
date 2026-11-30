<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { Auditoria, PaginatedData } from '../../types';

const props = defineProps<{
    auditorias: PaginatedData<Auditoria>;
    usuarios: Array<{ id: number; name: string }>;
    eventos: string[];
    modelos: Array<{ label: string; value: string }>;
    filtros: {
        evento: string;
        auditable_type: string;
        user_id: number | null;
        fecha_desde: string;
        fecha_hasta: string;
        search: string;
    };
}>();

const formFilters = ref({
    evento: props.filtros.evento || '',
    auditable_type: props.filtros.auditable_type || '',
    user_id: props.filtros.user_id !== null ? String(props.filtros.user_id) : '',
    fecha_desde: props.filtros.fecha_desde || '',
    fecha_hasta: props.filtros.fecha_hasta || '',
    search: props.filtros.search || '',
});

const isFilterActive = computed(() => {
    return Boolean(
        formFilters.value.evento ||
        formFilters.value.auditable_type ||
        formFilters.value.user_id ||
        formFilters.value.fecha_desde ||
        formFilters.value.fecha_hasta ||
        formFilters.value.search
    );
});

const applyFilters = () => {
    router.get('/auditorias', {
        evento: formFilters.value.evento || undefined,
        auditable_type: formFilters.value.auditable_type || undefined,
        user_id: formFilters.value.user_id ? Number(formFilters.value.user_id) : undefined,
        fecha_desde: formFilters.value.fecha_desde || undefined,
        fecha_hasta: formFilters.value.fecha_hasta || undefined,
        search: formFilters.value.search || undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
};

const resetFilters = () => {
    formFilters.value = {
        evento: '',
        auditable_type: '',
        user_id: '',
        fecha_desde: '',
        fecha_hasta: '',
        search: '',
    };
    applyFilters();
};

// Modal Diff Viewer
const selectedAuditoria = ref<Auditoria | null>(null);
const showRawJson = ref(false);

const openDiffModal = (item: Auditoria) => {
    selectedAuditoria.value = item;
    showRawJson.value = false;
};

const closeDiffModal = () => {
    selectedAuditoria.value = null;
    showRawJson.value = false;
};

const formatModelName = (fqcn: string): string => {
    const parts = fqcn.split('\\');
    const shortName = parts[parts.length - 1] || fqcn;
    const labels: Record<string, string> = {
        Orden: 'Orden de Trabajo',
        Factura: 'Factura',
        Cobro: 'Cobro de Caja',
        SesionCaja: 'Sesión de Caja',
        Producto: 'Producto / Cubierta',
        Compra: 'Compra de Stock',
        GastoOperativo: 'Gasto Operativo',
        LiquidacionSalario: 'Liquidación de Sueldo',
        Cliente: 'Cliente',
        Vehiculo: 'Vehículo',
        CatalogoServicio: 'Servicio',
        Empleado: 'Empleado',
    };
    return labels[shortName] || shortName;
};

const getEventBadgeClass = (evento: string): string => {
    switch (evento) {
        case 'creacion':
            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
        case 'actualizacion':
            return 'bg-indigo-50 text-[#221BE7] border-indigo-200';
        case 'anulacion':
            return 'bg-amber-50 text-amber-700 border-amber-300 font-semibold';
        case 'eliminacion':
            return 'bg-rose-50 text-rose-700 border-rose-200';
        default:
            return 'bg-gray-100 text-gray-700 border-gray-200';
    }
};

const getEventLabel = (evento: string): string => {
    switch (evento) {
        case 'creacion':
            return 'Creación';
        case 'actualizacion':
            return 'Modificación';
        case 'anulacion':
            return 'Anulación';
        case 'eliminacion':
            return 'Eliminación';
        default:
            return evento;
    }
};

const formatDate = (isoStr: string): string => {
    if (!isoStr) return '-';
    const date = new Date(isoStr);
    return date.toLocaleString('es-PY', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });
};

const formatValue = (val: unknown): string => {
    if (val === null || val === undefined) {
        return 'null';
    }
    if (typeof val === 'boolean') {
        return val ? 'Sí (true)' : 'No (false)';
    }
    if (typeof val === 'object') {
        return JSON.stringify(val);
    }
    return String(val);
};

// Computed diff list for the modal
const diffFields = computed(() => {
    if (!selectedAuditoria.value) return [];
    const prev = selectedAuditoria.value.valores_anteriores || {};
    const curr = selectedAuditoria.value.valores_nuevos || {};

    const allKeys = Array.from(new Set([...Object.keys(prev), ...Object.keys(curr)]));

    // Exclude internal timestamps if not altered meaningfully
    return allKeys
        .filter((k) => k !== 'updated_at')
        .map((key) => {
            const oldVal = prev[key];
            const newVal = curr[key];
            const isChanged = JSON.stringify(oldVal) !== JSON.stringify(newVal);
            return {
                field: key,
                oldValue: oldVal,
                newValue: newVal,
                isChanged,
            };
        });
});
</script>

<template>
    <AppLayout title="Auditoría del Sistema">
        <Head title="Auditoría del Sistema" />

        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                        Auditoría del Sistema
                    </h1>
                    <p class="text-sm text-[#757575]">
                        Trazabilidad inmutable de transacciones, anulaciones y cambios registrados en la base de datos.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                        Append-Only Activo
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-[#E5E5E5] bg-white px-3 py-1 text-xs font-medium text-[#757575]">
                        Total: {{ auditorias.total }} registros
                    </span>
                </div>
            </div>

            <!-- Filter Card -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5 shadow-sm">
                <form @submit.prevent="applyFilters" class="space-y-4">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-6">
                        <!-- Evento -->
                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Evento
                            </label>
                            <select
                                v-model="formFilters.evento"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                            >
                                <option value="">Todos los eventos</option>
                                <option v-for="ev in eventos" :key="ev" :value="ev">
                                    {{ getEventLabel(ev) }}
                                </option>
                            </select>
                        </div>

                        <!-- Entidad / Modelo -->
                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Módulo / Entidad
                            </label>
                            <select
                                v-model="formFilters.auditable_type"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                            >
                                <option value="">Todas las entidades</option>
                                <option v-for="m in modelos" :key="m.value" :value="m.value">
                                    {{ m.label }}
                                </option>
                            </select>
                        </div>

                        <!-- Usuario -->
                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Usuario
                            </label>
                            <select
                                v-model="formFilters.user_id"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                            >
                                <option value="">Todos los usuarios</option>
                                <option v-for="u in usuarios" :key="u.id" :value="String(u.id)">
                                    {{ u.name }}
                                </option>
                            </select>
                        </div>

                        <!-- Fecha Desde -->
                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Desde
                            </label>
                            <input
                                v-model="formFilters.fecha_desde"
                                type="date"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                            />
                        </div>

                        <!-- Fecha Hasta -->
                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Hasta
                            </label>
                            <input
                                v-model="formFilters.fecha_hasta"
                                type="date"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                            />
                        </div>

                        <!-- Búsqueda General -->
                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] mb-1">
                                Búsqueda (IP / ID)
                            </label>
                            <input
                                v-model="formFilters.search"
                                type="text"
                                placeholder="Ej: 192.168, 105..."
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none"
                            />
                        </div>
                    </div>

                    <!-- Botones de Acción -->
                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#E5E5E5]">
                        <button
                            v-if="isFilterActive"
                            type="button"
                            @click="resetFilters"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-medium text-[#757575] hover:bg-[#F5F5F5] transition-colors"
                        >
                            <AppIcon name="refresh-cw" class-name="h-3.5 w-3.5" />
                            <span>Limpiar Filtros</span>
                        </button>
                        <button
                            type="submit"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1a15ba] transition-colors"
                        >
                            <AppIcon name="filter" class-name="h-3.5 w-3.5" />
                            <span>Aplicar Filtros</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- Table Card -->
            <div class="rounded-2xl border border-[#E5E5E5] bg-white shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-xs font-bold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th class="px-5 py-3.5">Fecha y Hora</th>
                                <th class="px-5 py-3.5">Evento</th>
                                <th class="px-5 py-3.5">Entidad Afectada</th>
                                <th class="px-5 py-3.5">Usuario</th>
                                <th class="px-5 py-3.5">Origen / IP</th>
                                <th class="px-5 py-3.5">Detalle Rápido</th>
                                <th class="px-5 py-3.5 text-right">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5] text-[#1A1A1A]">
                            <tr
                                v-for="item in auditorias.data"
                                :key="item.id"
                                class="hover:bg-[#F5F5F5] transition-colors"
                            >
                                <!-- Fecha y Hora -->
                                <td class="whitespace-nowrap px-5 py-4 font-mono text-xs text-[#757575]">
                                    {{ formatDate(item.created_at) }}
                                </td>

                                <!-- Evento -->
                                <td class="whitespace-nowrap px-5 py-4">
                                    <span
                                        class="inline-flex items-center rounded-lg border px-2.5 py-1 text-xs font-medium capitalize"
                                        :class="getEventBadgeClass(item.evento)"
                                    >
                                        {{ getEventLabel(item.evento) }}
                                    </span>
                                </td>

                                <!-- Entidad Afectada -->
                                <td class="whitespace-nowrap px-5 py-4">
                                    <div class="font-medium text-[#1A1A1A]">
                                        {{ formatModelName(item.auditable_type) }}
                                    </div>
                                    <div class="text-xs text-[#757575] font-mono">
                                        ID #{{ item.auditable_id }}
                                    </div>
                                </td>

                                <!-- Usuario -->
                                <td class="whitespace-nowrap px-5 py-4">
                                    <div class="font-medium text-[#1A1A1A]">
                                        {{ item.user?.name || 'Sistema / Proceso' }}
                                    </div>
                                    <div class="text-xs text-[#757575]">
                                        {{ item.user?.email || 'N/A' }}
                                    </div>
                                </td>

                                <!-- Origen / IP -->
                                <td class="whitespace-nowrap px-5 py-4 font-mono text-xs text-[#757575]">
                                    <div>{{ item.ip_address || '127.0.0.1' }}</div>
                                    <div class="text-[10px] text-[#B1B1B1] truncate max-w-[140px]" :title="item.user_agent || ''">
                                        {{ item.user_agent ? item.user_agent.split(' ')[0] : 'Sistema' }}
                                    </div>
                                </td>

                                <!-- Detalle Rápido -->
                                <td class="px-5 py-4 text-xs">
                                    <div v-if="item.evento === 'anulacion'" class="text-amber-800">
                                        <span class="font-semibold">Motivo:</span>
                                        {{ item.valores_nuevos?.anulacion_motivo || item.valores_nuevos?.motivo || 'Anulación confirmada' }}
                                    </div>
                                    <div v-else-if="item.evento === 'creacion'" class="text-emerald-700">
                                        Registro inicial creado
                                    </div>
                                    <div v-else-if="item.evento === 'eliminacion'" class="text-rose-700">
                                        Registro eliminado del sistema
                                    </div>
                                    <div v-else class="text-[#757575]">
                                        {{ Object.keys(item.valores_nuevos || {}).length }} campos alterados
                                    </div>
                                </td>

                                <!-- Acción -->
                                <td class="whitespace-nowrap px-5 py-4 text-right">
                                    <button
                                        type="button"
                                        @click="openDiffModal(item)"
                                        class="inline-flex items-center gap-1.5 rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs font-semibold text-[#221BE7] hover:bg-[#F5F5F5] transition-colors"
                                    >
                                        <AppIcon name="eye" class-name="h-3.5 w-3.5" />
                                        <span>Inspeccionar</span>
                                    </button>
                                </td>
                            </tr>

                            <tr v-if="auditorias.data.length === 0">
                                <td colspan="7" class="px-5 py-12 text-center text-[#757575]">
                                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#F5F5F5] mb-3 text-[#B1B1B1]">
                                        <AppIcon name="shield" class-name="h-6 w-6" />
                                    </div>
                                    <p class="font-semibold text-[#1A1A1A]">No se encontraron registros de auditoría</p>
                                    <p class="text-xs mt-1">Ajuste los criterios del filtro de búsqueda.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer -->
                <div v-if="auditorias.links.length > 3" class="flex items-center justify-between border-t border-[#E5E5E5] px-5 py-4">
                    <div class="text-xs text-[#757575]">
                        Mostrando registros del {{ auditorias.from || 0 }} al {{ auditorias.to || 0 }} de {{ auditorias.total }}
                    </div>
                    <div class="flex items-center gap-1">
                        <template v-for="(link, i) in auditorias.links" :key="i">
                            <span
                                v-if="!link.url"
                                class="rounded-lg px-3 py-1.5 text-xs font-medium text-[#B1B1B1]"
                                v-html="link.label"
                            />
                            <button
                                v-else
                                type="button"
                                @click="router.get(link.url, {}, { preserveScroll: true, preserveState: true })"
                                class="rounded-lg px-3 py-1.5 text-xs font-medium transition-colors"
                                :class="[
                                    link.active
                                        ? 'bg-[#221BE7] text-white font-bold'
                                        : 'text-[#1A1A1A] hover:bg-[#F5F5F5] border border-[#E5E5E5]'
                                ]"
                                v-html="link.label"
                            />
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- Diff Viewer Modal -->
        <div
            v-if="selectedAuditoria"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        >
            <div class="relative w-full max-w-4xl rounded-2xl border border-[#E5E5E5] bg-white shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
                <!-- Modal Header -->
                <div class="flex items-center justify-between border-b border-[#E5E5E5] bg-[#F5F5F5] px-6 py-4">
                    <div class="flex items-center gap-3">
                        <span
                            class="inline-flex items-center rounded-lg border px-2.5 py-1 text-xs font-medium capitalize"
                            :class="getEventBadgeClass(selectedAuditoria.evento)"
                        >
                            {{ getEventLabel(selectedAuditoria.evento) }}
                        </span>
                        <div>
                            <h2 class="text-base font-bold text-[#1A1A1A]">
                                {{ formatModelName(selectedAuditoria.auditable_type) }} #{{ selectedAuditoria.auditable_id }}
                            </h2>
                            <p class="text-xs text-[#757575]">
                                Registrado el {{ formatDate(selectedAuditoria.created_at) }} por {{ selectedAuditoria.user?.name || 'Sistema' }}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="closeDiffModal"
                        class="rounded-xl p-1.5 text-[#757575] hover:bg-white hover:text-[#1A1A1A] transition-colors"
                    >
                        <AppIcon name="x" class-name="h-5 w-5" />
                    </button>
                </div>

                <!-- Modal Subhead Info -->
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 px-6 py-3 border-b border-[#E5E5E5] bg-white text-xs">
                    <div>
                        <span class="text-[#757575]">Usuario Responsable:</span>
                        <div class="font-semibold text-[#1A1A1A]">
                            {{ selectedAuditoria.user?.name || 'Sistema' }} ({{ selectedAuditoria.user?.rol || 'N/A' }})
                        </div>
                    </div>
                    <div>
                        <span class="text-[#757575]">Dirección IP:</span>
                        <div class="font-mono font-semibold text-[#1A1A1A]">
                            {{ selectedAuditoria.ip_address || '127.0.0.1' }}
                        </div>
                    </div>
                    <div>
                        <span class="text-[#757575]">ID Registro Auditoría:</span>
                        <div class="font-mono font-semibold text-[#1A1A1A]">
                            #{{ selectedAuditoria.id }}
                        </div>
                    </div>
                    <div class="flex items-center justify-end">
                        <button
                            type="button"
                            @click="showRawJson = !showRawJson"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-[#E5E5E5] px-3 py-1.5 text-xs font-medium text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                        >
                            <span>{{ showRawJson ? 'Ver Tabla Comparativa' : 'Ver JSON Raw' }}</span>
                        </button>
                    </div>
                </div>

                <!-- Anulación Banner if applicable -->
                <div
                    v-if="selectedAuditoria.evento === 'anulacion'"
                    class="mx-6 mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs"
                >
                    <div class="flex items-start gap-2.5">
                        <AppIcon name="alert-triangle" class-name="h-5 w-5 text-amber-700 shrink-0 mt-0.5" />
                        <div>
                            <p class="font-bold text-amber-900">Motivo de Anulación Registrado:</p>
                            <p class="mt-0.5 text-amber-800 text-sm">
                                "{{ selectedAuditoria.valores_nuevos?.anulacion_motivo || selectedAuditoria.valores_nuevos?.motivo || 'Sin motivo especificado' }}"
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Modal Body -->
                <div class="flex-1 overflow-y-auto p-6 space-y-4">
                    <!-- Raw JSON Viewer -->
                    <div v-if="showRawJson" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <h3 class="text-xs font-bold text-[#757575] uppercase mb-2">Valores Anteriores</h3>
                            <pre class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4 text-xs font-mono overflow-x-auto text-[#1A1A1A] max-h-96">{{ JSON.stringify(selectedAuditoria.valores_anteriores, null, 2) }}</pre>
                        </div>
                        <div>
                            <h3 class="text-xs font-bold text-[#757575] uppercase mb-2">Valores Nuevos</h3>
                            <pre class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4 text-xs font-mono overflow-x-auto text-[#1A1A1A] max-h-96">{{ JSON.stringify(selectedAuditoria.valores_nuevos, null, 2) }}</pre>
                        </div>
                    </div>

                    <!-- Structured Diff Table -->
                    <div v-else class="rounded-xl border border-[#E5E5E5] overflow-hidden">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] font-bold uppercase text-[#757575]">
                                <tr>
                                    <th class="px-4 py-2.5 w-1/4">Campo Modificado</th>
                                    <th class="px-4 py-2.5 w-3/8">Valor Anterior</th>
                                    <th class="px-4 py-2.5 w-3/8">Valor Nuevo</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5] font-mono">
                                <tr
                                    v-for="row in diffFields"
                                    :key="row.field"
                                    :class="row.isChanged ? 'bg-amber-50/50' : 'bg-white'"
                                >
                                    <td class="px-4 py-2 font-sans font-semibold text-[#1A1A1A]">
                                        <div class="flex items-center gap-1.5">
                                            <span v-if="row.isChanged" class="h-2 w-2 rounded-full bg-amber-500"></span>
                                            <span>{{ row.field }}</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-2 text-rose-700 bg-rose-50/30 break-all">
                                        {{ formatValue(row.oldValue) }}
                                    </td>
                                    <td class="px-4 py-2 text-emerald-700 bg-emerald-50/30 break-all">
                                        {{ formatValue(row.newValue) }}
                                    </td>
                                </tr>
                                <tr v-if="diffFields.length === 0">
                                    <td colspan="3" class="px-4 py-8 text-center text-[#757575] font-sans">
                                        No se registran cambios de campos para este evento.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="flex items-center justify-end border-t border-[#E5E5E5] bg-[#F5F5F5] px-6 py-3">
                    <button
                        type="button"
                        @click="closeDiffModal"
                        class="rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1a15ba] transition-colors"
                    >
                        Cerrar Visor
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
