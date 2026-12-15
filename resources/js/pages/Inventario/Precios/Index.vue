<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { analyze, bulkUpdate } from '../../../actions/App/Http/Controllers/PrecioController';
import { normalizeSearchText } from '@/lib/utils';
import QuickCreateProductoModal, {
    type QuickCreatedProductoPayload,
} from '../../../components/Inventario/QuickCreateProductoModal.vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import type {
    Categoria,
    Marca,
    ModoMargenPrecio,
    PrecioAnalyzeResponse,
    PrecioCoincidenciaItem,
    PrecioLineaNoReconocida,
    PrecioNoRegistradoItem,
    PreciosConfiguracion,
    Proveedor,
} from '../../../types';

interface CoincidenciaRow extends PrecioCoincidenciaItem {
    selected: boolean;
    editadoManualmente: boolean;
    recienAgregado?: boolean;
}

const props = defineProps<{
    proveedores: Array<Pick<Proveedor, 'id' | 'razon_social' | 'ruc' | 'productos_count'>>;
    marcas: Array<Pick<Marca, 'id' | 'nombre'>>;
    categorias: Array<Pick<Categoria, 'id' | 'nombre' | 'tipo'>>;
    configuracion: PreciosConfiguracion;
}>();

const initialProveedorId = props.proveedores.some((p) => p.id === props.configuracion.ultimo_proveedor_id)
    ? String(props.configuracion.ultimo_proveedor_id)
    : '';

const proveedorId = ref<string>(initialProveedorId);
const cotizacionDolar = ref<number>(props.configuracion.cotizacion_dolar || 7500);
const cotizacionActualizadaAt = ref<string | null>(props.configuracion.cotizacion_actualizada_at);
const modoMargen = ref<ModoMargenPrecio>(props.configuracion.modo_margen || 'mantener_actual');
const margenPorcentaje = ref<number>(props.configuracion.margen_porcentaje ?? 30);
const redondeoGs = ref<number>(props.configuracion.redondeo_gs ?? 5000);
const textoLista = ref<string>('');

const hasAnalyzed = ref(false);
const analyzedProveedorId = ref<string>('');
const coincidencias = ref<CoincidenciaRow[]>([]);
const noRegistrados = ref<PrecioNoRegistradoItem[]>([]);
const lineasNoReconocidas = ref<PrecioLineaNoReconocida[]>([]);
const advertencias = ref<string[]>([]);

const activeTab = ref<'coincidencias' | 'no_registrados' | 'no_reconocidas'>('coincidencias');
const searchQuery = ref('');
const onlyWithStock = ref(false);
const statusFeedback = ref<{ type: 'success' | 'error'; message: string } | null>(null);

const isQuickCreateOpen = ref(false);
const quickCreateItem = ref<PrecioNoRegistradoItem | null>(null);

const analyzeHttp = useHttp({
    proveedor_id: '' as string | number,
    texto_lista: '',
    cotizacion_dolar: 7500,
    modo_margen: 'mantener_actual' as ModoMargenPrecio,
    margen_porcentaje: 30,
    redondeo_gs: 5000,
});

const updateHttp = useHttp({
    items: [] as Array<{
        producto_id: number;
        costo_unitario_actual: number;
        precio_venta_sugerido: number;
    }>,
    proveedor_id: null as number | null,
    cotizacion_dolar: 7500,
    modo_margen: 'mantener_actual' as ModoMargenPrecio,
    margen_porcentaje: 30,
    redondeo_gs: 5000,
});

const roundUpGuaranies = (amount: number, step: number): number => {
    if (amount <= 0) {
        return 0;
    }

    const cleanAmount = Math.round(amount * 10000) / 10000;

    if (step <= 1) {
        return Math.ceil(cleanAmount);
    }

    return Math.ceil(cleanAmount / step) * step;
};

const formatGs = (val: number | string | null | undefined): string => {
    return new Intl.NumberFormat('es-PY').format(Math.round(Number(val || 0))) + ' Gs.';
};

const formatNumber = (val: number | string | null | undefined): string => {
    return new Intl.NumberFormat('es-PY').format(Math.round(Number(val || 0)));
};

const formatDateTime = (iso: string | null): string => {
    if (!iso) {
        return 'Sin registrar';
    }
    try {
        return new Intl.DateTimeFormat('es-PY', {
            dateStyle: 'short',
            timeStyle: 'short',
        }).format(new Date(iso));
    } catch {
        return iso;
    }
};

const lineCount = computed(() => {
    if (!textoLista.value.trim()) {
        return 0;
    }
    return textoLista.value.split(/\r\n|\r|\n/).filter((l) => l.trim() !== '').length;
});

const calculateRowPrices = (row: CoincidenciaRow) => {
    const tc = Number(cotizacionDolar.value) || 0;
    const step = Number(redondeoGs.value) || 0;
    const fallbackMargin = Math.max(0, Number(margenPorcentaje.value) || 0);

    const costoNuevo = roundUpGuaranies(row.precio_usd * tc, step);
    const margenAplicado =
        modoMargen.value === 'mantener_actual' && row.margen_actual_porcentaje !== null
            ? row.margen_actual_porcentaje
            : fallbackMargin;

    const ventaNueva = roundUpGuaranies(costoNuevo * (1 + margenAplicado / 100), step);
    const diffGs = costoNuevo - Math.round(row.costo_actual_gs);
    const diffPct =
        row.costo_actual_gs > 0
            ? Math.round(((costoNuevo - row.costo_actual_gs) / row.costo_actual_gs) * 10000) / 100
            : null;

    row.costo_nuevo_gs = costoNuevo;
    row.precio_venta_nuevo_gs = ventaNueva;
    row.margen_aplicado_porcentaje = Math.round(margenAplicado * 100) / 100;
    row.diferencia_costo_gs = diffGs;
    row.diferencia_costo_porcentaje = diffPct;
};

const recalculateNonEditedRows = () => {
    if (!hasAnalyzed.value) {
        return;
    }

    const tc = Number(cotizacionDolar.value) || 0;
    const step = Number(redondeoGs.value) || 0;
    const margin = Math.max(0, Number(margenPorcentaje.value) || 0);

    if (tc <= 0) {
        return;
    }

    for (const row of coincidencias.value) {
        if (!row.editadoManualmente) {
            calculateRowPrices(row);
        }
    }

    for (const item of noRegistrados.value) {
        const costoNuevo = roundUpGuaranies(item.precio_usd * tc, step);
        const ventaNueva = roundUpGuaranies(costoNuevo * (1 + margin / 100), step);
        item.costo_nuevo_gs = costoNuevo;
        item.precio_venta_nuevo_gs = ventaNueva;
    }
};

watch([cotizacionDolar, modoMargen, margenPorcentaje, redondeoGs], () => {
    recalculateNonEditedRows();
});

const onManualPriceEdit = (row: CoincidenciaRow) => {
    row.editadoManualmente = true;
    const costo = Number(row.costo_nuevo_gs) || 0;
    const venta = Number(row.precio_venta_nuevo_gs) || 0;

    row.margen_aplicado_porcentaje =
        costo > 0 ? Math.round(((venta - costo) / costo) * 10000) / 100 : 0;
    row.diferencia_costo_gs = costo - Math.round(row.costo_actual_gs);
    row.diferencia_costo_porcentaje =
        row.costo_actual_gs > 0
            ? Math.round(((costo - row.costo_actual_gs) / row.costo_actual_gs) * 10000) / 100
            : null;
};

const restoreAutoPrices = (row: CoincidenciaRow) => {
    row.editadoManualmente = false;
    calculateRowPrices(row);
};

const submitAnalyze = () => {
    statusFeedback.value = null;
    analyzeHttp.clearErrors();

    const payload = {
        proveedor_id: proveedorId.value ? Number(proveedorId.value) : '',
        texto_lista: textoLista.value,
        cotizacion_dolar: Number(cotizacionDolar.value),
        modo_margen: modoMargen.value,
        margen_porcentaje: Number(margenPorcentaje.value),
        redondeo_gs: Number(redondeoGs.value),
    };

    analyzeHttp.transform(() => payload).post(analyze.url(), {
        onSuccess: (response: unknown) => {
            const data = response as PrecioAnalyzeResponse;
            hasAnalyzed.value = true;
            analyzedProveedorId.value = String(data.parametros.proveedor_id);
            cotizacionActualizadaAt.value = data.parametros.cotizacion_actualizada_at;

            coincidencias.value = data.coincidencias.map((item) => ({
                ...item,
                selected: true,
                editadoManualmente: false,
            }));
            noRegistrados.value = data.no_registrados;
            lineasNoReconocidas.value = data.lineas_no_reconocidas;
            advertencias.value = data.advertencias;
            activeTab.value = 'coincidencias';
        },
        onError: (errors: Record<string, string>) => {
            if (errors?.message) {
                statusFeedback.value = { type: 'error', message: errors.message };
            }
        },
    });
};

const clearAll = () => {
    textoLista.value = '';
    hasAnalyzed.value = false;
    coincidencias.value = [];
    noRegistrados.value = [];
    lineasNoReconocidas.value = [];
    advertencias.value = [];
    searchQuery.value = '';
    statusFeedback.value = null;
    analyzeHttp.clearErrors();
};

const normalizedSearch = computed(() => normalizeSearchText(searchQuery.value));
const compactSearch = computed(() => normalizedSearch.value.replace(/\s+/g, ''));

const matchesSearchText = (candidates: Array<string | null | undefined>): boolean => {
    if (!normalizedSearch.value) {
        return true;
    }

    return candidates.some((field) => {
        if (!field) {
            return false;
        }
        const normalized = normalizeSearchText(field);
        return normalized.includes(normalizedSearch.value) || normalized.replace(/\s+/g, '').includes(compactSearch.value);
    });
};

const filteredCoincidencias = computed(() => {
    return coincidencias.value.filter((row) => {
        if (onlyWithStock.value && row.stock_actual <= 0) {
            return false;
        }
        return matchesSearchText([
            row.nombre,
            row.medida_cubierta,
            row.medida_lista,
            row.marca,
            row.codigo_sku,
            row.aro ? `aro ${row.aro}` : null,
        ]);
    });
});

const filteredNoRegistrados = computed(() => {
    return noRegistrados.value.filter((item) =>
        matchesSearchText([
            item.medida_display,
            item.medida_base,
            item.sufijo,
            item.aro ? `aro ${item.aro}` : null,
        ])
    );
});

const selectedCoincidencias = computed(() => {
    return coincidencias.value.filter((row) => row.selected);
});

const allFilteredSelected = computed(() => {
    if (filteredCoincidencias.value.length === 0) {
        return false;
    }
    return filteredCoincidencias.value.every((row) => row.selected);
});

const toggleSelectAllFiltered = () => {
    const targetState = !allFilteredSelected.value;
    for (const row of filteredCoincidencias.value) {
        row.selected = targetState;
    }
};

const submitBulkUpdate = () => {
    if (selectedCoincidencias.value.length === 0) {
        return;
    }

    statusFeedback.value = null;
    updateHttp.clearErrors();

    const payload = {
        items: selectedCoincidencias.value.map((row) => ({
            producto_id: row.producto_id,
            costo_unitario_actual: Math.max(0, Number(row.costo_nuevo_gs) || 0),
            precio_venta_sugerido: Math.max(0, Number(row.precio_venta_nuevo_gs) || 0),
        })),
        proveedor_id: analyzedProveedorId.value ? Number(analyzedProveedorId.value) : null,
        cotizacion_dolar: Number(cotizacionDolar.value) || null,
        modo_margen: modoMargen.value,
        margen_porcentaje: Number(margenPorcentaje.value),
        redondeo_gs: Number(redondeoGs.value),
    };

    updateHttp.transform(() => payload).post(bulkUpdate.url(), {
        onSuccess: (response: unknown) => {
            const data = response as {
                message?: string;
                actualizados?: number;
                productos?: Array<{
                    id: number;
                    costo_unitario_actual: number;
                    precio_venta_sugerido: number;
                }>;
            };

            const updatedMap = new Map(
                (data.productos || []).map((p) => [p.id, p])
            );

            for (const row of coincidencias.value) {
                const updated = updatedMap.get(row.producto_id);
                if (updated) {
                    row.costo_actual_gs = updated.costo_unitario_actual;
                    row.precio_venta_actual_gs = updated.precio_venta_sugerido;
                    row.margen_actual_porcentaje =
                        updated.costo_unitario_actual > 0 &&
                        updated.precio_venta_sugerido > updated.costo_unitario_actual
                            ? Math.round(
                                  ((updated.precio_venta_sugerido - updated.costo_unitario_actual) /
                                      updated.costo_unitario_actual) *
                                      10000
                              ) / 100
                            : null;
                    row.diferencia_costo_gs = 0;
                    row.diferencia_costo_porcentaje = 0;
                    row.editadoManualmente = false;
                }
            }

            cotizacionActualizadaAt.value = new Date().toISOString();
            statusFeedback.value = {
                type: 'success',
                message: data.message || 'Precios actualizados exitosamente en el stock.',
            };
        },
        onError: (errors: Record<string, string>) => {
            statusFeedback.value = {
                type: 'error',
                message: errors?.message || 'No se pudieron actualizar los precios seleccionados.',
            };
        },
    });
};

const openQuickCreate = (item: PrecioNoRegistradoItem) => {
    quickCreateItem.value = item;
    isQuickCreateOpen.value = true;
};

const handleQuickProductCreated = ({
    producto,
    item,
}: {
    producto: QuickCreatedProductoPayload;
    item: PrecioNoRegistradoItem;
}) => {
    noRegistrados.value = noRegistrados.value.filter((entry) => entry.index !== item.index);

    const costo = Number(producto.costo_unitario_actual) || 0;
    const venta = Number(producto.precio_venta_sugerido) || 0;
    const margen =
        costo > 0 && venta > costo
            ? Math.round(((venta - costo) / costo) * 10000) / 100
            : Number(margenPorcentaje.value) || 0;

    coincidencias.value.unshift({
        producto_id: producto.id,
        nombre: producto.nombre,
        codigo_sku: producto.codigo_sku,
        medida_cubierta: producto.medida_cubierta,
        marca: producto.marca,
        categoria: producto.categoria,
        stock_actual: Number(producto.stock_actual) || 0,
        costo_actual_gs: costo,
        precio_venta_actual_gs: venta,
        margen_actual_porcentaje: margen,
        precio_usd: item.precio_usd,
        medida_lista: item.medida_display,
        aro: item.aro,
        tipo_coincidencia: 'exacto',
        costo_nuevo_gs: costo,
        precio_venta_nuevo_gs: venta,
        margen_aplicado_porcentaje: margen,
        diferencia_costo_gs: 0,
        diferencia_costo_porcentaje: 0,
        selected: false,
        editadoManualmente: false,
        recienAgregado: true,
    });

    statusFeedback.value = {
        type: 'success',
        message: `Cubierta "${producto.nombre}" agregada al catálogo del distribuidor.`,
    };
};

const totalConStock = computed(() =>
    coincidencias.value.filter((row) => row.stock_actual > 0).length
);

const firstAnalyzeError = computed(() => {
    const errors = analyzeHttp.errors as Record<string, string>;
    return Object.values(errors)[0] || '';
});
</script>

<template>
    <AppLayout title="Precios y Actualización por Distribuidor">
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-2xl font-bold tracking-tight text-[#1A1A1A]">
                        Actualización de Precios
                    </h2>
                    <p class="text-xs text-[#757575] mt-0.5">
                        Pegá la lista de tu distribuidor en USD para cruzar con tu catálogo, calcular venta con redondeo y actualizar o dar de alta cubiertas.
                    </p>
                </div>

                <div class="inline-flex items-center gap-2 self-start sm:self-auto rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs">
                    <AppIcon name="dollar-sign" class-name="h-4 w-4 text-[#221BE7]" />
                    <div>
                        <span class="text-[#757575]">Último USD guardado: </span>
                        <span class="font-bold text-[#1A1A1A]">{{ formatGs(cotizacionDolar) }}</span>
                        <span v-if="cotizacionActualizadaAt" class="ml-1.5 text-[11px] text-[#757575]">
                            ({{ formatDateTime(cotizacionActualizadaAt) }})
                        </span>
                    </div>
                </div>
            </div>

            <!-- Feedback Banner -->
            <div
                v-if="statusFeedback"
                class="flex items-center justify-between gap-3 rounded-xl border px-4 py-3 text-xs font-medium"
                :class="[
                    statusFeedback.type === 'success'
                        ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                        : 'border-red-200 bg-red-50 text-red-700',
                ]"
            >
                <div class="flex items-center gap-2">
                    <AppIcon
                        :name="statusFeedback.type === 'success' ? 'check' : 'alert-circle'"
                        class-name="h-4 w-4 shrink-0"
                    />
                    <span>{{ statusFeedback.message }}</span>
                </div>
                <button
                    type="button"
                    class="rounded p-1 hover:bg-black/5"
                    aria-label="Cerrar aviso"
                    @click="statusFeedback = null"
                >
                    <AppIcon name="x" class-name="h-3.5 w-3.5" />
                </button>
            </div>

            <!-- Input Card -->
            <form
                class="rounded-2xl border border-[#E5E5E5] bg-white p-5 space-y-4"
                @submit.prevent="submitAnalyze"
            >
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    <!-- Distribuidor -->
                    <div class="lg:col-span-2">
                        <label
                            for="precios-proveedor"
                            class="block text-[11px] font-bold uppercase tracking-wider text-[#757575] mb-1"
                        >
                            Distribuidor *
                        </label>
                        <select
                            id="precios-proveedor"
                            v-model="proveedorId"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option value="">Seleccione distribuidor...</option>
                            <option v-for="prov in proveedores" :key="prov.id" :value="String(prov.id)">
                                {{ prov.razon_social }} ({{ prov.productos_count ?? 0 }} prod.)
                            </option>
                        </select>
                        <p v-if="analyzeHttp.errors.proveedor_id" class="mt-1 text-[11px] font-medium text-red-600">
                            {{ analyzeHttp.errors.proveedor_id }}
                        </p>
                    </div>

                    <!-- Cotización Dólar -->
                    <div>
                        <label
                            for="precios-dolar"
                            class="block text-[11px] font-bold uppercase tracking-wider text-[#757575] mb-1"
                        >
                            Dólar (Gs.) *
                        </label>
                        <input
                            id="precios-dolar"
                            v-model.number="cotizacionDolar"
                            type="number"
                            min="1"
                            step="1"
                            required
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs font-bold text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        />
                        <p v-if="analyzeHttp.errors.cotizacion_dolar" class="mt-1 text-[11px] font-medium text-red-600">
                            {{ analyzeHttp.errors.cotizacion_dolar }}
                        </p>
                    </div>

                    <!-- Modo de Margen -->
                    <div>
                        <label
                            for="precios-modo-margen"
                            class="block text-[11px] font-bold uppercase tracking-wider text-[#757575] mb-1"
                        >
                            Cálculo de Venta
                        </label>
                        <select
                            id="precios-modo-margen"
                            v-model="modoMargen"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        >
                            <option value="mantener_actual">Mantener margen actual</option>
                            <option value="porcentaje_fijo">Aplicar % fijo a todos</option>
                        </select>
                    </div>

                    <!-- Margen % + Redondeo -->
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label
                                for="precios-margen"
                                class="block text-[11px] font-bold uppercase tracking-wider text-[#757575] mb-1 truncate"
                                :title="modoMargen === 'mantener_actual' ? 'Margen de respaldo para nuevos o sin costo' : 'Margen fijo sobre costo'"
                            >
                                {{ modoMargen === 'mantener_actual' ? 'Respaldo %' : 'Margen %' }}
                            </label>
                            <input
                                id="precios-margen"
                                v-model.number="margenPorcentaje"
                                type="number"
                                min="0"
                                max="500"
                                step="0.5"
                                required
                                class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-2.5 py-2 text-xs font-semibold text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            />
                        </div>

                        <div>
                            <label
                                for="precios-redondeo"
                                class="block text-[11px] font-bold uppercase tracking-wider text-[#757575] mb-1"
                            >
                                Redondeo ↑
                            </label>
                            <select
                                id="precios-redondeo"
                                v-model.number="redondeoGs"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-2 py-2 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            >
                                <option :value="5000">5.000 Gs.</option>
                                <option :value="1000">1.000 Gs.</option>
                                <option :value="10000">10.000 Gs.</option>
                                <option :value="0">1 Gs.</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Plaintext textarea -->
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label
                            for="precios-texto"
                            class="text-[11px] font-bold uppercase tracking-wider text-[#757575]"
                        >
                            Lista en Texto Plano del Distribuidor *
                        </label>
                        <span class="text-[11px] text-[#757575]">
                            {{ lineCount }} línea(s) con texto
                        </span>
                    </div>
                    <textarea
                        id="precios-texto"
                        v-model="textoLista"
                        rows="6"
                        required
                        placeholder="Pegá acá el mensaje de WhatsApp, por ejemplo:&#10;🛞 ACTUALIZACION DE PRECIOS 🛞&#10;&#10;ARO 13&#10;▪️165/65R13 = 18$&#10;▪️175/70R13 = 22$&#10;&#10;ARO 20&#10;▪️275/60R20 HT = 82$"
                        class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 font-mono text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                    />
                    <p v-if="analyzeHttp.errors.texto_lista" class="mt-1 text-[11px] font-medium text-red-600">
                        {{ analyzeHttp.errors.texto_lista }}
                    </p>
                </div>

                <div
                    v-if="firstAnalyzeError"
                    class="rounded-xl border border-red-200 bg-red-50 px-3.5 py-2 text-xs font-medium text-red-700"
                >
                    {{ firstAnalyzeError }}
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <p class="text-[11px] text-[#757575]">
                        Los cambios en Dólar, Margen o Redondeo recalculan la tabla al instante sin volver a pegar la lista.
                    </p>
                    <div class="flex items-center gap-2">
                        <button
                            v-if="textoLista || hasAnalyzed"
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-medium text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                            @click="clearAll"
                        >
                            Limpiar
                        </button>
                        <button
                            type="submit"
                            :disabled="analyzeHttp.processing || !proveedorId || !textoLista.trim()"
                            class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-5 py-2.5 text-xs font-semibold text-white hover:bg-[#1a14b5] transition-colors disabled:opacity-50"
                        >
                            <AppIcon name="search" class-name="h-4 w-4" />
                            <span>{{ analyzeHttp.processing ? 'Analizando...' : 'Analizar lista' }}</span>
                        </button>
                    </div>
                </div>
            </form>

            <!-- Results Section -->
            <div v-if="hasAnalyzed" class="space-y-4">
                <!-- KPI Summary -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">
                            Coincidencias en Catálogo
                        </p>
                        <div class="mt-1 flex items-baseline gap-2">
                            <span class="text-2xl font-extrabold text-[#221BE7]">
                                {{ coincidencias.length }}
                            </span>
                            <span class="text-xs text-[#757575]">
                                ({{ totalConStock }} con stock)
                            </span>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">
                            Seleccionados para Actualizar
                        </p>
                        <div class="mt-1 flex items-baseline gap-2">
                            <span class="text-2xl font-extrabold text-emerald-600">
                                {{ selectedCoincidencias.length }}
                            </span>
                            <span class="text-xs text-[#757575]">producto(s)</span>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">
                            Sin Registrar en Catálogo
                        </p>
                        <div class="mt-1 flex items-baseline gap-2">
                            <span class="text-2xl font-extrabold text-[#1A1A1A]">
                                {{ noRegistrados.length }}
                            </span>
                            <span class="text-xs text-[#757575]">medidas nuevas</span>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-[#E5E5E5] bg-white p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">
                            Líneas No Reconocidas
                        </p>
                        <div class="mt-1 flex items-baseline gap-2">
                            <span
                                class="text-2xl font-extrabold"
                                :class="lineasNoReconocidas.length > 0 ? 'text-amber-600' : 'text-[#757575]'"
                            >
                                {{ lineasNoReconocidas.length }}
                            </span>
                            <span class="text-xs text-[#757575]">para revisar</span>
                        </div>
                    </div>
                </div>

                <!-- Warnings -->
                <div
                    v-if="advertencias.length > 0"
                    class="rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-800 space-y-1"
                >
                    <p class="font-bold flex items-center gap-1.5">
                        <AppIcon name="alert-triangle" class-name="h-4 w-4 shrink-0" />
                        <span>Observaciones detectadas en el texto</span>
                    </p>
                    <ul class="list-disc pl-5 space-y-0.5">
                        <li v-for="(adv, i) in advertencias" :key="i">{{ adv }}</li>
                    </ul>
                </div>

                <!-- Toolbar + Tables -->
                <div class="rounded-2xl border border-[#E5E5E5] bg-white overflow-hidden">
                    <!-- Tabs & Search Toolbar -->
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 border-b border-[#E5E5E5] p-4 bg-[#F5F5F5]/60">
                        <!-- Tabs -->
                        <div class="flex flex-wrap items-center gap-1.5">
                            <button
                                type="button"
                                class="rounded-xl px-3.5 py-2 text-xs font-semibold transition-colors"
                                :class="
                                    activeTab === 'coincidencias'
                                        ? 'bg-[#221BE7] text-white'
                                        : 'bg-white text-[#1A1A1A] border border-[#E5E5E5] hover:bg-[#F5F5F5]'
                                "
                                @click="activeTab = 'coincidencias'"
                            >
                                Coincidencias ({{ coincidencias.length }})
                            </button>

                            <button
                                type="button"
                                class="rounded-xl px-3.5 py-2 text-xs font-semibold transition-colors"
                                :class="
                                    activeTab === 'no_registrados'
                                        ? 'bg-[#221BE7] text-white'
                                        : 'bg-white text-[#1A1A1A] border border-[#E5E5E5] hover:bg-[#F5F5F5]'
                                "
                                @click="activeTab = 'no_registrados'"
                            >
                                No registradas ({{ noRegistrados.length }})
                            </button>

                            <button
                                v-if="lineasNoReconocidas.length > 0"
                                type="button"
                                class="rounded-xl px-3.5 py-2 text-xs font-semibold transition-colors"
                                :class="
                                    activeTab === 'no_reconocidas'
                                        ? 'bg-amber-600 text-white'
                                        : 'bg-amber-50 text-amber-800 border border-amber-200 hover:bg-amber-100'
                                "
                                @click="activeTab = 'no_reconocidas'"
                            >
                                No reconocidas ({{ lineasNoReconocidas.length }})
                            </button>
                        </div>

                        <!-- Search & Stock Toggle -->
                        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                            <div class="relative min-w-[240px]">
                                <AppIcon
                                    name="search"
                                    class-name="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-[#757575]"
                                />
                                <input
                                    v-model="searchQuery"
                                    type="text"
                                    placeholder="Buscar medida (ej. 275/60) o marca..."
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white pl-9 pr-8 py-2 text-xs text-[#1A1A1A] placeholder-[#B1B1B1] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                />
                                <button
                                    v-if="searchQuery"
                                    type="button"
                                    class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[#757575] hover:text-[#1A1A1A]"
                                    aria-label="Limpiar búsqueda"
                                    @click="searchQuery = ''"
                                >
                                    <AppIcon name="x" class-name="h-3.5 w-3.5" />
                                </button>
                            </div>

                            <label
                                v-if="activeTab === 'coincidencias'"
                                class="inline-flex items-center gap-2 rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs font-medium text-[#1A1A1A] cursor-pointer select-none"
                            >
                                <input
                                    v-model="onlyWithStock"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                />
                                <span>Solo con stock &gt; 0</span>
                            </label>
                        </div>
                    </div>

                    <!-- TAB 1: COINCIDENCIAS -->
                    <div v-if="activeTab === 'coincidencias'">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                                    <tr>
                                        <th scope="col" class="py-3 px-4 w-10 text-center">
                                            <input
                                                type="checkbox"
                                                :checked="allFilteredSelected"
                                                aria-label="Seleccionar todos los visibles"
                                                class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                                @change="toggleSelectAllFiltered"
                                            />
                                        </th>
                                        <th scope="col" class="py-3 px-4">Producto / Marca / Medida</th>
                                        <th scope="col" class="py-3 px-4 text-center">Stock</th>
                                        <th scope="col" class="py-3 px-4 text-right">Lista USD</th>
                                        <th scope="col" class="py-3 px-4 text-right">Costo Compra (Gs.)</th>
                                        <th scope="col" class="py-3 px-4 text-right">Precio Venta (Gs.)</th>
                                        <th scope="col" class="py-3 px-4 text-right w-20">Ajuste</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#E5E5E5] text-[#1A1A1A]">
                                    <tr
                                        v-for="row in filteredCoincidencias"
                                        :key="row.producto_id"
                                        class="transition-colors"
                                        :class="row.selected ? 'bg-white hover:bg-[#F5F5F5]/60' : 'bg-[#F5F5F5]/40 opacity-75'"
                                    >
                                        <td class="py-3.5 px-4 text-center">
                                            <input
                                                v-model="row.selected"
                                                type="checkbox"
                                                :aria-label="`Seleccionar ${row.nombre}`"
                                                class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                                            />
                                        </td>
                                        <td class="py-3.5 px-4">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="font-semibold text-[#1A1A1A]">
                                                    {{ row.nombre }}
                                                </span>
                                                <span
                                                    v-if="row.recienAgregado"
                                                    class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700"
                                                >
                                                    Recién agregado
                                                </span>
                                            </div>
                                            <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                                <span class="rounded bg-[#221BE7]/10 px-1.5 py-0.5 font-mono text-[10px] font-bold text-[#221BE7]">
                                                    {{ row.medida_cubierta }}
                                                </span>
                                                <span
                                                    v-if="row.marca"
                                                    class="rounded bg-[#F5F5F5] border border-[#E5E5E5] px-1.5 py-0.5 text-[10px] font-medium text-[#1A1A1A]"
                                                >
                                                    {{ row.marca }}
                                                </span>
                                                <span
                                                    v-if="row.tipo_coincidencia === 'medida_base'"
                                                    class="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-medium text-amber-800"
                                                >
                                                    Medida base (lista: {{ row.medida_lista }})
                                                </span>
                                            </div>
                                        </td>
                                        <td class="py-3.5 px-4 text-center">
                                            <span
                                                class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                                                :class="
                                                    row.stock_actual > 0
                                                        ? 'bg-emerald-50 text-emerald-700'
                                                        : 'bg-[#F5F5F5] text-[#757575]'
                                                "
                                            >
                                                {{ row.stock_actual }}
                                            </span>
                                        </td>
                                        <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                            <div class="font-bold text-[#1A1A1A]">
                                                ${{ row.precio_usd }}
                                            </div>
                                            <div class="text-[10px] text-[#757575]">
                                                {{ row.medida_lista }}
                                            </div>
                                        </td>
                                        <td class="py-3.5 px-4 text-right">
                                            <div class="flex items-center justify-end gap-1.5">
                                                <span class="text-[11px] text-[#757575]">
                                                    Actual: {{ formatNumber(row.costo_actual_gs) }}
                                                </span>
                                                <span
                                                    v-if="row.diferencia_costo_porcentaje !== null && row.diferencia_costo_gs !== 0"
                                                    class="rounded px-1.5 py-0.5 text-[10px] font-bold"
                                                    :class="
                                                        row.diferencia_costo_gs > 0
                                                            ? 'bg-red-50 text-red-700'
                                                            : 'bg-emerald-50 text-emerald-700'
                                                    "
                                                >
                                                    {{ row.diferencia_costo_gs > 0 ? '+' : '' }}{{ row.diferencia_costo_porcentaje }}%
                                                </span>
                                            </div>
                                            <input
                                                v-model.number="row.costo_nuevo_gs"
                                                type="number"
                                                min="0"
                                                step="1"
                                                aria-label="Nuevo costo en Guaraníes"
                                                class="mt-1 w-32 rounded-lg border border-[#E5E5E5] bg-[#F5F5F5] px-2.5 py-1 text-right text-xs font-semibold text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                                @input="onManualPriceEdit(row)"
                                            />
                                        </td>
                                        <td class="py-3.5 px-4 text-right">
                                            <div class="flex items-center justify-end gap-1.5">
                                                <span class="text-[11px] text-[#757575]">
                                                    Actual: {{ formatNumber(row.precio_venta_actual_gs) }}
                                                </span>
                                                <span class="rounded bg-[#221BE7]/10 px-1.5 py-0.5 text-[10px] font-bold text-[#221BE7]">
                                                    {{ row.margen_aplicado_porcentaje }}%
                                                </span>
                                            </div>
                                            <input
                                                v-model.number="row.precio_venta_nuevo_gs"
                                                type="number"
                                                min="0"
                                                step="1"
                                                aria-label="Nuevo precio de venta en Guaraníes"
                                                class="mt-1 w-32 rounded-lg border border-[#E5E5E5] bg-[#F5F5F5] px-2.5 py-1 text-right text-xs font-bold text-[#221BE7] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                                @input="onManualPriceEdit(row)"
                                            />
                                        </td>
                                        <td class="py-3.5 px-4 text-right">
                                            <button
                                                v-if="row.editadoManualmente"
                                                type="button"
                                                class="inline-flex items-center gap-1 rounded-lg border border-[#E5E5E5] bg-white px-2 py-1 text-[11px] font-medium text-[#757575] hover:text-[#1A1A1A]"
                                                title="Restaurar cálculo automático"
                                                @click="restoreAutoPrices(row)"
                                            >
                                                <AppIcon name="refresh-cw" class-name="h-3 w-3" />
                                                <span>Auto</span>
                                            </button>
                                            <span v-else class="text-[10px] text-[#B1B1B1]">Auto</span>
                                        </td>
                                    </tr>

                                    <tr v-if="filteredCoincidencias.length === 0">
                                        <td colspan="7" class="py-10 px-4 text-center text-xs text-[#757575]">
                                            No hay coincidencias en tu catálogo con los filtros actuales.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Smart Cross-Search: Show matching No Registradas when user searches -->
                        <div
                            v-if="normalizedSearch && filteredNoRegistrados.length > 0"
                            class="border-t border-[#221BE7]/20 bg-[#221BE7]/[0.03] p-4 space-y-3"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2 text-xs font-bold text-[#221BE7]">
                                    <AppIcon name="plus" class-name="h-4 w-4" />
                                    <span>
                                        Encontradas en la lista del distribuidor (sin registrar en tu stock): {{ filteredNoRegistrados.length }}
                                    </span>
                                </div>
                                <button
                                    type="button"
                                    class="text-[11px] font-semibold text-[#221BE7] hover:underline"
                                    @click="activeTab = 'no_registrados'"
                                >
                                    Ver todas las no registradas
                                </button>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2.5">
                                <div
                                    v-for="item in filteredNoRegistrados"
                                    :key="item.index"
                                    class="flex items-center justify-between gap-3 rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2.5 text-xs"
                                >
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <span class="font-mono font-bold text-[#1A1A1A]">
                                                {{ item.medida_display }}
                                            </span>
                                            <span v-if="item.aro" class="rounded bg-[#F5F5F5] px-1.5 py-0.5 text-[10px] text-[#757575]">
                                                Aro {{ item.aro }}
                                            </span>
                                        </div>
                                        <div class="mt-0.5 text-[11px] text-[#757575]">
                                            ${{ item.precio_usd }} USD · Compra:
                                            <span class="font-semibold text-[#1A1A1A]">{{ formatGs(item.costo_nuevo_gs) }}</span>
                                            · Venta:
                                            <span class="font-bold text-[#221BE7]">{{ formatGs(item.precio_venta_nuevo_gs) }}</span>
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        class="shrink-0 inline-flex items-center gap-1 rounded-xl bg-[#221BE7] px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-[#1a14b5] transition-colors"
                                        @click="openQuickCreate(item)"
                                    >
                                        <AppIcon name="plus" class-name="h-3.5 w-3.5" />
                                        <span>Agregar</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Bulk Action Bar -->
                        <div
                            v-if="coincidencias.length > 0"
                            class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-t border-[#E5E5E5] bg-[#F5F5F5]/60 px-4 py-3.5"
                        >
                            <div class="text-xs text-[#757575]">
                                Se actualizarán
                                <span class="font-bold text-[#1A1A1A]">{{ selectedCoincidencias.length }}</span>
                                de {{ coincidencias.length }} producto(s) con costo y precio de venta en Guaraníes.
                            </div>
                            <button
                                type="button"
                                :disabled="selectedCoincidencias.length === 0 || updateHttp.processing"
                                class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#221BE7] px-5 py-2.5 text-xs font-semibold text-white hover:bg-[#1a14b5] transition-colors disabled:opacity-50"
                                @click="submitBulkUpdate"
                            >
                                <AppIcon name="check" class-name="h-4 w-4" />
                                <span>
                                    {{
                                        updateHttp.processing
                                            ? 'Actualizando precios...'
                                            : `Actualizar precios seleccionados (${selectedCoincidencias.length})`
                                    }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <!-- TAB 2: NO REGISTRADAS -->
                    <div v-else-if="activeTab === 'no_registrados'" class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                                <tr>
                                    <th scope="col" class="py-3 px-4">Aro</th>
                                    <th scope="col" class="py-3 px-4">Medida Detectada</th>
                                    <th scope="col" class="py-3 px-4 text-right">Precio Lista (USD)</th>
                                    <th scope="col" class="py-3 px-4 text-right">Costo Compra (Gs.)</th>
                                    <th scope="col" class="py-3 px-4 text-right">Precio Venta Sugerido (Gs.)</th>
                                    <th scope="col" class="py-3 px-4 text-right">Acción</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5] text-[#1A1A1A]">
                                <tr
                                    v-for="item in filteredNoRegistrados"
                                    :key="item.index"
                                    class="hover:bg-[#F5F5F5]/60 transition-colors"
                                >
                                    <td class="py-3.5 px-4 font-semibold text-[#757575]">
                                        {{ item.aro ? `Aro ${item.aro}` : '—' }}
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <span class="rounded bg-[#221BE7]/10 px-2 py-0.5 font-mono text-xs font-bold text-[#221BE7]">
                                            {{ item.medida_display }}
                                        </span>
                                        <span class="ml-2 text-[10px] text-[#757575]">
                                            Línea {{ item.linea_numero }}
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4 text-right font-bold text-[#1A1A1A]">
                                        ${{ item.precio_usd }}
                                    </td>
                                    <td class="py-3.5 px-4 text-right font-semibold text-[#1A1A1A]">
                                        {{ formatGs(item.costo_nuevo_gs) }}
                                    </td>
                                    <td class="py-3.5 px-4 text-right font-bold text-[#221BE7]">
                                        {{ formatGs(item.precio_venta_nuevo_gs) }}
                                    </td>
                                    <td class="py-3.5 px-4 text-right">
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-xl bg-[#221BE7] px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-[#1a14b5] transition-colors"
                                            @click="openQuickCreate(item)"
                                        >
                                            <AppIcon name="plus" class-name="h-3.5 w-3.5" />
                                            <span>Agregar al catálogo</span>
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="filteredNoRegistrados.length === 0">
                                    <td colspan="6" class="py-10 px-4 text-center text-xs text-[#757575]">
                                        No se encontraron medidas sin registrar que coincidan con la búsqueda.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- TAB 3: LINEAS NO RECONOCIDAS -->
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-[11px] font-semibold uppercase tracking-wider text-[#757575]">
                                <tr>
                                    <th scope="col" class="py-3 px-4 w-24">Línea N°</th>
                                    <th scope="col" class="py-3 px-4">Texto Original</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E5E5E5] text-[#1A1A1A]">
                                <tr v-for="linea in lineasNoReconocidas" :key="linea.linea_numero">
                                    <td class="py-3 px-4 font-mono font-bold text-amber-700">
                                        #{{ linea.linea_numero }}
                                    </td>
                                    <td class="py-3 px-4 font-mono text-xs text-[#1A1A1A]">
                                        {{ linea.texto }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Quick Create Modal -->
            <QuickCreateProductoModal
                :show="isQuickCreateOpen"
                :item="quickCreateItem"
                :proveedor-id="analyzedProveedorId || proveedorId"
                :proveedores="proveedores"
                :marcas="marcas"
                :categorias="categorias"
                @close="isQuickCreateOpen = false"
                @created="handleQuickProductCreated"
            />
        </div>
    </AppLayout>
</template>
