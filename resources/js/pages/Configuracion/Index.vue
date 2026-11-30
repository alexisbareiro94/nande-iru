<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { Caja, EmpresaConfig, TimbradoItem } from '../../types';

const props = defineProps<{
    empresa: EmpresaConfig;
    timbrados: TimbradoItem[];
    cajas: Caja[];
    alertas: Array<{ tipo: 'vencimiento' | 'agotamiento'; mensaje: string }>;
    stats: {
        total_timbrados: number;
        timbrados_activos: number;
        timbrados_alerta: number;
        total_cajas: number;
        cajas_activas: number;
        cajas_con_sesion: number;
    };
}>();

const currentTab = ref<'empresa' | 'timbrados' | 'cajas'>('empresa');

// --- Tab 1: Empresa & Configuración Legal ---
const empresaForm = useForm({
    nombre_comercial: props.empresa.nombre_comercial,
    razon_social: props.empresa.razon_social || '',
    ruc: props.empresa.ruc,
    telefono: props.empresa.telefono || '',
    direccion: props.empresa.direccion || '',
    correo_empresa: props.empresa.correo_empresa || '',
    sitio_web: props.empresa.sitio_web || '',
    ciudad: props.empresa.ciudad || 'Asunción',
    departamento: props.empresa.departamento || 'Central',
    leyenda_legal_factura: props.empresa.leyenda_legal_factura || 'Original: Cliente / Duplicado: Archivo Tributario',
    dias_alerta_vencimiento_timbrado: props.empresa.dias_alerta_vencimiento_timbrado || 30,
    porcentaje_alerta_agotamiento_timbrado: props.empresa.porcentaje_alerta_agotamiento_timbrado || 90,
});

const submitEmpresa = () => {
    empresaForm.put('/configuracion/empresa', {
        preserveScroll: true,
    });
};

// --- Tab 2: Timbrados y Talonarios ---
const isTimbradoModalOpen = ref(false);
const editingTimbrado = ref<TimbradoItem | null>(null);

const timbradoForm = useForm({
    numero_timbrado: '',
    establecimiento: '001',
    punto_expedicion: '001',
    tipo_documento: 'factura',
    vigencia_desde: '',
    vigencia_hasta: '',
    rango_inicial: 1,
    rango_final: 1000,
    numero_actual: 0,
    activo: true,
    es_predeterminado: true,
    observaciones: '',
});

const openCreateTimbradoModal = () => {
    editingTimbrado.value = null;
    timbradoForm.reset();
    timbradoForm.clearErrors();
    timbradoForm.establecimiento = '001';
    timbradoForm.punto_expedicion = '001';
    timbradoForm.tipo_documento = 'factura';
    timbradoForm.rango_inicial = 1;
    timbradoForm.rango_final = 1000;
    timbradoForm.numero_actual = 0;
    timbradoForm.activo = true;
    timbradoForm.es_predeterminado = props.timbrados.length === 0;
    isTimbradoModalOpen.value = true;
};

const openEditTimbradoModal = (t: TimbradoItem) => {
    editingTimbrado.value = t;
    timbradoForm.clearErrors();
    timbradoForm.numero_timbrado = t.numero_timbrado;
    timbradoForm.establecimiento = t.establecimiento;
    timbradoForm.punto_expedicion = t.punto_expedicion;
    timbradoForm.tipo_documento = t.tipo_documento;
    timbradoForm.vigencia_desde = t.vigencia_desde;
    timbradoForm.vigencia_hasta = t.vigencia_hasta;
    timbradoForm.rango_inicial = t.rango_inicial;
    timbradoForm.rango_final = t.rango_final;
    timbradoForm.numero_actual = t.numero_actual;
    timbradoForm.activo = t.activo;
    timbradoForm.es_predeterminado = t.es_predeterminado;
    timbradoForm.observaciones = t.observaciones || '';
    isTimbradoModalOpen.value = true;
};

const closeTimbradoModal = () => {
    isTimbradoModalOpen.value = false;
    editingTimbrado.value = null;
    timbradoForm.reset();
    timbradoForm.clearErrors();
};

const submitTimbrado = () => {
    if (editingTimbrado.value) {
        timbradoForm.put(`/configuracion/timbrados/${editingTimbrado.value.id}`, {
            onSuccess: () => closeTimbradoModal(),
            preserveScroll: true,
        });
    } else {
        timbradoForm.post('/configuracion/timbrados', {
            onSuccess: () => closeTimbradoModal(),
            preserveScroll: true,
        });
    }
};

const toggleTimbradoActivo = (t: TimbradoItem) => {
    router.patch(`/configuracion/timbrados/${t.id}/toggle-activo`, {}, {
        preserveScroll: true,
    });
};

const setTimbradoPredeterminado = (t: TimbradoItem) => {
    router.patch(`/configuracion/timbrados/${t.id}/predeterminado`, {}, {
        preserveScroll: true,
    });
};

// --- Tab 3: Cajas de Cobro ---
const isCajaModalOpen = ref(false);
const editingCaja = ref<Caja | null>(null);

const cajaForm = useForm({
    nombre: '',
    codigo: '',
    punto_expedicion_defecto: '001',
    descripcion: '',
    activa: true,
});

const openCreateCajaModal = () => {
    editingCaja.value = null;
    cajaForm.reset();
    cajaForm.clearErrors();
    cajaForm.punto_expedicion_defecto = '001';
    cajaForm.activa = true;
    isCajaModalOpen.value = true;
};

const openEditCajaModal = (c: Caja) => {
    editingCaja.value = c;
    cajaForm.clearErrors();
    cajaForm.nombre = c.nombre;
    cajaForm.codigo = c.codigo || '';
    cajaForm.punto_expedicion_defecto = c.punto_expedicion_defecto || '001';
    cajaForm.descripcion = c.descripcion || '';
    cajaForm.activa = c.activa;
    isCajaModalOpen.value = true;
};

const closeCajaModal = () => {
    isCajaModalOpen.value = false;
    editingCaja.value = null;
    cajaForm.reset();
    cajaForm.clearErrors();
};

const submitCaja = () => {
    if (editingCaja.value) {
        cajaForm.put(`/configuracion/cajas/${editingCaja.value.id}`, {
            onSuccess: () => closeCajaModal(),
            preserveScroll: true,
        });
    } else {
        cajaForm.post('/configuracion/cajas', {
            onSuccess: () => closeCajaModal(),
            preserveScroll: true,
        });
    }
};

const toggleCajaActiva = (c: Caja) => {
    router.patch(`/configuracion/cajas/${c.id}/toggle-activa`, {}, {
        preserveScroll: true,
    });
};

const deleteCaja = (c: Caja) => {
    if (c.sesiones_count && c.sesiones_count > 0) {
        alert('Esta caja registra sesiones de cobro históricas. Para sacarla de funcionamiento, utilice la opción "Inhabilitar".');
        return;
    }

    if (confirm(`¿Está seguro de eliminar la caja "${c.nombre}"?`)) {
        router.delete(`/configuracion/cajas/${c.id}`, {
            preserveScroll: true,
        });
    }
};

const formatProgresoBadgeClass = (pct: number, isAgotado: boolean) => {
    if (isAgotado) return 'bg-red-50 text-red-700 border border-red-200';
    if (pct >= 90) return 'bg-amber-50 text-amber-800 border border-amber-200';
    if (pct >= 75) return 'bg-yellow-50 text-yellow-800 border border-yellow-200';
    return 'bg-emerald-50 text-emerald-800 border border-emerald-200';
};
</script>

<template>
    <AppLayout>
        <Head title="Configuración General y Facturación Legal - Ñande Irũ" />

        <div class="space-y-6">
            <!-- Header Section -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="rounded-lg bg-[#221BE7]/10 px-2.5 py-1 text-xs font-bold text-[#221BE7] uppercase tracking-wider">
                            Administración
                        </span>
                        <span class="text-xs text-[#757575]">DNIT / SET Paraguay</span>
                    </div>
                    <h1 class="mt-1 text-2xl font-bold tracking-tight text-[#1A1A1A]">
                        Configuración del Taller y Facturación Legal
                    </h1>
                    <p class="text-sm text-[#757575]">
                        Administra los datos comerciales, vigencia de timbrados preimpresos autorizados y cajas físicas de cobro.
                    </p>
                </div>
            </div>

            <!-- Global Alert Banners (Vencimiento / Agotamiento) -->
            <div v-if="alertas.length > 0" class="space-y-2">
                <div
                    v-for="(alerta, idx) in alertas"
                    :key="idx"
                    class="flex items-start gap-3 rounded-2xl border p-4 transition-colors"
                    :class="alerta.tipo === 'vencimiento' ? 'border-amber-200 bg-amber-50/80 text-amber-900' : 'border-red-200 bg-red-50/80 text-red-900'"
                >
                    <div class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg" :class="alerta.tipo === 'vencimiento' ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-red-700'">
                        <AppIcon name="alert-triangle" class-name="h-4 w-4" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <h4 class="text-xs font-bold uppercase tracking-wider">
                            {{ alerta.tipo === 'vencimiento' ? 'Aviso de Vencimiento de Timbrado' : 'Alerta de Agotamiento de Talonario' }}
                        </h4>
                        <p class="text-sm mt-0.5">
                            {{ alerta.mensaje }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Metrics Summary Cards -->
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4">
                    <p class="text-xs font-bold uppercase tracking-wider text-[#757575]">Timbrados Activos</p>
                    <div class="mt-2 flex items-baseline gap-2">
                        <span class="text-2xl font-extrabold text-[#221BE7]">{{ stats.timbrados_activos }}</span>
                        <span class="text-xs text-[#757575]">de {{ stats.total_timbrados }} registrados</span>
                    </div>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4">
                    <p class="text-xs font-bold uppercase tracking-wider text-[#757575]">Talonarios en Alerta</p>
                    <div class="mt-2 flex items-baseline gap-2">
                        <span class="text-2xl font-extrabold" :class="stats.timbrados_alerta > 0 ? 'text-amber-600' : 'text-emerald-600'">
                            {{ stats.timbrados_alerta }}
                        </span>
                        <span class="text-xs text-[#757575]">próximos a vencer o agotarse</span>
                    </div>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4">
                    <p class="text-xs font-bold uppercase tracking-wider text-[#757575]">Cajas Habilitadas</p>
                    <div class="mt-2 flex items-baseline gap-2">
                        <span class="text-2xl font-extrabold text-[#1A1A1A]">{{ stats.cajas_activas }}</span>
                        <span class="text-xs text-[#757575]">de {{ stats.total_cajas }} puntos</span>
                    </div>
                </div>

                <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4">
                    <p class="text-xs font-bold uppercase tracking-wider text-[#757575]">Sesiones en Vivo</p>
                    <div class="mt-2 flex items-baseline gap-2">
                        <span class="text-2xl font-extrabold text-emerald-600">{{ stats.cajas_con_sesion }}</span>
                        <span class="text-xs text-[#757575]">cajeros operando ahora</span>
                    </div>
                </div>
            </div>

            <!-- Segmented Tabs Navigation -->
            <div class="flex items-center gap-2 border-b border-[#E5E5E5] pb-3">
                <button
                    type="button"
                    class="flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold transition-colors"
                    :class="currentTab === 'empresa' ? 'bg-[#221BE7] text-white shadow-sm' : 'text-[#757575] hover:text-[#1A1A1A] hover:bg-white'"
                    @click="currentTab = 'empresa'"
                >
                    <AppIcon name="building" class-name="h-4 w-4" />
                    <span>Perfil del Taller & Parámetros</span>
                </button>

                <button
                    type="button"
                    class="flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold transition-colors"
                    :class="currentTab === 'timbrados' ? 'bg-[#221BE7] text-white shadow-sm' : 'text-[#757575] hover:text-[#1A1A1A] hover:bg-white'"
                    @click="currentTab = 'timbrados'"
                >
                    <AppIcon name="file-text" class-name="h-4 w-4" />
                    <span>Talonarios y Timbrados DNIT</span>
                    <span
                        v-if="stats.timbrados_alerta > 0"
                        class="rounded-full bg-amber-500 px-1.5 py-0.2 text-[10px] font-bold text-white"
                    >
                        {{ stats.timbrados_alerta }}
                    </span>
                </button>

                <button
                    type="button"
                    class="flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold transition-colors"
                    :class="currentTab === 'cajas' ? 'bg-[#221BE7] text-white shadow-sm' : 'text-[#757575] hover:text-[#1A1A1A] hover:bg-white'"
                    @click="currentTab = 'cajas'"
                >
                    <AppIcon name="wallet" class-name="h-4 w-4" />
                    <span>Cajas de Cobro y Mostradores</span>
                </button>
            </div>

            <!-- TAB 1: DATOS DE LA EMPRESA & PARÁMETROS LEGALES -->
            <div v-show="currentTab === 'empresa'" class="rounded-2xl border border-[#E5E5E5] bg-white p-6">
                <form class="space-y-6" @submit.prevent="submitEmpresa">
                    <div>
                        <h3 class="text-base font-bold text-[#1A1A1A]">Identificación Comercial y Fiscal</h3>
                        <p class="text-xs text-[#757575]">Estos datos se imprimirán en las cabeceras de facturas preimpresas, presupuestos y órdenes de trabajo.</p>
                    </div>

                    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                        <!-- Nombre Comercial -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Nombre Comercial del Taller <span class="text-red-500">*</span>
                            </label>
                            <input
                                v-model="empresaForm.nombre_comercial"
                                type="text"
                                required
                                maxlength="150"
                                placeholder="Ej. Centro Automotriz Ñande Irũ"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                :class="{ 'border-red-500': empresaForm.errors.nombre_comercial }"
                            />
                            <p v-if="empresaForm.errors.nombre_comercial" class="mt-1 text-xs text-red-600">
                                {{ empresaForm.errors.nombre_comercial }}
                            </p>
                        </div>

                        <!-- Razón Social -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Razón Social (Denominación Legal)
                            </label>
                            <input
                                v-model="empresaForm.razon_social"
                                type="text"
                                maxlength="150"
                                placeholder="Ej. Roberto Benítez S.R.L. / Unipersonal"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                :class="{ 'border-red-500': empresaForm.errors.razon_social }"
                            />
                            <p v-if="empresaForm.errors.razon_social" class="mt-1 text-xs text-red-600">
                                {{ empresaForm.errors.razon_social }}
                            </p>
                        </div>

                        <!-- RUC con DV -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                RUC con Dígito Verificador <span class="text-red-500">*</span>
                            </label>
                            <input
                                v-model="empresaForm.ruc"
                                type="text"
                                required
                                maxlength="30"
                                placeholder="Ej. 80012345-6"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                :class="{ 'border-red-500': empresaForm.errors.ruc }"
                            />
                            <p v-if="empresaForm.errors.ruc" class="mt-1 text-xs text-red-600">
                                {{ empresaForm.errors.ruc }}
                            </p>
                        </div>

                        <!-- Teléfono / Celular -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Teléfono Principal de Contacto
                            </label>
                            <input
                                v-model="empresaForm.telefono"
                                type="text"
                                maxlength="30"
                                placeholder="Ej. 021 555-1234 / 0981 123-456"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                :class="{ 'border-red-500': empresaForm.errors.telefono }"
                            />
                        </div>

                        <!-- Ciudad -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Ciudad
                            </label>
                            <input
                                v-model="empresaForm.ciudad"
                                type="text"
                                maxlength="100"
                                placeholder="Ej. San Lorenzo"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>

                        <!-- Departamento -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Departamento
                            </label>
                            <input
                                v-model="empresaForm.departamento"
                                type="text"
                                maxlength="100"
                                placeholder="Ej. Central"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>

                        <!-- Correo Electrónico Oficial -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Correo Electrónico Institucional
                            </label>
                            <input
                                v-model="empresaForm.correo_empresa"
                                type="email"
                                maxlength="150"
                                placeholder="contacto@nandeiru.com.py"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>

                        <!-- Sitio Web / Red Social -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Sitio Web / Perfil Público
                            </label>
                            <input
                                v-model="empresaForm.sitio_web"
                                type="text"
                                maxlength="150"
                                placeholder="https://nandeiru.com.py"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>

                        <!-- Dirección Física -->
                        <div class="md:col-span-2">
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Dirección del Taller / Establecimiento Matriz
                            </label>
                            <input
                                v-model="empresaForm.direccion"
                                type="text"
                                maxlength="500"
                                placeholder="Ej. Avda. Mariscal López c/ Coronel Cazal"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>
                    </div>

                    <hr class="border-[#E5E5E5]" />

                    <!-- Parámetros Legales y Alertas DNIT -->
                    <div>
                        <h3 class="text-base font-bold text-[#1A1A1A]">Parámetros Legales y Alertas de Facturación</h3>
                        <p class="text-xs text-[#757575]">Configura leyendas para los comprobantes y umbrales de alerta temprana para talonarios.</p>
                    </div>

                    <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                        <div class="md:col-span-3">
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Leyenda Legal de Copias (Pie de Factura)
                            </label>
                            <input
                                v-model="empresaForm.leyenda_legal_factura"
                                type="text"
                                maxlength="255"
                                placeholder="Original: Cliente / Duplicado: Archivo Tributario"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Alerta por Vencimiento (Días Previos)
                            </label>
                            <input
                                v-model.number="empresaForm.dias_alerta_vencimiento_timbrado"
                                type="number"
                                min="1"
                                max="180"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                            <p class="mt-1 text-[11px] text-[#757575]">Se mostrará aviso al aproximarse a esta cantidad de días del vencimiento.</p>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Alerta por Consumo de Rango (%)
                            </label>
                            <input
                                v-model.number="empresaForm.porcentaje_alerta_agotamiento_timbrado"
                                type="number"
                                min="50"
                                max="99"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                            <p class="mt-1 text-[11px] text-[#757575]">Notifica cuando la numeración alcance este porcentaje del rango autorizado.</p>
                        </div>
                    </div>

                    <div class="flex items-center justify-end border-t border-[#E5E5E5] pt-4">
                        <button
                            type="submit"
                            :disabled="empresaForm.processing"
                            class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#1a15ba] focus:outline-none focus:ring-2 focus:ring-[#221BE7] disabled:opacity-50 transition-colors shadow-sm"
                        >
                            <AppIcon name="check" class-name="h-4 w-4" />
                            <span>{{ empresaForm.processing ? 'Guardando...' : 'Guardar Datos de la Empresa' }}</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- TAB 2: TALONARIOS Y TIMBRADOS DNIT -->
            <div v-show="currentTab === 'timbrados'" class="space-y-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h3 class="text-base font-bold text-[#1A1A1A]">Talonarios y Timbrados Autorizados (DNIT / SET)</h3>
                        <p class="text-xs text-[#757575]">Controla los rangos de numeración, fechas de caducidad y timbrados predeterminados para facturación.</p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-sm font-semibold text-white hover:bg-[#1a15ba] transition-colors shadow-sm shrink-0"
                        @click="openCreateTimbradoModal"
                    >
                        <AppIcon name="plus" class-name="h-4 w-4" />
                        <span>Nuevo Timbrado / Talonario</span>
                    </button>
                </div>

                <!-- Timbrados Table -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white overflow-hidden shadow-sm">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-[#1A1A1A]">
                            <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5]/60 text-xs font-semibold uppercase text-[#757575]">
                                <tr>
                                    <th scope="col" class="px-5 py-3.5">N° Timbrado & Tipo</th>
                                    <th scope="col" class="px-5 py-3.5">Punto Emisión</th>
                                    <th scope="col" class="px-5 py-3.5">Rango Autorizado</th>
                                    <th scope="col" class="px-5 py-3.5">Consumo del Talonario</th>
                                    <th scope="col" class="px-5 py-3.5">Vigencia DNIT</th>
                                    <th scope="col" class="px-5 py-3.5 text-center">Estado</th>
                                    <th scope="col" class="px-5 py-3.5 text-right">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5]">
                                <tr
                                    v-for="t in timbrados"
                                    :key="t.id"
                                    class="hover:bg-[#F5F5F5]/40 transition-colors"
                                >
                                    <!-- Timbrado & Tipo -->
                                    <td class="px-5 py-4">
                                        <div class="font-bold text-[#1A1A1A] font-mono flex items-center gap-2">
                                            <span>{{ t.numero_timbrado }}</span>
                                            <span
                                                v-if="t.es_predeterminado"
                                                class="rounded-md bg-[#221BE7]/10 px-2 py-0.5 text-[10px] font-bold text-[#221BE7]"
                                            >
                                                Predeterminado
                                            </span>
                                        </div>
                                        <p class="text-xs text-[#757575] capitalize mt-0.5">{{ t.tipo_documento }}</p>
                                    </td>

                                    <!-- Punto -->
                                    <td class="px-5 py-4">
                                        <span class="inline-flex items-center rounded-lg border border-[#E5E5E5] bg-[#F5F5F5] px-2 py-1 text-xs font-mono font-semibold text-[#1A1A1A]">
                                            {{ t.establecimiento }}-{{ t.punto_expedicion }}
                                        </span>
                                    </td>

                                    <!-- Rango -->
                                    <td class="px-5 py-4 text-xs font-mono">
                                        {{ t.rango_formateado }}
                                    </td>

                                    <!-- Progreso Consumo -->
                                    <td class="px-5 py-4">
                                        <div class="w-48 space-y-1.5">
                                            <div class="flex items-center justify-between text-[11px]">
                                                <span class="font-medium text-[#1A1A1A]">N° actual: {{ t.numero_actual }}</span>
                                                <span
                                                    class="rounded px-1.5 py-0.2 font-bold"
                                                    :class="formatProgresoBadgeClass(t.porcentaje_utilizado, t.is_agotado)"
                                                >
                                                    {{ t.porcentaje_utilizado }}%
                                                </span>
                                            </div>
                                            <div class="h-2 w-full overflow-hidden rounded-full bg-[#E5E5E5]">
                                                <div
                                                    class="h-full transition-all"
                                                    :class="t.is_agotado ? 'bg-red-600' : (t.porcentaje_utilizado >= 90 ? 'bg-amber-500' : 'bg-[#221BE7]')"
                                                    :style="{ width: `${Math.min(100, t.porcentaje_utilizado)}%` }"
                                                />
                                            </div>
                                            <p class="text-[10px] text-[#757575]">
                                                {{ t.is_agotado ? 'Talonario totalmente consumido' : `Disponibles: ${t.numeros_restantes} comprobantes` }}
                                            </p>
                                        </div>
                                    </td>

                                    <!-- Vigencia -->
                                    <td class="px-5 py-4">
                                        <div class="text-xs text-[#1A1A1A]">
                                            Hasta: <span class="font-semibold">{{ t.vigencia_hasta }}</span>
                                        </div>
                                        <div class="mt-1">
                                            <span
                                                v-if="t.is_vencido"
                                                class="inline-flex items-center gap-1 rounded-md bg-red-50 px-2 py-0.5 text-[10px] font-bold text-red-700 border border-red-200"
                                            >
                                                Vencido (hace {{ Math.abs(t.dias_para_vencer) }} días)
                                            </span>
                                            <span
                                                v-else-if="t.alerta_vencimiento"
                                                class="inline-flex items-center gap-1 rounded-md bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-800 border border-amber-200"
                                            >
                                                Por vencer ({{ t.dias_para_vencer }} días restantes)
                                            </span>
                                            <span
                                                v-else
                                                class="inline-flex items-center gap-1 rounded-md bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700 border border-emerald-200"
                                            >
                                                Vigente ({{ t.dias_para_vencer }} días)
                                            </span>
                                        </div>
                                    </td>

                                    <!-- Estado -->
                                    <td class="px-5 py-4 text-center">
                                        <span
                                            class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                            :class="t.activo ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500'"
                                        >
                                            {{ t.activo ? 'Activo' : 'Inactivo' }}
                                        </span>
                                    </td>

                                    <!-- Acciones -->
                                    <td class="px-5 py-4 text-right">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <button
                                                v-if="!t.es_predeterminado && t.activo && !t.is_vencido && !t.is_agotado"
                                                type="button"
                                                class="rounded-lg border border-[#E5E5E5] px-2.5 py-1 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                                                title="Establecer como talonario predeterminado para este punto"
                                                @click="setTimbradoPredeterminado(t)"
                                            >
                                                Predeterminar
                                            </button>

                                            <button
                                                type="button"
                                                class="rounded-lg border border-[#E5E5E5] p-1.5 text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                                                title="Editar talonario"
                                                @click="openEditTimbradoModal(t)"
                                            >
                                                <AppIcon name="edit" class-name="h-4 w-4" />
                                            </button>

                                            <button
                                                type="button"
                                                class="rounded-lg border border-[#E5E5E5] p-1.5 transition-colors"
                                                :class="t.activo ? 'text-red-600 hover:bg-red-50' : 'text-emerald-700 hover:bg-emerald-50'"
                                                :title="t.activo ? 'Desactivar talonario' : 'Activar talonario'"
                                                @click="toggleTimbradoActivo(t)"
                                            >
                                                <AppIcon :name="t.activo ? 'x' : 'check'" class-name="h-4 w-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="timbrados.length === 0">
                                    <td colspan="7" class="px-5 py-12 text-center">
                                        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-[#F5F5F5] text-[#757575]">
                                            <AppIcon name="file-text" class-name="h-6 w-6" />
                                        </div>
                                        <h3 class="mt-3 text-sm font-semibold text-[#1A1A1A]">No hay timbrados registrados</h3>
                                        <p class="mt-1 text-xs text-[#757575]">
                                            Agrega un timbrado oficial para habilitar el control correlativo y alertas de facturación.
                                        </p>
                                        <button
                                            type="button"
                                            class="mt-4 inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1a15ba] transition-colors"
                                            @click="openCreateTimbradoModal"
                                        >
                                            <AppIcon name="plus" class-name="h-4 w-4" />
                                            <span>Registrar Primer Timbrado</span>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 3: CAJAS DE COBRO Y MOSTRADORES -->
            <div v-show="currentTab === 'cajas'" class="space-y-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h3 class="text-base font-bold text-[#1A1A1A]">Cajas Físicas y Mostradores de Cobro</h3>
                        <p class="text-xs text-[#757575]">Administra los puntos de cobro en efectivo y POS distribuidos en el local del taller.</p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-sm font-semibold text-white hover:bg-[#1a15ba] transition-colors shadow-sm shrink-0"
                        @click="openCreateCajaModal"
                    >
                        <AppIcon name="plus" class-name="h-4 w-4" />
                        <span>Nueva Caja de Cobro</span>
                    </button>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div
                        v-for="c in cajas"
                        :key="c.id"
                        class="rounded-2xl border border-[#E5E5E5] bg-white p-5 space-y-3.5 shadow-sm hover:border-[#221BE7]/40 transition-colors"
                    >
                        <div class="flex items-start justify-between">
                            <div class="flex items-center gap-3">
                                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-[#221BE7]/10 text-[#221BE7]">
                                    <AppIcon name="wallet" class-name="h-5 w-5" />
                                </div>
                                <div>
                                    <h4 class="font-bold text-[#1A1A1A]">{{ c.nombre }}</h4>
                                    <p class="text-xs font-mono text-[#757575]">
                                        {{ c.codigo || 'SIN-CÓDIGO' }} &bull; Punto: {{ c.punto_expedicion_defecto }}
                                    </p>
                                </div>
                            </div>
                            <span
                                class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold"
                                :class="c.activa ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-gray-100 text-gray-500'"
                            >
                                {{ c.activa ? 'Habilitada' : 'Inhabilitada' }}
                            </span>
                        </div>

                        <p v-if="c.descripcion" class="text-xs text-[#757575]">
                            {{ c.descripcion }}
                        </p>

                        <!-- Estado de la sesión actual -->
                        <div
                            class="rounded-xl border p-3 flex items-center justify-between text-xs"
                            :class="c.sesion_abierta ? 'border-emerald-200 bg-emerald-50/50 text-emerald-900' : 'border-[#E5E5E5] bg-[#F5F5F5] text-[#757575]'"
                        >
                            <div class="flex items-center gap-2">
                                <span class="h-2 w-2 rounded-full" :class="c.sesion_abierta ? 'bg-emerald-600 animate-pulse' : 'bg-gray-400'" />
                                <span class="font-medium">
                                    {{ c.sesion_abierta ? `Sesión abierta por: ${c.cajero_actual}` : 'Sin sesión abierta' }}
                                </span>
                            </div>
                            <span class="text-[11px] text-[#757575]">
                                {{ c.sesiones_count }} sesiones históricas
                            </span>
                        </div>

                        <div class="flex items-center justify-end gap-2 border-t border-[#E5E5E5] pt-3">
                            <button
                                type="button"
                                class="rounded-lg border border-[#E5E5E5] px-3 py-1.5 text-xs font-medium text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                                @click="openEditCajaModal(c)"
                            >
                                Editar
                            </button>
                            <button
                                type="button"
                                class="rounded-lg border border-[#E5E5E5] px-3 py-1.5 text-xs font-medium transition-colors"
                                :class="c.activa ? 'text-red-600 hover:bg-red-50' : 'text-emerald-700 hover:bg-emerald-50'"
                                @click="toggleCajaActiva(c)"
                            >
                                {{ c.activa ? 'Inhabilitar' : 'Habilitar' }}
                            </button>
                            <button
                                v-if="!c.sesiones_count || c.sesiones_count === 0"
                                type="button"
                                class="rounded-lg border border-red-200 p-1.5 text-red-600 hover:bg-red-50 transition-colors"
                                title="Eliminar caja (sin sesiones)"
                                @click="deleteCaja(c)"
                            >
                                <AppIcon name="trash" class-name="h-4 w-4" />
                            </button>
                        </div>
                    </div>

                    <div v-if="cajas.length === 0" class="sm:col-span-2 lg:col-span-3 rounded-2xl border border-[#E5E5E5] bg-white p-12 text-center">
                        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-[#F5F5F5] text-[#757575]">
                            <AppIcon name="wallet" class-name="h-6 w-6" />
                        </div>
                        <h3 class="mt-3 text-sm font-semibold text-[#1A1A1A]">No hay cajas físicas registradas</h3>
                        <p class="mt-1 text-xs text-[#757575]">Registra los mostradores o puestos de cobro del taller para habilitar sesiones de caja.</p>
                        <button
                            type="button"
                            class="mt-4 inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1a15ba] transition-colors"
                            @click="openCreateCajaModal"
                        >
                            <AppIcon name="plus" class-name="h-4 w-4" />
                            <span>Crear Primera Caja</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL: CREAR / EDITAR TIMBRADO -->
        <Modal
            :show="isTimbradoModalOpen"
            :title="editingTimbrado ? `Editar Timbrado N° ${editingTimbrado.numero_timbrado}` : 'Registrar Nuevo Timbrado / Talonario'"
            max-width="xl"
            @close="closeTimbradoModal"
        >
            <form class="space-y-4" @submit.prevent="submitTimbrado">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <!-- Número de Timbrado -->
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Número de Timbrado Oficial <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="timbradoForm.numero_timbrado"
                            type="text"
                            required
                            maxlength="20"
                            placeholder="Ej. 12345678"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm font-mono text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            :class="{ 'border-red-500': timbradoForm.errors.numero_timbrado }"
                        />
                        <p class="mt-1 text-[11px] text-[#757575]">Número de 8 dígitos otorgado por la DNIT en la autorización tributaria.</p>
                        <p v-if="timbradoForm.errors.numero_timbrado" class="mt-1 text-xs text-red-600">
                            {{ timbradoForm.errors.numero_timbrado }}
                        </p>
                    </div>

                    <!-- Establecimiento -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Establecimiento <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="timbradoForm.establecimiento"
                            type="text"
                            required
                            maxlength="3"
                            placeholder="001"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm font-mono text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            :class="{ 'border-red-500': timbradoForm.errors.establecimiento }"
                        />
                        <p class="mt-1 text-[11px] text-[#757575]">Código de sucursal (3 dígitos).</p>
                    </div>

                    <!-- Punto de Expedición -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Punto de Expedición <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="timbradoForm.punto_expedicion"
                            type="text"
                            required
                            maxlength="3"
                            placeholder="001"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm font-mono text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            :class="{ 'border-red-500': timbradoForm.errors.punto_expedicion }"
                        />
                        <p class="mt-1 text-[11px] text-[#757575]">Punto de emisión autorizado (3 dígitos).</p>
                    </div>

                    <!-- Vigencia Desde -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Vigencia Desde <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="timbradoForm.vigencia_desde"
                            type="date"
                            required
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            :class="{ 'border-red-500': timbradoForm.errors.vigencia_desde }"
                        />
                    </div>

                    <!-- Vigencia Hasta -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Vigencia Hasta <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="timbradoForm.vigencia_hasta"
                            type="date"
                            required
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            :class="{ 'border-red-500': timbradoForm.errors.vigencia_hasta }"
                        />
                        <p v-if="timbradoForm.errors.vigencia_hasta" class="mt-1 text-xs text-red-600">
                            {{ timbradoForm.errors.vigencia_hasta }}
                        </p>
                    </div>

                    <!-- Rango Inicial -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Rango Inicial <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model.number="timbradoForm.rango_inicial"
                            type="number"
                            min="1"
                            required
                            placeholder="1"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm font-mono text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>

                    <!-- Rango Final -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Rango Final <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model.number="timbradoForm.rango_final"
                            type="number"
                            min="1"
                            required
                            placeholder="1000"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm font-mono text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            :class="{ 'border-red-500': timbradoForm.errors.rango_final }"
                        />
                        <p v-if="timbradoForm.errors.rango_final" class="mt-1 text-xs text-red-600">
                            {{ timbradoForm.errors.rango_final }}
                        </p>
                    </div>

                    <!-- Último Número Emitido (Correlativo actual) -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Último N° Emitido (Correlativo Actual)
                        </label>
                        <input
                            v-model.number="timbradoForm.numero_actual"
                            type="number"
                            min="0"
                            placeholder="0"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm font-mono text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p class="mt-1 text-[11px] text-[#757575]">Se incrementa automáticamente con cada factura.</p>
                    </div>

                    <!-- Tipo de Documento -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Tipo de Comprobante <span class="text-red-500">*</span>
                        </label>
                        <select
                            v-model="timbradoForm.tipo_documento"
                            required
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option value="factura">Factura</option>
                            <option value="recibo">Recibo Oficial</option>
                            <option value="nota_credito">Nota de Crédito</option>
                        </select>
                    </div>

                    <!-- Observaciones -->
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Observaciones / Imprenta
                        </label>
                        <input
                            v-model="timbradoForm.observaciones"
                            type="text"
                            maxlength="500"
                            placeholder="Ej. Imprenta Gráfica S.A. - Facturas preimpresas en papel químico"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>
                </div>

                <!-- Predeterminado & Activo Checkboxes -->
                <div class="space-y-2 border-t border-[#E5E5E5] pt-3">
                    <label class="flex items-center gap-2 text-sm font-medium text-[#1A1A1A] cursor-pointer">
                        <input
                            v-model="timbradoForm.es_predeterminado"
                            type="checkbox"
                            class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                        />
                        <span>Establecer como Talonario Predeterminado para este Punto de Expedición</span>
                    </label>

                    <label class="flex items-center gap-2 text-sm font-medium text-[#1A1A1A] cursor-pointer">
                        <input
                            v-model="timbradoForm.activo"
                            type="checkbox"
                            class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                        />
                        <span>Talonario Activo (habilitado para emitir)</span>
                    </label>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-[#E5E5E5] pt-4">
                    <button
                        type="button"
                        class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-sm font-medium text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                        @click="closeTimbradoModal"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        :disabled="timbradoForm.processing"
                        class="rounded-xl bg-[#221BE7] px-4 py-2 text-sm font-semibold text-white hover:bg-[#1a15ba] focus:outline-none focus:ring-2 focus:ring-[#221BE7] disabled:opacity-50 transition-colors"
                    >
                        {{ editingTimbrado ? 'Guardar Cambios' : 'Registrar Talonario' }}
                    </button>
                </div>
            </form>
        </Modal>

        <!-- MODAL: CREAR / EDITAR CAJA -->
        <Modal
            :show="isCajaModalOpen"
            :title="editingCaja ? `Editar Caja: ${editingCaja.nombre}` : 'Registrar Nueva Caja de Cobro'"
            max-width="md"
            @close="closeCajaModal"
        >
            <form class="space-y-4" @submit.prevent="submitCaja">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                        Nombre de la Caja <span class="text-red-500">*</span>
                    </label>
                    <input
                        v-model="cajaForm.nombre"
                        type="text"
                        required
                        maxlength="100"
                        placeholder="Ej. Caja Mostrador 1 / Pista Taller"
                        class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        :class="{ 'border-red-500': cajaForm.errors.nombre }"
                    />
                    <p v-if="cajaForm.errors.nombre" class="mt-1 text-xs text-red-600">
                        {{ cajaForm.errors.nombre }}
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Código Interno
                        </label>
                        <input
                            v-model="cajaForm.codigo"
                            type="text"
                            maxlength="20"
                            placeholder="CAJA-01"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm font-mono text-[#1A1A1A] uppercase focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Punto Expedición <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="cajaForm.punto_expedicion_defecto"
                            type="text"
                            required
                            maxlength="3"
                            placeholder="001"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm font-mono text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            :class="{ 'border-red-500': cajaForm.errors.punto_expedicion_defecto }"
                        />
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                        Descripción / Ubicación Física
                    </label>
                    <input
                        v-model="cajaForm.descripcion"
                        type="text"
                        maxlength="255"
                        placeholder="Ej. Ubicada en la recepción principal frente a pista de alineación"
                        class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                </div>

                <div class="pt-2">
                    <label class="flex items-center gap-2 text-sm font-medium text-[#1A1A1A] cursor-pointer">
                        <input
                            v-model="cajaForm.activa"
                            type="checkbox"
                            class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                        />
                        <span>Caja Habilitada para Operar</span>
                    </label>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-[#E5E5E5] pt-4">
                    <button
                        type="button"
                        class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-sm font-medium text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                        @click="closeCajaModal"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        :disabled="cajaForm.processing"
                        class="rounded-xl bg-[#221BE7] px-4 py-2 text-sm font-semibold text-white hover:bg-[#1a15ba] focus:outline-none focus:ring-2 focus:ring-[#221BE7] disabled:opacity-50 transition-colors"
                    >
                        {{ editingCaja ? 'Guardar Cambios' : 'Registrar Caja' }}
                    </button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
