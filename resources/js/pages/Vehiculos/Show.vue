<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { usePermissions } from '../../composables/usePermissions';
import type {
    Cliente,
    FotoHistorica,
    MantenimientoPreventivo,
    Marca,
    RepuestoCubiertaInstalada,
    ServicioResumen,
    TecnicoInterviniente,
    TimelineItem,
    Vehiculo,
    VehiculoMetricas,
} from '../../types';

const props = defineProps<{
    vehiculo: Vehiculo;
    metricas: VehiculoMetricas;
    mantenimiento_preventivo: MantenimientoPreventivo;
    timeline: TimelineItem[];
    repuestos_cubiertas: RepuestoCubiertaInstalada[];
    servicios_resumen: ServicioResumen[];
    galeria_fotos: FotoHistorica[];
    tecnicos: TecnicoInterviniente[];
    marcas: Marca[];
    clientes: Cliente[];
    mecanicos?: Cliente[];
}>();

const { canManageVehicles } = usePermissions();

// Active tab state
type TabKey = 'timeline' | 'mantenimiento' | 'repuestos' | 'fotos';
const activeTab = ref<TabKey>('timeline');

// Photo Lightbox modal
const selectedPhoto = ref<FotoHistorica | null>(null);
const openPhotoModal = (foto: FotoHistorica) => {
    selectedPhoto.value = foto;
};
const closePhotoModal = () => {
    selectedPhoto.value = null;
};

// Photo Gallery category filter
const photoCategoryFilter = ref<string>('todas');
const filteredPhotos = computed(() => {
    if (photoCategoryFilter.value === 'todas') {
        return props.galeria_fotos;
    }
    return props.galeria_fotos.filter((f) => f.categoria === photoCategoryFilter.value);
});

// Edit Vehicle Modal & Form State
const isEditModalOpen = ref(false);
const editForm = useForm({
    cliente_id: (props.vehiculo.cliente_id || '') as number | string,
    mecanico_id: (props.vehiculo.mecanico_id || '') as number | string,
    mecanico_nombre: props.vehiculo.mecanico_nombre || '',
    mecanico_telefono: props.vehiculo.mecanico_telefono || '',
    marca_id: props.vehiculo.marca_id || '',
    patente: props.vehiculo.patente,
    modelo: props.vehiculo.modelo,
    anio: props.vehiculo.anio,
    color: props.vehiculo.color || '',
    medida_cubierta_habitual: props.vehiculo.medida_cubierta_habitual || '',
    kilometraje_actual: props.vehiculo.kilometraje_actual,
    observaciones: props.vehiculo.observaciones || '',
});

const openEditModal = () => {
    editForm.clearErrors();
    editForm.cliente_id = props.vehiculo.cliente_id || '';
    editForm.mecanico_id = props.vehiculo.mecanico_id || '';
    editForm.mecanico_nombre = props.vehiculo.mecanico_nombre || '';
    editForm.mecanico_telefono = props.vehiculo.mecanico_telefono || '';
    editForm.marca_id = props.vehiculo.marca_id || '';
    editForm.patente = props.vehiculo.patente;
    editForm.modelo = props.vehiculo.modelo;
    editForm.anio = props.vehiculo.anio;
    editForm.color = props.vehiculo.color || '';
    editForm.medida_cubierta_habitual = props.vehiculo.medida_cubierta_habitual || '';
    editForm.kilometraje_actual = props.vehiculo.kilometraje_actual;
    editForm.observaciones = props.vehiculo.observaciones || '';
    isEditModalOpen.value = true;
};

const handleMecanicoSelect = (event: Event) => {
    const select = event.target as HTMLSelectElement;
    const mecanicoId = select.value;
    if (mecanicoId && props.mecanicos) {
        const found = props.mecanicos.find((m) => String(m.id) === String(mecanicoId));
        if (found) {
            editForm.mecanico_nombre = found.nombre_razon_social;
            if (found.telefono) {
                editForm.mecanico_telefono = found.telefono;
            }
        }
    }
};

const submitEdit = () => {
    editForm.put(`/vehiculos/${props.vehiculo.id}`, {
        onSuccess: () => {
            isEditModalOpen.value = false;
        },
    });
};

// Formatters
const formatCurrency = (val: number | string | null | undefined): string => {
    if (val === null || val === undefined || val === '') return '₲ 0';
    return `₲ ${Number(val).toLocaleString('es-PY')}`;
};

const formatKm = (km: number | string | null | undefined): string => {
    if (km === null || km === undefined || km === '') return '0 Km';
    return `${Number(km).toLocaleString('es-PY')} Km`;
};

// Alignment display helper
const hasAlignmentValues = (val: Record<string, unknown> | null | undefined): boolean => {
    return Boolean(val && typeof val === 'object' && Object.keys(val).length > 0);
};

// WhatsApp text editable state
const customWhatsAppMessage = ref(props.mantenimiento_preventivo.whatsapp_mensaje);
const liveWhatsAppUrl = computed(() => {
    const telefono = props.vehiculo.cliente?.telefono?.replace(/[^0-9]/g, '') || '';
    if (!telefono) return null;
    let cleanPhone = telefono;
    if (!cleanPhone.startsWith('595')) {
        if (cleanPhone.startsWith('0')) {
            cleanPhone = '595' + cleanPhone.substring(1);
        }
    }
    return `https://wa.me/${cleanPhone}?text=${encodeURIComponent(customWhatsAppMessage.value)}`;
});
</script>

<template>
    <AppLayout>
        <Head :title="`Ficha Clínica - ${vehiculo.patente} (${vehiculo.modelo})`" />

        <div class="space-y-6 pb-12">
            <!-- Breadcrumb Navigation -->
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex items-center gap-2 text-sm text-[#757575]">
                    <Link href="/vehiculos" class="hover:text-[#221BE7] hover:underline flex items-center gap-1 font-medium transition-colors">
                        <AppIcon name="arrow-left" class-name="h-4 w-4" />
                        <span>Flota de Vehículos</span>
                    </Link>
                    <span>/</span>
                    <span class="font-semibold text-[#1A1A1A]">Ficha Clínica e Historial</span>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <!-- WhatsApp Reminder Link -->
                    <a
                        v-if="mantenimiento_preventivo.whatsapp_url"
                        :href="mantenimiento_preventivo.whatsapp_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-[#25D366]/40 bg-[#25D366]/10 px-3.5 py-2.5 text-xs font-semibold text-[#128C7E] transition-colors hover:bg-[#25D366]/20"
                        title="Enviar recordatorio preventivo al cliente vía WhatsApp"
                    >
                        <AppIcon name="phone" class-name="h-4 w-4 text-[#128C7E]" />
                        <span>Aviso WhatsApp</span>
                    </a>

                    <!-- Edit Vehicle Button -->
                    <button
                        v-if="canManageVehicles"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2.5 text-xs font-semibold text-[#1A1A1A] transition-colors hover:bg-[#F5F5F5]"
                        @click="openEditModal"
                    >
                        <AppIcon name="edit" class-name="h-4 w-4 text-[#757575]" />
                        <span>Editar Rodado</span>
                    </button>

                    <!-- New Work Order Button -->
                    <Link
                        :href="vehiculo.cliente_id ? `/taller/crear?vehiculo_id=${vehiculo.id}&cliente_id=${vehiculo.cliente_id}` : `/taller/crear?vehiculo_id=${vehiculo.id}`"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-semibold text-white transition-colors hover:bg-[#1a14b8] shadow-sm"
                    >
                        <AppIcon name="plus" class-name="h-4 w-4" />
                        <span>Nueva Orden de Taller</span>
                    </Link>
                </div>
            </div>

            <!-- Vehicle Header & Identification Card -->
            <div class="overflow-hidden rounded-2xl border border-[#E5E5E5] bg-white p-6 shadow-sm">
                <div class="flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
                    <!-- Left: Identity & Specs -->
                    <div class="flex flex-col sm:flex-row items-start sm:items-center gap-4">
                        <!-- License Plate Emblem (Official Styling) -->
                        <div class="inline-flex flex-col items-center justify-center rounded-xl border-2 border-[#1A1A1A] bg-white px-4 py-2 shadow-sm min-w-[140px]">
                            <span class="text-[9px] font-bold uppercase tracking-widest text-[#757575]">PARAGUAY</span>
                            <span class="font-mono text-2xl font-black tracking-widest text-[#1A1A1A]">
                                {{ vehiculo.patente }}
                            </span>
                        </div>

                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h1 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                                    {{ vehiculo.marca?.nombre || '' }} {{ vehiculo.modelo }}
                                </h1>
                                <span v-if="vehiculo.anio" class="rounded-lg bg-[#F5F5F5] px-2 py-0.5 text-xs font-semibold text-[#757575]">
                                    Año {{ vehiculo.anio }}
                                </span>
                                <span v-if="vehiculo.color" class="rounded-lg bg-[#F5F5F5] px-2 py-0.5 text-xs font-semibold text-[#757575]">
                                    Color {{ vehiculo.color }}
                                </span>
                            </div>

                            <!-- Meta details row -->
                            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-[#757575]">
                                <div class="flex items-center gap-1.5">
                                    <AppIcon name="user" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                                    <span>Dueño:</span>
                                    <Link
                                        v-if="vehiculo.cliente"
                                        :href="`/clientes/${vehiculo.cliente.id}`"
                                        class="font-semibold text-[#1A1A1A] hover:text-[#221BE7] hover:underline"
                                    >
                                        {{ vehiculo.cliente.nombre_razon_social }}
                                    </Link>
                                    <span v-else class="italic text-[#757575]">Sin titular</span>
                                </div>

                                <div v-if="vehiculo.mecanico || vehiculo.mecanico_nombre" class="flex items-center gap-1.5">
                                    <AppIcon name="wrench" class-name="h-3.5 w-3.5 text-[#757575]" />
                                    <span>Taller/Mecánico:</span>
                                    <span class="font-semibold text-[#1A1A1A]">
                                        {{ vehiculo.mecanico?.nombre_razon_social || vehiculo.mecanico_nombre }}
                                    </span>
                                    <span v-if="vehiculo.mecanico_telefono" class="text-[#757575]">
                                        ({{ vehiculo.mecanico_telefono }})
                                    </span>
                                </div>

                                <div v-if="vehiculo.medida_cubierta_habitual" class="flex items-center gap-1.5">
                                    <AppIcon name="tag" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                                    <span>Medida Habitual:</span>
                                    <span class="font-mono font-bold text-[#221BE7]">
                                        {{ vehiculo.medida_cubierta_habitual }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right: Maintenance Status Pill -->
                    <div class="flex flex-col sm:items-end gap-1.5">
                        <div
                            class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-xs font-bold border"
                            :class="{
                                'bg-red-50 text-red-700 border-red-200': mantenimiento_preventivo.estado === 'vencido',
                                'bg-amber-50 text-amber-800 border-amber-200': mantenimiento_preventivo.estado === 'proximo',
                                'bg-emerald-50 text-emerald-700 border-emerald-200': mantenimiento_preventivo.estado === 'al_dia',
                                'bg-[#F5F5F5] text-[#757575] border-[#E5E5E5]': mantenimiento_preventivo.estado === 'sin_historial',
                            }"
                        >
                            <AppIcon
                                v-if="mantenimiento_preventivo.estado === 'vencido'"
                                name="alert-triangle"
                                class-name="h-4 w-4 text-red-600"
                            />
                            <AppIcon
                                v-else-if="mantenimiento_preventivo.estado === 'proximo'"
                                name="alert-circle"
                                class-name="h-4 w-4 text-amber-600"
                            />
                            <AppIcon
                                v-else-if="mantenimiento_preventivo.estado === 'al_dia'"
                                name="check"
                                class-name="h-4 w-4 text-emerald-600"
                            />
                            <AppIcon
                                v-else
                                name="clock"
                                class-name="h-4 w-4 text-[#757575]"
                            />
                            <span>{{ mantenimiento_preventivo.titulo }}</span>
                        </div>

                        <p class="text-[11px] text-[#757575] max-w-sm sm:text-right">
                            {{ mantenimiento_preventivo.mensaje }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Clinical KPI Summary Cards -->
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <!-- KPI 1: Workshop Visits -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Visitas a Taller</span>
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#F5F5F5] text-[#221BE7]">
                            <AppIcon name="clipboard-list" class-name="h-5 w-5" />
                        </div>
                    </div>
                    <p class="mt-2 text-2xl font-bold text-[#1A1A1A]">{{ metricas.total_visitas }}</p>
                    <p class="text-xs text-[#757575] mt-0.5">
                        <span v-if="metricas.ultima_visita">Última: {{ metricas.ultima_visita }}</span>
                        <span v-else>Sin órdenes previas</span>
                    </p>
                </div>

                <!-- KPI 2: Current / Projected Odometer -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Odómetro Registrado</span>
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#F5F5F5] text-[#221BE7]">
                            <AppIcon name="car" class-name="h-5 w-5" />
                        </div>
                    </div>
                    <p class="mt-2 text-2xl font-bold font-mono text-[#221BE7]">
                        {{ formatKm(metricas.ultimo_kilometraje || vehiculo.kilometraje_actual) }}
                    </p>
                    <p class="text-xs text-[#757575] mt-0.5">
                        Tasa estimada: ~{{ metricas.promedio_km_mensual.toLocaleString('es-PY') }} km/mes
                    </p>
                </div>

                <!-- KPI 3: Total Invested -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Inversión Histórica</span>
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#F5F5F5] text-[#221BE7]">
                            <AppIcon name="dollar-sign" class-name="h-5 w-5" />
                        </div>
                    </div>
                    <p class="mt-2 text-2xl font-bold text-[#1A1A1A]">
                        {{ formatCurrency(metricas.inversion_total) }}
                    </p>
                    <p class="text-xs text-[#757575] mt-0.5">
                        En {{ metricas.total_ordenes_activas }} órdenes de trabajo
                    </p>
                </div>

                <!-- KPI 4: Tires & Services Installed -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#757575]">Cubiertas y Fotos</span>
                        <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#F5F5F5] text-[#221BE7]">
                            <AppIcon name="camera" class-name="h-5 w-5" />
                        </div>
                    </div>
                    <p class="mt-2 text-2xl font-bold text-[#1A1A1A]">
                        {{ metricas.total_cubiertas_instaladas }} <span class="text-sm font-normal text-[#757575]">neumáticos</span>
                    </p>
                    <p class="text-xs text-[#757575] mt-0.5">
                        {{ metricas.total_fotos }} fotos en historial
                    </p>
                </div>
            </div>

            <!-- Intelligent Preventive Maintenance Banner -->
            <div
                class="rounded-2xl border p-5 transition-all shadow-sm"
                :class="{
                    'bg-red-50/70 border-red-200 text-red-900': mantenimiento_preventivo.estado === 'vencido',
                    'bg-amber-50/70 border-amber-200 text-amber-900': mantenimiento_preventivo.estado === 'proximo',
                    'bg-emerald-50/70 border-emerald-200 text-emerald-900': mantenimiento_preventivo.estado === 'al_dia',
                    'bg-[#F5F5F5] border-[#E5E5E5] text-[#1A1A1A]': mantenimiento_preventivo.estado === 'sin_historial',
                }"
            >
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-white/80 border border-current">
                                Recomendación Técnica Automotriz
                            </span>
                            <span class="text-xs font-medium opacity-80">
                                Rotación y alineación recomendada cada 10.000 km
                            </span>
                        </div>
                        <h2 class="text-lg font-bold">
                            {{ mantenimiento_preventivo.titulo }}
                        </h2>
                        <p class="text-xs opacity-90 max-w-2xl leading-relaxed">
                            {{ mantenimiento_preventivo.mensaje }}
                        </p>
                    </div>

                    <!-- Preventive Metrics Badges -->
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="rounded-xl bg-white px-3.5 py-2 border border-[#E5E5E5] text-center shadow-xs">
                            <span class="block text-[10px] uppercase font-bold text-[#757575]">Próximo Control</span>
                            <span class="block text-sm font-bold font-mono text-[#221BE7]">
                                {{ formatKm(mantenimiento_preventivo.proximo_km) }}
                            </span>
                        </div>

                        <div
                            v-if="mantenimiento_preventivo.km_restantes !== null"
                            class="rounded-xl bg-white px-3.5 py-2 border border-[#E5E5E5] text-center shadow-xs"
                        >
                            <span class="block text-[10px] uppercase font-bold text-[#757575]">
                                {{ mantenimiento_preventivo.km_restantes <= 0 ? 'Exceso' : 'Restan' }}
                            </span>
                            <span
                                class="block text-sm font-bold font-mono"
                                :class="mantenimiento_preventivo.km_restantes <= 0 ? 'text-red-600' : 'text-[#1A1A1A]'"
                            >
                                {{ Math.abs(mantenimiento_preventivo.km_restantes).toLocaleString('es-PY') }} km
                            </span>
                        </div>

                        <div
                            v-if="mantenimiento_preventivo.proxima_fecha"
                            class="rounded-xl bg-white px-3.5 py-2 border border-[#E5E5E5] text-center shadow-xs"
                        >
                            <span class="block text-[10px] uppercase font-bold text-[#757575]">Fecha Límite</span>
                            <span class="block text-sm font-bold text-[#1A1A1A]">
                                {{ mantenimiento_preventivo.proxima_fecha }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tabbed Navigation Bar -->
            <div class="border-b border-[#E5E5E5]">
                <nav class="flex space-x-2 sm:space-x-4" aria-label="Tabs">
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 border-b-2 py-3 px-3 sm:px-4 text-sm font-semibold transition-colors"
                        :class="activeTab === 'timeline'
                            ? 'border-[#221BE7] text-[#221BE7]'
                            : 'border-transparent text-[#757575] hover:border-[#B1B1B1] hover:text-[#1A1A1A]'"
                        @click="activeTab = 'timeline'"
                    >
                        <AppIcon name="clock" class-name="h-4 w-4" />
                        <span>Línea de Tiempo Clínica</span>
                        <span class="rounded-full bg-[#F5F5F5] px-2 py-0.5 text-xs font-bold text-[#1A1A1A]">
                            {{ timeline.length }}
                        </span>
                    </button>

                    <button
                        type="button"
                        class="inline-flex items-center gap-2 border-b-2 py-3 px-3 sm:px-4 text-sm font-semibold transition-colors"
                        :class="activeTab === 'mantenimiento'
                            ? 'border-[#221BE7] text-[#221BE7]'
                            : 'border-transparent text-[#757575] hover:border-[#B1B1B1] hover:text-[#1A1A1A]'"
                        @click="activeTab = 'mantenimiento'"
                    >
                        <AppIcon name="wrench" class-name="h-4 w-4" />
                        <span>Mantenimiento Preventivo</span>
                        <span
                            v-if="mantenimiento_preventivo.estado === 'vencido' || mantenimiento_preventivo.estado === 'proximo'"
                            class="h-2 w-2 rounded-full"
                            :class="mantenimiento_preventivo.estado === 'vencido' ? 'bg-red-500' : 'bg-amber-500'"
                        />
                    </button>

                    <button
                        type="button"
                        class="inline-flex items-center gap-2 border-b-2 py-3 px-3 sm:px-4 text-sm font-semibold transition-colors"
                        :class="activeTab === 'repuestos'
                            ? 'border-[#221BE7] text-[#221BE7]'
                            : 'border-transparent text-[#757575] hover:border-[#B1B1B1] hover:text-[#1A1A1A]'"
                        @click="activeTab = 'repuestos'"
                    >
                        <AppIcon name="package" class-name="h-4 w-4" />
                        <span>Repuestos y Cubiertas</span>
                        <span class="rounded-full bg-[#F5F5F5] px-2 py-0.5 text-xs font-bold text-[#1A1A1A]">
                            {{ repuestos_cubiertas.length }}
                        </span>
                    </button>

                    <button
                        type="button"
                        class="inline-flex items-center gap-2 border-b-2 py-3 px-3 sm:px-4 text-sm font-semibold transition-colors"
                        :class="activeTab === 'fotos'
                            ? 'border-[#221BE7] text-[#221BE7]'
                            : 'border-transparent text-[#757575] hover:border-[#B1B1B1] hover:text-[#1A1A1A]'"
                        @click="activeTab = 'fotos'"
                    >
                        <AppIcon name="camera" class-name="h-4 w-4" />
                        <span>Galería de Fotos</span>
                        <span class="rounded-full bg-[#F5F5F5] px-2 py-0.5 text-xs font-bold text-[#1A1A1A]">
                            {{ galeria_fotos.length }}
                        </span>
                    </button>
                </nav>
            </div>

            <!-- TAB 1: Línea de Tiempo Clínica (Historial de Visitas) -->
            <div v-show="activeTab === 'timeline'" class="space-y-6">
                <div v-if="timeline.length === 0" class="rounded-2xl border border-[#E5E5E5] bg-white p-12 text-center shadow-sm">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-[#F5F5F5] text-[#B1B1B1]">
                        <AppIcon name="clock" class-name="h-7 w-7" />
                    </div>
                    <h3 class="mt-4 text-base font-bold text-[#1A1A1A]">Sin historial de servicios registrado</h3>
                    <p class="mt-1 text-xs text-[#757575] max-w-sm mx-auto">
                        Este vehículo aún no cuenta con órdenes de trabajo ingresadas en pista.
                    </p>
                    <div class="mt-6">
                        <Link
                            :href="vehiculo.cliente_id ? `/taller/crear?vehiculo_id=${vehiculo.id}&cliente_id=${vehiculo.cliente_id}` : `/taller/crear?vehiculo_id=${vehiculo.id}`"
                            class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2.5 text-xs font-semibold text-white transition-colors hover:bg-[#1a14b8]"
                        >
                            <AppIcon name="plus" class-name="h-4 w-4" />
                            <span>Crear Primera Orden de Taller</span>
                        </Link>
                    </div>
                </div>

                <!-- Vertical Timeline Tree -->
                <div v-else class="relative pl-6 sm:pl-8 space-y-8 before:absolute before:left-3 sm:before:left-4 before:top-3 before:bottom-3 before:w-0.5 before:bg-[#E5E5E5]">
                    <div
                        v-for="orden in timeline"
                        :key="orden.id"
                        class="relative rounded-2xl border border-[#E5E5E5] bg-white p-6 shadow-sm transition-all hover:border-[#B1B1B1]"
                    >
                        <!-- Timeline Point Bullet -->
                        <div
                            class="absolute -left-[31px] sm:-left-[39px] top-6 flex h-6 w-6 items-center justify-center rounded-full border-2 border-white bg-[#221BE7] text-white shadow-xs"
                        >
                            <AppIcon name="wrench" class-name="h-3 w-3" />
                        </div>

                        <!-- Order Header Row -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-[#E5E5E5] pb-4">
                            <div class="flex flex-wrap items-center gap-3">
                                <Link
                                    :href="`/taller/${orden.id}`"
                                    class="font-mono text-base font-bold text-[#221BE7] hover:underline flex items-center gap-1"
                                >
                                    <span>{{ orden.numero_orden }}</span>
                                    <AppIcon name="chevron-right" class-name="h-3.5 w-3.5" />
                                </Link>

                                <!-- Status Badge -->
                                <span
                                    class="rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize"
                                    :class="{
                                        'bg-amber-50 text-amber-700': orden.estado_operativo === 'en_proceso',
                                        'bg-purple-50 text-purple-700': orden.estado_operativo === 'finalizada_taller',
                                        'bg-emerald-50 text-emerald-700': orden.estado_operativo === 'completada',
                                        'bg-red-50 text-red-700': orden.estado_operativo === 'anulada',
                                    }"
                                >
                                    {{ orden.estado_operativo.replace('_', ' ') }}
                                </span>

                                <span class="text-xs text-[#757575]">
                                    {{ orden.fecha_emision }}
                                </span>
                            </div>

                            <div class="flex items-center gap-3">
                                <span class="text-sm font-bold font-mono text-[#1A1A1A]">
                                    {{ formatCurrency(orden.total_general) }}
                                </span>
                                <Link
                                    :href="`/taller/${orden.id}/imprimir`"
                                    target="_blank"
                                    class="rounded-lg p-1.5 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#221BE7] transition-colors"
                                    title="Imprimir Voucher de Ingreso / Taller"
                                >
                                    <AppIcon name="printer" class-name="h-4 w-4" />
                                </Link>
                            </div>
                        </div>

                        <!-- Technical Inspection Details -->
                        <div class="mt-4 grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                            <div class="rounded-xl bg-[#F5F5F5] p-3 space-y-1">
                                <span class="font-bold text-[#757575] uppercase text-[10px]">Kilometraje y Técnico</span>
                                <p class="text-[#1A1A1A]">
                                    Odómetro: <strong class="font-mono text-[#221BE7]">{{ formatKm(orden.kilometraje_ingreso) }}</strong>
                                </p>
                                <p class="text-[#1A1A1A]">
                                    Técnico a cargo:
                                    <strong>{{ orden.tecnico_principal?.nombre || 'No asignado' }}</strong>
                                    <span v-if="orden.tecnico_principal?.cargo" class="text-[11px] text-[#757575]">
                                        ({{ orden.tecnico_principal.cargo }})
                                    </span>
                                </p>
                            </div>

                            <div class="rounded-xl bg-[#F5F5F5] p-3 space-y-1 md:col-span-2">
                                <span class="font-bold text-[#757575] uppercase text-[10px]">Diagnóstico de Ingreso</span>
                                <p class="text-[#1A1A1A] line-clamp-2">
                                    {{ orden.diagnostico_ingreso || 'Sin diagnóstico registrado al ingreso.' }}
                                </p>
                                <p v-if="orden.trabajo_realizado" class="text-[#757575] pt-1 border-t border-[#E5E5E5] line-clamp-2">
                                    <strong>Trabajo finalizado:</strong> {{ orden.trabajo_realizado }}
                                </p>
                            </div>
                        </div>

                        <!-- Alignment Values (If performed) -->
                        <div
                            v-if="hasAlignmentValues(orden.valores_alineacion)"
                            class="mt-3 rounded-xl border border-[#ecebfe] bg-[#ecebfe]/30 p-3 text-xs"
                        >
                            <span class="font-bold text-[#221BE7] uppercase text-[10px] flex items-center gap-1 mb-2">
                                <AppIcon name="check" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                                <span>Cotas de Alineación 3D Registradas</span>
                            </span>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-[11px]">
                                <div
                                    v-for="(val, rueda) in (orden.valores_alineacion as Record<string, any>)"
                                    :key="rueda"
                                    class="rounded-lg bg-white p-2 border border-[#E5E5E5]"
                                >
                                    <span class="font-bold uppercase text-[10px] text-[#757575] block">{{ rueda }}</span>
                                    <span class="font-mono text-[#1A1A1A] text-xs">
                                        {{ typeof val === 'object' ? JSON.stringify(val) : val }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Items Breakdown (Products & Services) -->
                        <div class="mt-4">
                            <h4 class="text-xs font-bold uppercase tracking-wider text-[#757575] mb-2">
                                Ítems de la Orden ({{ orden.items.length }})
                            </h4>
                            <div class="overflow-x-auto rounded-xl border border-[#E5E5E5]">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-[#F5F5F5] text-[#757575] border-b border-[#E5E5E5]">
                                        <tr>
                                            <th class="px-4 py-2">Tipo</th>
                                            <th class="px-4 py-2">Descripción / Ítem</th>
                                            <th class="px-4 py-2">Técnico Ejecutor</th>
                                            <th class="px-4 py-2 text-right">Cant.</th>
                                            <th class="px-4 py-2 text-right">Precio</th>
                                            <th class="px-4 py-2 text-right">Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-[#E5E5E5]">
                                        <tr v-for="item in orden.items" :key="item.id">
                                            <td class="px-4 py-2">
                                                <span
                                                    class="inline-block rounded px-2 py-0.5 text-[10px] font-bold uppercase"
                                                    :class="item.tipo_item === 'producto' ? 'bg-[#ecebfe] text-[#221BE7]' : 'bg-[#F5F5F5] text-[#1A1A1A]'"
                                                >
                                                    {{ item.tipo_item }}
                                                </span>
                                            </td>
                                            <td class="px-4 py-2 font-medium text-[#1A1A1A]">
                                                <div>
                                                    <span>{{ item.nombre }}</span>
                                                    <span v-if="item.medida_cubierta" class="ml-1.5 font-mono font-bold text-[#221BE7]">
                                                        [{{ item.medida_cubierta }}]
                                                    </span>
                                                    <span v-if="item.marca" class="ml-1 text-[#757575]">
                                                        ({{ item.marca }})
                                                    </span>
                                                </div>
                                            </td>
                                            <td class="px-4 py-2 text-[#757575]">
                                                {{ item.tecnico?.nombre || '-' }}
                                            </td>
                                            <td class="px-4 py-2 text-right font-mono">{{ item.cantidad }}</td>
                                            <td class="px-4 py-2 text-right font-mono">{{ formatCurrency(item.precio_unitario) }}</td>
                                            <td class="px-4 py-2 text-right font-mono font-bold text-[#1A1A1A]">{{ formatCurrency(item.subtotal) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Photos in this order -->
                        <div v-if="orden.fotos && orden.fotos.length > 0" class="mt-4">
                            <h4 class="text-xs font-bold uppercase tracking-wider text-[#757575] mb-2 flex items-center gap-1.5">
                                <AppIcon name="camera" class-name="h-3.5 w-3.5 text-[#221BE7]" />
                                <span>Fotos de la Orden ({{ orden.fotos.length }})</span>
                            </h4>
                            <div class="grid grid-cols-2 sm:grid-cols-4 md:grid-cols-6 gap-2">
                                <button
                                    v-for="foto in orden.fotos"
                                    :key="foto.id"
                                    type="button"
                                    class="group relative aspect-square overflow-hidden rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] focus:outline-none focus:ring-2 focus:ring-[#221BE7]"
                                    @click="openPhotoModal(foto)"
                                >
                                    <img :src="foto.url" :alt="foto.nombre" class="h-full w-full object-cover transition-transform group-hover:scale-105" />
                                    <span class="absolute bottom-1 left-1 rounded bg-black/70 px-1.5 py-0.5 text-[9px] font-bold uppercase text-white">
                                        {{ foto.categoria }}
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 2: Mantenimiento Preventivo & Odómetro -->
            <div v-show="activeTab === 'mantenimiento'" class="space-y-6">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Left: Odometer analysis & projection -->
                    <div class="lg:col-span-2 space-y-6">
                        <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 shadow-sm space-y-4">
                            <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-3">
                                <div>
                                    <h3 class="text-base font-bold text-[#1A1A1A]">Diagnóstico y Estimación de Odómetro</h3>
                                    <p class="text-xs text-[#757575]">
                                        Proyección matemática según el intervalo histórico de visitas al taller.
                                    </p>
                                </div>
                                <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#ecebfe] text-[#221BE7]">
                                    <AppIcon name="trending-up" class-name="h-5 w-5" />
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                <div class="rounded-xl bg-[#F5F5F5] p-4 text-center">
                                    <span class="text-xs font-bold text-[#757575] uppercase">Último Odo Registrado</span>
                                    <p class="text-xl font-bold font-mono text-[#1A1A1A] mt-1">
                                        {{ formatKm(metricas.ultimo_kilometraje || vehiculo.kilometraje_actual) }}
                                    </p>
                                    <span class="text-[11px] text-[#757575]">Fecha: {{ metricas.ultima_visita || 'N/D' }}</span>
                                </div>

                                <div class="rounded-xl bg-[#F5F5F5] p-4 text-center">
                                    <span class="text-xs font-bold text-[#757575] uppercase">Tasa Promedio Mensual</span>
                                    <p class="text-xl font-bold font-mono text-[#221BE7] mt-1">
                                        +{{ mantenimiento_preventivo.km_mensual_estimado.toLocaleString('es-PY') }} km
                                    </p>
                                    <span class="text-[11px] text-[#757575]">~{{ mantenimiento_preventivo.km_diario_estimado }} km/día</span>
                                </div>

                                <div class="rounded-xl bg-[#F5F5F5] p-4 text-center">
                                    <span class="text-xs font-bold text-[#757575] uppercase">Km Estimado Hoy</span>
                                    <p class="text-xl font-bold font-mono text-[#1A1A1A] mt-1">
                                        {{ formatKm(metricas.kilometraje_actual_estimado) }}
                                    </p>
                                    <span class="text-[11px] text-[#757575]">Proyección actual</span>
                                </div>
                            </div>

                            <!-- Next service milestones -->
                            <div class="mt-4 pt-4 border-t border-[#E5E5E5] space-y-3">
                                <h4 class="text-xs font-bold uppercase tracking-wider text-[#757575]">
                                    Próximos Hitos de Rotación y Mantenimiento
                                </h4>
                                <div class="space-y-2">
                                    <div class="flex items-center justify-between p-3 rounded-xl border border-[#E5E5E5] bg-[#F5F5F5]/60 text-xs">
                                        <div class="flex items-center gap-2">
                                            <span class="h-2.5 w-2.5 rounded-full bg-[#221BE7]" />
                                            <span class="font-bold text-[#1A1A1A]">Próximo Servicio Oficial</span>
                                            <span class="text-[#757575]">(Rotación + Balanceo 4R + Alineación)</span>
                                        </div>
                                        <span class="font-mono font-bold text-[#221BE7]">
                                            {{ formatKm(mantenimiento_preventivo.proximo_km) }}
                                        </span>
                                    </div>

                                    <div
                                        v-if="mantenimiento_preventivo.proximo_km"
                                        class="flex items-center justify-between p-3 rounded-xl border border-[#E5E5E5] bg-white text-xs"
                                    >
                                        <div class="flex items-center gap-2">
                                            <span class="h-2.5 w-2.5 rounded-full bg-[#B1B1B1]" />
                                            <span class="text-[#757575]">Siguiente Ciclo (+20.000 Km)</span>
                                        </div>
                                        <span class="font-mono text-[#757575]">
                                            {{ formatKm(mantenimiento_preventivo.proximo_km + 10000) }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Suggested checklist -->
                            <div class="mt-4 pt-4 border-t border-[#E5E5E5] space-y-2">
                                <h4 class="text-xs font-bold uppercase tracking-wider text-[#757575]">
                                    Checklist Sugerido para la Próxima Visita
                                </h4>
                                <ul class="space-y-2 text-xs text-[#1A1A1A]">
                                    <li
                                        v-for="(sug, idx) in mantenimiento_preventivo.servicios_sugeridos"
                                        :key="idx"
                                        class="flex items-start gap-2"
                                    >
                                        <AppIcon name="check" class-name="h-4 w-4 text-emerald-600 shrink-0 mt-0.5" />
                                        <span>{{ sug }}</span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <!-- Right: WhatsApp Reminder Assistant -->
                    <div class="space-y-6">
                        <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 shadow-sm space-y-4">
                            <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-3">
                                <div>
                                    <h3 class="text-base font-bold text-[#1A1A1A]">Asistente WhatsApp</h3>
                                    <p class="text-xs text-[#757575]">Notificación directa al dueño</p>
                                </div>
                                <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#25D366]/10 text-[#128C7E]">
                                    <AppIcon name="phone" class-name="h-5 w-5" />
                                </div>
                            </div>

                            <div class="text-xs text-[#757575] space-y-1">
                                <p><strong>Destinatario:</strong> {{ vehiculo.cliente?.nombre_razon_social }}</p>
                                <p><strong>Teléfono:</strong> {{ vehiculo.cliente?.telefono || 'No registrado' }}</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-[#757575] uppercase mb-1">
                                    Mensaje a enviar:
                                </label>
                                <textarea
                                    v-model="customWhatsAppMessage"
                                    rows="8"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                            </div>

                            <a
                                v-if="liveWhatsAppUrl"
                                :href="liveWhatsAppUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#25D366] px-4 py-3 text-xs font-bold text-white transition-colors hover:bg-[#1ebe5b] shadow-xs"
                            >
                                <AppIcon name="phone" class-name="h-4 w-4" />
                                <span>Enviar Aviso por WhatsApp</span>
                            </a>
                            <div v-else class="rounded-xl bg-amber-50 p-3 text-xs text-amber-800 border border-amber-200">
                                El cliente no posee un teléfono celular registrado en su ficha.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 3: Repuestos y Cubiertas Instaladas -->
            <div v-show="activeTab === 'repuestos'" class="space-y-6">
                <!-- Tires installed section -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 shadow-sm space-y-4">
                    <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-3">
                        <div>
                            <h3 class="text-base font-bold text-[#1A1A1A]">Historial de Cubiertas y Neumáticos Nuevos</h3>
                            <p class="text-xs text-[#757575]">
                                Registro de todas las cubiertas instaladas en el rodado con marcas y fechas.
                            </p>
                        </div>
                        <span class="rounded-full bg-[#ecebfe] px-3 py-1 text-xs font-bold text-[#221BE7]">
                            Total: {{ metricas.total_cubiertas_instaladas }} Neumáticos
                        </span>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-[#E5E5E5]">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-[#F5F5F5] text-[#757575] border-b border-[#E5E5E5]">
                                <tr>
                                    <th class="px-4 py-3">Tipo / Producto</th>
                                    <th class="px-4 py-3">Medida de Cubierta</th>
                                    <th class="px-4 py-3">Marca</th>
                                    <th class="px-4 py-3">SKU</th>
                                    <th class="px-4 py-3 text-right">Cant. Total</th>
                                    <th class="px-4 py-3 text-right">Total Invertido</th>
                                    <th class="px-4 py-3">Última Colocación</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="rep in repuestos_cubiertas"
                                    :key="rep.producto_id"
                                    class="transition-colors hover:bg-[#F5F5F5]/60"
                                >
                                    <td class="px-4 py-3 font-semibold text-[#1A1A1A]">
                                        <div class="flex items-center gap-2">
                                            <span
                                                class="rounded px-2 py-0.5 text-[10px] font-bold uppercase"
                                                :class="rep.es_cubierta ? 'bg-[#ecebfe] text-[#221BE7]' : 'bg-[#F5F5F5] text-[#757575]'"
                                            >
                                                {{ rep.es_cubierta ? 'Neumático' : 'Repuesto' }}
                                            </span>
                                            <span>{{ rep.nombre }}</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 font-mono font-bold text-[#221BE7]">
                                        {{ rep.medida_cubierta || '-' }}
                                    </td>
                                    <td class="px-4 py-3 text-[#1A1A1A]">{{ rep.marca || '-' }}</td>
                                    <td class="px-4 py-3 font-mono text-[#757575]">{{ rep.codigo_sku || '-' }}</td>
                                    <td class="px-4 py-3 text-right font-mono font-bold text-[#1A1A1A]">
                                        {{ rep.cantidad_total }}
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono font-bold text-[#1A1A1A]">
                                        {{ formatCurrency(rep.total_invertido) }}
                                    </td>
                                    <td class="px-4 py-3 text-[#757575]">
                                        <Link :href="`/taller/${rep.ultima_orden_id}`" class="text-[#221BE7] hover:underline font-mono">
                                            {{ rep.ultima_orden }}
                                        </Link>
                                        <span class="ml-1 text-[11px]">({{ rep.ultima_fecha }})</span>
                                    </td>
                                </tr>

                                <tr v-if="repuestos_cubiertas.length === 0">
                                    <td colspan="7" class="px-4 py-8 text-center text-[#757575]">
                                        No se registran productos ni cubiertas instaladas en este vehículo aún.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Services summary table -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 shadow-sm space-y-4">
                    <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-3">
                        <div>
                            <h3 class="text-base font-bold text-[#1A1A1A]">Servicios de Taller Realizados</h3>
                            <p class="text-xs text-[#757575]">
                                Frecuencia acumulada de mano de obra técnica (alineaciones, balanceos, tren delantero).
                            </p>
                        </div>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-[#E5E5E5]">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-[#F5F5F5] text-[#757575] border-b border-[#E5E5E5]">
                                <tr>
                                    <th class="px-4 py-3">Código</th>
                                    <th class="px-4 py-3">Servicio</th>
                                    <th class="px-4 py-3 text-right">Veces Realizado</th>
                                    <th class="px-4 py-3 text-right">Inversión Acumulada</th>
                                    <th class="px-4 py-3">Último Técnico Ejecutor</th>
                                    <th class="px-4 py-3">Última Vez</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="srv in servicios_resumen"
                                    :key="srv.servicio_id"
                                    class="transition-colors hover:bg-[#F5F5F5]/60"
                                >
                                    <td class="px-4 py-3 font-mono font-bold text-[#757575]">{{ srv.codigo || '-' }}</td>
                                    <td class="px-4 py-3 font-semibold text-[#1A1A1A]">{{ srv.nombre }}</td>
                                    <td class="px-4 py-3 text-right font-mono font-bold text-[#221BE7]">
                                        {{ srv.veces_realizado }}
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono font-bold text-[#1A1A1A]">
                                        {{ formatCurrency(srv.total_invertido) }}
                                    </td>
                                    <td class="px-4 py-3 text-[#1A1A1A]">{{ srv.ultimo_tecnico || '-' }}</td>
                                    <td class="px-4 py-3 text-[#757575]">
                                        <Link :href="`/taller/${srv.ultima_orden_id}`" class="text-[#221BE7] hover:underline font-mono">
                                            {{ srv.ultima_orden }}
                                        </Link>
                                        <span class="ml-1 text-[11px]">({{ srv.ultima_fecha }})</span>
                                    </td>
                                </tr>

                                <tr v-if="servicios_resumen.length === 0">
                                    <td colspan="6" class="px-4 py-8 text-center text-[#757575]">
                                        No hay servicios de taller registrados aún.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 4: Galería de Fotos Históricas -->
            <div v-show="activeTab === 'fotos'" class="space-y-6">
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-6 shadow-sm space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-[#E5E5E5] pb-4">
                        <div>
                            <h3 class="text-base font-bold text-[#1A1A1A]">Galería Fotográfica Histórica</h3>
                            <p class="text-xs text-[#757575]">
                                Registro visual de ingresos de pista, procesos de trabajo y egresos con rodado terminado.
                            </p>
                        </div>

                        <!-- Filter category buttons -->
                        <div class="inline-flex rounded-xl bg-[#F5F5F5] p-1 text-xs">
                            <button
                                type="button"
                                class="rounded-lg px-3 py-1 font-semibold transition-colors"
                                :class="photoCategoryFilter === 'todas' ? 'bg-white text-[#221BE7] shadow-xs' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                @click="photoCategoryFilter = 'todas'"
                            >
                                Todas ({{ galeria_fotos.length }})
                            </button>
                            <button
                                type="button"
                                class="rounded-lg px-3 py-1 font-semibold transition-colors"
                                :class="photoCategoryFilter === 'ingreso' ? 'bg-white text-[#221BE7] shadow-xs' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                @click="photoCategoryFilter = 'ingreso'"
                            >
                                Ingreso
                            </button>
                            <button
                                type="button"
                                class="rounded-lg px-3 py-1 font-semibold transition-colors"
                                :class="photoCategoryFilter === 'proceso' ? 'bg-white text-[#221BE7] shadow-xs' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                @click="photoCategoryFilter = 'proceso'"
                            >
                                Proceso
                            </button>
                            <button
                                type="button"
                                class="rounded-lg px-3 py-1 font-semibold transition-colors"
                                :class="photoCategoryFilter === 'egreso' ? 'bg-white text-[#221BE7] shadow-xs' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                @click="photoCategoryFilter = 'egreso'"
                            >
                                Egreso
                            </button>
                        </div>
                    </div>

                    <!-- Photo Grid -->
                    <div v-if="filteredPhotos.length > 0" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-3">
                        <div
                            v-for="foto in filteredPhotos"
                            :key="foto.id"
                            class="group relative aspect-square overflow-hidden rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] cursor-pointer shadow-xs transition-transform hover:-translate-y-0.5"
                            @click="openPhotoModal(foto)"
                        >
                            <img :src="foto.url" :alt="foto.nombre" class="h-full w-full object-cover transition-transform group-hover:scale-105" />
                            <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-transparent opacity-0 group-hover:opacity-100 transition-opacity p-2 flex flex-col justify-end text-white">
                                <span class="text-[10px] font-bold uppercase tracking-wider">{{ foto.categoria }}</span>
                                <span class="text-[10px] font-mono opacity-80">{{ foto.numero_orden }}</span>
                            </div>
                            <span class="absolute top-1.5 left-1.5 rounded bg-black/75 px-1.5 py-0.5 text-[9px] font-bold uppercase text-white">
                                {{ foto.categoria }}
                            </span>
                        </div>
                    </div>

                    <div v-else class="py-12 text-center text-xs text-[#757575]">
                        No se encontraron fotografías bajo esta categoría.
                    </div>
                </div>
            </div>
        </div>

        <!-- Lightbox Photo Modal -->
        <Modal :show="Boolean(selectedPhoto)" max-width="3xl" @close="closePhotoModal">
            <div v-if="selectedPhoto" class="space-y-4">
                <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-3">
                    <div>
                        <h3 class="text-sm font-bold text-[#1A1A1A] flex items-center gap-2">
                            <span class="rounded bg-[#221BE7] px-2 py-0.5 text-[10px] font-bold uppercase text-white">
                                {{ selectedPhoto.categoria }}
                            </span>
                            <span>{{ selectedPhoto.nombre }}</span>
                        </h3>
                        <p class="text-xs text-[#757575] mt-0.5">
                            Orden: <Link :href="`/taller/${selectedPhoto.orden_id}`" class="text-[#221BE7] font-mono hover:underline">{{ selectedPhoto.numero_orden }}</Link>
                            • Fecha: {{ selectedPhoto.fecha }} • Subido por: {{ selectedPhoto.creado_por }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1.5 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#1A1A1A]"
                        @click="closePhotoModal"
                    >
                        <AppIcon name="x" class-name="h-5 w-5" />
                    </button>
                </div>

                <div class="max-h-[70vh] overflow-hidden rounded-xl bg-black flex items-center justify-center">
                    <img :src="selectedPhoto.url" :alt="selectedPhoto.nombre" class="max-h-[70vh] w-auto object-contain" />
                </div>
            </div>
        </Modal>

        <!-- Edit Vehicle Modal -->
        <Modal :show="isEditModalOpen" title="Editar Datos del Vehículo" max-width="2xl" @close="isEditModalOpen = false">
            <form @submit.prevent="submitEdit" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <!-- Patente / Chapa -->
                    <div>
                        <label class="block text-xs font-bold text-[#757575] uppercase mb-1">
                            Chapa / Patente <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="editForm.patente"
                            type="text"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 font-mono text-sm uppercase text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="editForm.errors.patente" class="mt-1 text-xs text-red-600">
                            {{ editForm.errors.patente }}
                        </p>
                    </div>

                    <!-- Modelo -->
                    <div>
                        <label class="block text-xs font-bold text-[#757575] uppercase mb-1">
                            Modelo <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="editForm.modelo"
                            type="text"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="editForm.errors.modelo" class="mt-1 text-xs text-red-600">
                            {{ editForm.errors.modelo }}
                        </p>
                    </div>

                    <!-- Marca -->
                    <div>
                        <label class="block text-xs font-bold text-[#757575] uppercase mb-1">Marca</label>
                        <select
                            v-model="editForm.marca_id"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option value="">Seleccione marca...</option>
                            <option v-for="m in marcas" :key="m.id" :value="m.id">{{ m.nombre }}</option>
                        </select>
                    </div>

                    <!-- Dueño / Cliente -->
                    <div>
                        <label class="block text-xs font-bold text-[#757575] uppercase mb-1">
                            Dueño / Titular <span class="text-red-500">*</span>
                        </label>
                        <select
                            v-model="editForm.cliente_id"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option v-for="c in clientes" :key="c.id" :value="c.id">
                                {{ c.nombre_razon_social }} ({{ c.ruc_ci || 'S/D' }})
                            </option>
                        </select>
                        <p v-if="editForm.errors.cliente_id" class="mt-1 text-xs text-red-600">
                            {{ editForm.errors.cliente_id }}
                        </p>
                    </div>

                    <!-- Medida de cubierta habitual -->
                    <div>
                        <label class="block text-xs font-bold text-[#757575] uppercase mb-1">Medida Cubierta Habitual</label>
                        <input
                            v-model="editForm.medida_cubierta_habitual"
                            type="text"
                            placeholder="Ej: 265/65 R17"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 font-mono text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>

                    <!-- Kilometraje Actual -->
                    <div>
                        <label class="block text-xs font-bold text-[#757575] uppercase mb-1">Kilometraje Actual</label>
                        <input
                            v-model="editForm.kilometraje_actual"
                            type="number"
                            min="0"
                            placeholder="Ej: 125000"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 font-mono text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>

                    <!-- Año -->
                    <div>
                        <label class="block text-xs font-bold text-[#757575] uppercase mb-1">Año</label>
                        <input
                            v-model="editForm.anio"
                            type="number"
                            min="1950"
                            max="2030"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>

                    <!-- Color -->
                    <div>
                        <label class="block text-xs font-bold text-[#757575] uppercase mb-1">Color</label>
                        <input
                            v-model="editForm.color"
                            type="text"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>

                    <!-- Mecánico / Taller Externo -->
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-[#757575] uppercase mb-1">Taller Mecánico de Confianza</label>
                        <select
                            v-model="editForm.mecanico_id"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="handleMecanicoSelect"
                        >
                            <option value="">Particular / Sin taller asignado</option>
                            <option v-for="mec in mecanicos" :key="mec.id" :value="mec.id">
                                {{ mec.nombre_razon_social }}
                            </option>
                        </select>
                    </div>

                    <!-- Observaciones -->
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-[#757575] uppercase mb-1">Observaciones Mecánicas</label>
                        <textarea
                            v-model="editForm.observaciones"
                            rows="3"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-4 border-t border-[#E5E5E5]">
                    <button
                        type="button"
                        class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2.5 text-xs font-semibold text-[#757575] hover:bg-[#F5F5F5]"
                        @click="isEditModalOpen = false"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        :disabled="editForm.processing"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-5 py-2.5 text-xs font-semibold text-white hover:bg-[#1a14b8] disabled:opacity-50"
                    >
                        <span v-if="editForm.processing">Guardando...</span>
                        <span v-else>Guardar Cambios</span>
                    </button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
