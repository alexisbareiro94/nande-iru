<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import QuickClientVehicleModal from '../../components/taller/QuickClientVehicleModal.vue';
import AppIcon from '../../components/ui/AppIcon.vue';
import Modal from '../../components/ui/Modal.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import type { ArchivoAdjunto, CatalogoServicio, Cliente, Empleado, Marca, Orden, OrdenItem, Producto, Vehiculo } from '../../types';

const props = withDefaults(
    defineProps<{
        orden: Orden;
        tecnicos: Empleado[];
        productos: Producto[];
        servicios: CatalogoServicio[];
        puedeCambiarCliente?: boolean;
        clientes?: Cliente[];
        mecanicos?: Cliente[];
        vehiculos?: Vehiculo[];
        marcas?: Marca[];
    }>(),
    {
        puedeCambiarCliente: false,
        clientes: () => [],
        mecanicos: () => [],
        vehiculos: () => [],
        marcas: () => [],
    }
);

// --- Formatting Helpers ---
const formatGs = (amount: number | string) => {
    return new Intl.NumberFormat('es-PY', {
        style: 'currency',
        currency: 'PYG',
        maximumFractionDigits: 0,
    }).format(Number(amount));
};

const formatDate = (isoStr: string) => {
    if (!isoStr) return '-';
    return new Date(isoStr).toLocaleDateString('es-PY', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const formatBytes = (bytes: number | null) => {
    if (!bytes) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return `${parseFloat((bytes / Math.pow(k, i)).toFixed(1))} ${sizes[i]}`;
};

// --- Status Badge ---
const statusBadge = computed(() => {
    switch (props.orden.estado_operativo) {
        case 'en_proceso':
            return {
                label: 'En Proceso / Taller',
                classes: 'bg-[#221BE7]/10 text-[#221BE7] border border-[#221BE7]/30',
            };
        case 'finalizada_taller':
            return {
                label: 'Finalizada Taller — En Bandeja de Caja',
                classes: 'bg-amber-100 text-amber-800 border border-amber-300 font-bold',
            };
        case 'completada':
            return {
                label: 'Completada / Cobrada',
                classes: 'bg-emerald-100 text-emerald-800 border border-emerald-300',
            };
        case 'anulada':
            return {
                label: 'Anulada',
                classes: 'bg-red-100 text-red-700 border border-red-300',
            };
        default:
            return {
                label: props.orden.estado_operativo,
                classes: 'bg-neutral-100 text-neutral-600 border border-neutral-200',
            };
    }
});

const isEditable = computed(() => props.orden.estado_operativo === 'en_proceso');
const canEditMetadata = computed(() => props.orden.estado_operativo !== 'anulada');

const localClientes = ref<Cliente[]>([...props.clientes]);
const localVehiculos = ref<Vehiculo[]>([...props.vehiculos]);

watch(
    () => props.clientes,
    (next) => {
        localClientes.value = [...next];
    },
    { deep: true }
);

watch(
    () => props.vehiculos,
    (next) => {
        localVehiculos.value = [...next];
    },
    { deep: true }
);

// ==========================================
// ITEM MANAGEMENT (ADD / EDIT / DELETE)
// ==========================================
const isAddItemModalOpen = ref(false);
const isShowChecklistOpen = ref(true);
const itemTab = ref<'servicio' | 'producto'>('servicio');

const itemForm = useForm({
    tipo_item: 'servicio',
    producto_id: '',
    catalogo_servicio_id: '',
    tecnico_ejecutor_id: '',
    cantidad: 1,
    precio_unitario_con_iva: 0,
    descuento_monto: 0,
});

const openAddItemModal = () => {
    itemTab.value = 'servicio';
    itemForm.reset();
    itemForm.tipo_item = 'servicio';
    itemForm.cantidad = 1;
    itemForm.descuento_monto = 0;
    isAddItemModalOpen.value = true;
};

const onServiceSelect = () => {
    const s = props.servicios.find(serv => String(serv.id) === String(itemForm.catalogo_servicio_id));
    if (s) {
        itemForm.precio_unitario_con_iva = Number(s.precio_base);
    }
};

const onProductSelect = () => {
    const p = props.productos.find(prod => String(prod.id) === String(itemForm.producto_id));
    if (p) {
        itemForm.precio_unitario_con_iva = Number(p.precio_venta_sugerido);
    }
};

const submitAddItem = () => {
    itemForm.tipo_item = itemTab.value;
    if (itemTab.value === 'servicio') {
        itemForm.producto_id = '';
    } else {
        itemForm.catalogo_servicio_id = '';
    }

    itemForm.post(`/taller/${props.orden.id}/items`, {
        onSuccess: () => {
            isAddItemModalOpen.value = false;
            itemForm.reset();
        },
    });
};

const deleteItem = (item: OrdenItem) => {
    if (!confirm(`¿Eliminar el ítem "${item.descripcion_historica}" de la orden?`)) return;

    router.delete(`/taller/${props.orden.id}/items/${item.id}`, {
        preserveScroll: true,
    });
};

// ==========================================
// PHOTO GALLERY (3 STAGES: INGRESO, PROCESO, EGRESO)
// ==========================================
const activePhotoStage = ref<'ingreso' | 'proceso' | 'egreso'>('ingreso');
const photoUploadInput = ref<HTMLInputElement | null>(null);
const uploadingPhoto = ref(false);
const previewPhotoUrl = ref<string | null>(null);

const filteredPhotos = computed(() => {
    const archivos = props.orden.orden_trabajo?.archivos || [];
    return archivos.filter(a => a.categoria_archivo === activePhotoStage.value);
});

const triggerPhotoUpload = () => {
    if (photoUploadInput.value) {
        photoUploadInput.value.click();
    }
};

const MAX_PHOTO_DIMENSION = 1280;
const PHOTO_QUALITY = 0.72;

const compressPhotoBeforeUpload = (file: File): Promise<File> => {
    return new Promise((resolve) => {
        const objectUrl = URL.createObjectURL(file);
        const img = new Image();

        img.onload = () => {
            URL.revokeObjectURL(objectUrl);

            let targetWidth = img.naturalWidth;
            let targetHeight = img.naturalHeight;
            let wasResized = false;

            if (targetWidth > MAX_PHOTO_DIMENSION || targetHeight > MAX_PHOTO_DIMENSION) {
                const scale = Math.min(
                    MAX_PHOTO_DIMENSION / targetWidth,
                    MAX_PHOTO_DIMENSION / targetHeight
                );
                targetWidth = Math.max(1, Math.round(targetWidth * scale));
                targetHeight = Math.max(1, Math.round(targetHeight * scale));
                wasResized = true;
            }

            const canvas = document.createElement('canvas');
            canvas.width = targetWidth;
            canvas.height = targetHeight;

            const ctx = canvas.getContext('2d');
            if (!ctx) {
                resolve(file);
                return;
            }

            ctx.drawImage(img, 0, 0, targetWidth, targetHeight);

            const baseName = file.name.replace(/\.[^.]+$/, '') || 'foto';

            canvas.toBlob(
                (webpBlob) => {
                    if (webpBlob && (wasResized || webpBlob.size < file.size)) {
                        resolve(new File([webpBlob], `${baseName}.webp`, { type: 'image/webp' }));
                        return;
                    }

                    canvas.toBlob(
                        (jpegBlob) => {
                            if (jpegBlob && (wasResized || jpegBlob.size < file.size)) {
                                resolve(new File([jpegBlob], `${baseName}.jpg`, { type: 'image/jpeg' }));
                                return;
                            }
                            resolve(file);
                        },
                        'image/jpeg',
                        PHOTO_QUALITY
                    );
                },
                'image/webp',
                PHOTO_QUALITY
            );
        };

        img.onerror = () => {
            URL.revokeObjectURL(objectUrl);
            resolve(file);
        };

        img.src = objectUrl;
    });
};

const handlePhotoSelected = async (event: Event) => {
    const target = event.target as HTMLInputElement;
    if (!target.files || target.files.length === 0) return;

    const rawFile = target.files[0];
    uploadingPhoto.value = true;

    const fileToUpload = await compressPhotoBeforeUpload(rawFile);
    const formData = new FormData();
    formData.append('foto', fileToUpload);
    formData.append('categoria_archivo', activePhotoStage.value);

    router.post(`/taller/${props.orden.id}/fotos`, formData, {
        preserveScroll: true,
        onFinish: () => {
            uploadingPhoto.value = false;
            if (photoUploadInput.value) {
                photoUploadInput.value.value = '';
            }
        },
    });
};

const deletePhoto = (archivo: ArchivoAdjunto) => {
    if (!confirm('¿Desea eliminar esta fotografía de la orden?')) return;

    router.delete(`/taller/${props.orden.id}/fotos/${archivo.id}`, {
        preserveScroll: true,
    });
};

const openPhotoPreview = (url: string) => {
    previewPhotoUrl.value = url;
};

// ==========================================
// ORDER FINALIZATION (STOCK DEDUCTION & PASE A CAJA)
// ==========================================
const isCompleteModalOpen = ref(false);
const completeForm = useForm({
    trabajo_realizado: props.orden.orden_trabajo?.trabajo_realizado || '',
    proximo_servicio_km: props.orden.orden_trabajo?.proximo_servicio_km || '',
    proximo_servicio_fecha: props.orden.orden_trabajo?.proximo_servicio_fecha || '',
    valores_alineacion: props.orden.orden_trabajo?.valores_alineacion || {
        convergencia_del: '',
        camber_del: '',
        caster_del: '',
        alineacion_tras: '',
    },
});

const openCompleteModal = () => {
    completeForm.trabajo_realizado = props.orden.orden_trabajo?.trabajo_realizado || '';
    completeForm.proximo_servicio_km = props.orden.orden_trabajo?.proximo_servicio_km || '';
    completeForm.proximo_servicio_fecha = props.orden.orden_trabajo?.proximo_servicio_fecha || '';
    isCompleteModalOpen.value = true;
};

const submitComplete = () => {
    completeForm.post(`/taller/${props.orden.id}/finalizar`, {
        onSuccess: () => {
            isCompleteModalOpen.value = false;
        },
    });
};

// ==========================================
// ORDER CANCELLATION
// ==========================================
const isCancelModalOpen = ref(false);
const cancelForm = useForm({
    motivo: '',
});

const openCancelModal = () => {
    cancelForm.reset();
    isCancelModalOpen.value = true;
};

const submitCancel = () => {
    cancelForm.post(`/taller/${props.orden.id}/anular`, {
        onSuccess: () => {
            isCancelModalOpen.value = false;
        },
    });
};

// Alignment values local form
const alignmentValues = ref({
    convergencia_del: (props.orden.orden_trabajo?.valores_alineacion as any)?.convergencia_del || '',
    camber_del: (props.orden.orden_trabajo?.valores_alineacion as any)?.camber_del || '',
    caster_del: (props.orden.orden_trabajo?.valores_alineacion as any)?.caster_del || '',
    alineacion_tras: (props.orden.orden_trabajo?.valores_alineacion as any)?.alineacion_tras || '',
});

// ==========================================
// METADATA EDITING (VEHICLE, CLIENT, MECHANIC, TECHNICIAN)
// ==========================================
const isEditMetadataModalOpen = ref(false);
const isQuickRegisterModalOpen = ref(false);

interface ItemTecnicoDraft {
    id: number;
    descripcion: string;
    tecnico_ejecutor_id: number | string;
}

const metadataForm = useForm({
    vehiculo_id: (props.orden.vehiculo_id || '') as number | string,
    cliente_id: (props.orden.cliente_id || '') as number | string,
    tecnico_principal_id: (props.orden.orden_trabajo?.tecnico_principal_id || '') as number | string,
    kilometraje_ingreso: (props.orden.orden_trabajo?.kilometraje_ingreso ?? '') as number | string,
    diagnostico_ingreso: props.orden.orden_trabajo?.diagnostico_ingreso || '',
    trabajo_realizado: props.orden.orden_trabajo?.trabajo_realizado || '',
    observaciones: props.orden.observaciones || '',
    item_tecnicos: [] as ItemTecnicoDraft[],
    marcar_ficha_completa: false,
});

const openEditMetadataModal = () => {
    metadataForm.clearErrors();
    metadataForm.vehiculo_id = props.orden.vehiculo_id || '';
    metadataForm.cliente_id = props.orden.cliente_id || '';
    metadataForm.tecnico_principal_id = props.orden.orden_trabajo?.tecnico_principal_id || '';
    metadataForm.kilometraje_ingreso = props.orden.orden_trabajo?.kilometraje_ingreso ?? '';
    metadataForm.diagnostico_ingreso = props.orden.orden_trabajo?.diagnostico_ingreso || '';
    metadataForm.trabajo_realizado = props.orden.orden_trabajo?.trabajo_realizado || '';
    metadataForm.observaciones = props.orden.observaciones || '';
    metadataForm.marcar_ficha_completa = ! props.orden.orden_trabajo?.requiere_completar_ficha;
    metadataForm.item_tecnicos = (props.orden.items || [])
        .filter((it) => it.tipo_item === 'servicio')
        .map((it) => ({
            id: it.id,
            descripcion: it.descripcion_historica,
            tecnico_ejecutor_id: it.tecnico_ejecutor_id || '',
        }));
    isEditMetadataModalOpen.value = true;
};

const onMetadataVehiculoChange = () => {
    if (! metadataForm.vehiculo_id) return;
    const vehiculo = localVehiculos.value.find((v) => String(v.id) === String(metadataForm.vehiculo_id));
    if (! vehiculo) return;

    if (vehiculo.kilometraje_actual !== null && vehiculo.kilometraje_actual !== undefined && metadataForm.kilometraje_ingreso === '') {
        metadataForm.kilometraje_ingreso = vehiculo.kilometraje_actual;
    }

    if (props.puedeCambiarCliente && vehiculo.cliente_id) {
        const currentCliente = localClientes.value.find((c) => String(c.id) === String(metadataForm.cliente_id));
        if (! metadataForm.cliente_id || currentCliente?.ruc_ci === '44444401-7') {
            metadataForm.cliente_id = vehiculo.cliente_id;
        }
    }
};

const selectedMetadataVehiculo = computed(() => {
    if (! metadataForm.vehiculo_id) return null;
    return localVehiculos.value.find((v) => String(v.id) === String(metadataForm.vehiculo_id)) || null;
});

const handleQuickRegisterCreated = (data: { cliente: Cliente | null; vehiculo: Vehiculo }) => {
    if (data.cliente) {
        const idx = localClientes.value.findIndex((c) => c.id === data.cliente!.id);
        if (idx === -1) {
            localClientes.value.unshift(data.cliente);
        } else {
            localClientes.value[idx] = data.cliente;
        }
        if (props.puedeCambiarCliente) {
            metadataForm.cliente_id = data.cliente.id;
        }
    }

    const vIdx = localVehiculos.value.findIndex((v) => v.id === data.vehiculo.id);
    if (vIdx === -1) {
        localVehiculos.value.unshift(data.vehiculo);
    } else {
        localVehiculos.value[vIdx] = data.vehiculo;
    }

    metadataForm.vehiculo_id = data.vehiculo.id;
    if (data.vehiculo.kilometraje_actual !== null && data.vehiculo.kilometraje_actual !== undefined) {
        metadataForm.kilometraje_ingreso = data.vehiculo.kilometraje_actual;
    }
};

const submitEditMetadata = () => {
    metadataForm
        .transform((data) => ({
            vehiculo_id: data.vehiculo_id ? Number(data.vehiculo_id) : null,
            cliente_id: props.puedeCambiarCliente ? (data.cliente_id ? Number(data.cliente_id) : null) : props.orden.cliente_id,
            tecnico_principal_id: data.tecnico_principal_id ? Number(data.tecnico_principal_id) : null,
            kilometraje_ingreso: data.kilometraje_ingreso !== '' && data.kilometraje_ingreso !== null ? Number(data.kilometraje_ingreso) : null,
            diagnostico_ingreso: data.diagnostico_ingreso || null,
            trabajo_realizado: data.trabajo_realizado || null,
            observaciones: data.observaciones || null,
            item_tecnicos: data.item_tecnicos.map((it) => ({
                id: it.id,
                tecnico_ejecutor_id: it.tecnico_ejecutor_id ? Number(it.tecnico_ejecutor_id) : null,
            })),
            marcar_ficha_completa: Boolean(data.marcar_ficha_completa),
        }))
        .put(`/taller/${props.orden.id}/ficha`, {
            preserveScroll: true,
            onSuccess: () => {
                isEditMetadataModalOpen.value = false;
            },
        });
};

const markFichaCompleteWithoutVehicle = () => {
    router.put(
        `/taller/${props.orden.id}/ficha`,
        { marcar_ficha_completa: true },
        { preserveScroll: true }
    );
};
</script>

<template>
    <AppLayout :title="`Orden #${orden.numero_orden}`">
        <Head :title="`Orden #${orden.numero_orden}`" />

        <div class="space-y-6">
            <!-- Navigation Breadcrumb & Back -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <Link
                    href="/taller"
                    class="inline-flex items-center gap-2 text-sm font-medium text-[#757575] hover:text-[#221BE7] transition-colors"
                >
                    <AppIcon name="arrow-left" class-name="h-4 w-4" />
                    <span>Volver a Órdenes de Trabajo</span>
                </Link>

                <!-- Actions Top Bar -->
                <div class="flex flex-wrap items-center gap-2">
                    <!-- Editar Ficha / Vehículo / Técnico -->
                    <button
                        v-if="canEditMetadata"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-[#221BE7] bg-white px-3.5 py-2 text-xs font-bold text-[#221BE7] hover:bg-[#221BE7]/5 transition-colors"
                        @click="openEditMetadataModal"
                    >
                        <AppIcon name="edit" class-name="h-4 w-4" />
                        <span>Editar Ficha / Vehículo</span>
                    </button>

                    <!-- Imprimir Voucher -->
                    <Link
                        :href="`/taller/${orden.id}/imprimir`"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-xs font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                    >
                        <AppIcon name="printer" class-name="h-4 w-4 text-[#221BE7]" />
                        <span>Imprimir Voucher</span>
                    </Link>

                    <!-- Finalizar Trabajo (Pase a Caja) -->
                    <button
                        v-if="isEditable"
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl bg-amber-500 px-4 py-2 text-sm font-bold text-white shadow-sm hover:bg-amber-600 transition-colors"
                        @click="openCompleteModal"
                    >
                        <AppIcon name="check" class-name="h-4 w-4" />
                        <span>Finalizar Trabajo (Pase a Caja)</span>
                    </button>

                    <!-- Anular Orden -->
                    <button
                        v-if="orden.estado_operativo !== 'anulada' && orden.estado_operativo !== 'completada'"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-red-300 bg-white px-3.5 py-2 text-xs font-semibold text-red-600 hover:bg-red-50 transition-colors"
                        @click="openCancelModal"
                    >
                        <AppIcon name="trash" class-name="h-3.5 w-3.5" />
                        <span>Anular Orden</span>
                    </button>
                </div>
            </div>

            <!-- Pending Metadata Alert Banner -->
            <div
                v-if="canEditMetadata && orden.orden_trabajo?.requiere_completar_ficha"
                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs"
            >
                <div class="flex items-start gap-3">
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-amber-500 text-white">
                        <AppIcon name="alert-circle" class-name="h-4 w-4" />
                    </div>
                    <div>
                        <p class="font-bold text-amber-950">
                            Orden rápida pendiente de completar datos de ficha
                        </p>
                        <p class="text-amber-800 mt-0.5">
                            Esta orden se creó rápidamente solo con sus ítems. Puedes asignarle el vehículo, cliente, mecánico y técnico responsable o marcarla como completa si es venta sin vehículo.
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <button
                        type="button"
                        class="rounded-xl bg-[#221BE7] px-3.5 py-2 text-xs font-bold text-white shadow-xs hover:bg-[#1a14b8] transition-colors"
                        @click="openEditMetadataModal"
                    >
                        Completar Ficha
                    </button>
                    <button
                        type="button"
                        class="rounded-xl border border-amber-300 bg-white px-3 py-2 text-xs font-semibold text-amber-900 hover:bg-amber-100 transition-colors"
                        @click="markFichaCompleteWithoutVehicle"
                    >
                        Marcar Completa (Sin vehículo)
                    </button>
                </div>
            </div>

            <!-- Terminal Workbench Header Card -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white p-6 shadow-sm">
                <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between border-b border-[#E5E5E5] pb-5">
                    <div>
                        <div class="flex items-center gap-3">
                            <h1 class="text-2xl font-bold font-mono tracking-tight text-[#1A1A1A]">
                                {{ orden.numero_orden }}
                            </h1>
                            <span
                                :class="[
                                    'inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold',
                                    statusBadge.classes,
                                ]"
                            >
                                {{ statusBadge.label }}
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-[#757575]">
                            Fecha de ingreso: {{ formatDate(orden.fecha_emision) }} | Registrado por: {{ orden.creator?.name || 'Sistema' }}
                        </p>
                    </div>

                    <!-- Financial Total Summary Header -->
                    <div class="rounded-xl bg-[#F5F5F5] border border-[#E5E5E5] p-3 text-right">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Total a Facturar / Cobrar</span>
                        <p class="text-2xl font-extrabold text-[#221BE7]">
                            {{ formatGs(orden.total_general) }}
                        </p>
                        <p v-if="Number(orden.descuento_total) > 0" class="text-xs text-red-600">
                            Descuento aplicado: -{{ formatGs(orden.descuento_total) }}
                        </p>
                    </div>
                </div>

                <!-- Customer, Vehicle & Tech Badges Grid -->
                <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-3 text-sm">
                    <!-- Vehicle Info -->
                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5]/60 p-4">
                        <span class="text-xs font-bold uppercase tracking-wider text-[#757575] flex items-center gap-1.5">
                            <AppIcon name="car" class-name="h-4 w-4 text-[#221BE7]" />
                            <span>Vehículo</span>
                        </span>
                        <div class="mt-2 flex items-center gap-2">
                            <Link
                                v-if="orden.vehiculo"
                                :href="`/vehiculos/${orden.vehiculo.id}`"
                                class="group inline-flex items-center gap-1.5 rounded bg-black px-2.5 py-0.5 text-xs font-mono font-bold uppercase text-white hover:bg-[#221BE7] transition-colors"
                                title="Ver Ficha Clínica e Historial de Servicios"
                            >
                                <span>{{ orden.vehiculo.patente }}</span>
                                <AppIcon name="chevron-right" class-name="h-3 w-3 text-white/70 group-hover:text-white" />
                            </Link>
                            <span v-else class="rounded bg-black px-2.5 py-0.5 text-xs font-mono font-bold uppercase text-white">
                                S/D
                            </span>
                            <span class="font-bold text-[#1A1A1A]">
                                {{ orden.vehiculo?.modelo }}
                            </span>
                        </div>
                        <div class="mt-2 space-y-0.5 text-xs text-[#757575]">
                            <p>Cubierta habitual: <strong class="text-[#1A1A1A]">{{ orden.vehiculo?.medida_cubierta_habitual || 'No definida' }}</strong></p>
                            <p>Km de ingreso: <strong class="text-[#1A1A1A]">{{ orden.orden_trabajo?.kilometraje_ingreso?.toLocaleString() || '-' }} Km</strong></p>
                            <p v-if="orden.vehiculo?.mecanico_nombre || orden.vehiculo?.mecanico">
                                Mecánico asociado: <strong class="text-[#1A1A1A]">{{ orden.vehiculo.mecanico_nombre || orden.vehiculo.mecanico?.nombre_razon_social }}</strong>
                            </p>
                        </div>
                    </div>

                    <!-- Customer Info -->
                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5]/60 p-4">
                        <span class="text-xs font-bold uppercase tracking-wider text-[#757575] flex items-center gap-1.5">
                            <AppIcon name="user" class-name="h-4 w-4 text-[#221BE7]" />
                            <span>Cliente Titular</span>
                        </span>
                        <p class="mt-2 font-bold text-[#1A1A1A] line-clamp-1">
                            {{ orden.cliente?.nombre_razon_social }}
                        </p>
                        <div class="mt-2 space-y-0.5 text-xs text-[#757575]">
                            <p>RUC / CI: <strong class="text-[#1A1A1A]">{{ orden.cliente?.ruc_ci || 'S/D' }}</strong></p>
                            <p>Teléfono: <strong class="text-[#1A1A1A]">{{ orden.cliente?.telefono || 'No registrado' }}</strong></p>
                            <p v-if="orden.cliente?.permite_cuenta_corriente">
                                <span class="rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-bold text-emerald-800">
                                    Cuenta Corriente Habilitada
                                </span>
                            </p>
                        </div>
                    </div>

                    <!-- Technical Assignment -->
                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5]/60 p-4">
                        <span class="text-xs font-bold uppercase tracking-wider text-[#757575] flex items-center gap-1.5">
                            <AppIcon name="user-check" class-name="h-4 w-4 text-[#221BE7]" />
                            <span>Técnico Responsable</span>
                        </span>
                        <p class="mt-2 font-bold text-[#1A1A1A]">
                            {{ orden.orden_trabajo?.tecnico_principal?.nombre_completo || 'Sin técnico asignado' }}
                        </p>
                        <div class="mt-2 space-y-0.5 text-xs text-[#757575]">
                            <p>Especialidad: <strong class="text-[#1A1A1A]">{{ orden.orden_trabajo?.tecnico_principal?.cargo || 'General' }}</strong></p>
                            <p v-if="orden.orden_trabajo?.fecha_finalizacion">
                                Finalizado: <strong class="text-emerald-700">{{ formatDate(orden.orden_trabajo.fecha_finalizacion) }}</strong>
                            </p>
                            <p v-else class="text-amber-600 font-medium">Trabajo en ejecución</p>
                        </div>
                    </div>
                </div>

                <!-- Diagnosis and Preliminary notes -->
                <div v-if="orden.orden_trabajo?.diagnostico_ingreso || orden.observaciones" class="mt-4 rounded-xl border border-[#E5E5E5] bg-white p-3.5 text-xs">
                    <p v-if="orden.orden_trabajo?.diagnostico_ingreso" class="text-[#1A1A1A]">
                        <strong class="text-[#757575] uppercase text-[10px] tracking-wider block">Diagnóstico / Pedido inicial:</strong>
                        {{ orden.orden_trabajo.diagnostico_ingreso }}
                    </p>
                    <p v-if="orden.observaciones" class="mt-1 text-[#757575]">
                        <strong class="uppercase text-[10px] tracking-wider">Observaciones:</strong> {{ orden.observaciones }}
                    </p>
                </div>

                <!-- Reception Checklist & Vehicle Inspection (Collapsible) -->
                <div v-if="orden.orden_trabajo?.checklist_recepcion" class="mt-4 rounded-xl border border-[#E5E5E5] bg-white p-4 text-xs space-y-3">
                    <button
                        type="button"
                        class="w-full flex flex-wrap items-center justify-between gap-2 border-b border-[#E5E5E5] pb-2 text-left cursor-pointer hover:opacity-80 transition-opacity"
                        @click="isShowChecklistOpen = !isShowChecklistOpen"
                    >
                        <div class="flex items-center gap-2 font-bold text-[#1A1A1A]">
                            <AppIcon name="clipboard-check" class-name="h-4 w-4 text-[#221BE7]" />
                            <span>Checklist de Recepción e Inspección Inicial</span>
                            <span class="rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-800">
                                Registrado
                            </span>
                        </div>
                        <div class="flex items-center gap-3">
                            <div v-if="orden.orden_trabajo.checklist_recepcion.nivel_combustible" class="flex items-center gap-1.5">
                                <span class="text-[#757575] text-[11px]">Nivel de combustible:</span>
                                <span class="rounded-lg bg-[#221BE7]/10 px-2 py-0.5 font-bold font-mono text-[#221BE7] text-xs uppercase">
                                    {{ orden.orden_trabajo.checklist_recepcion.nivel_combustible }}
                                </span>
                            </div>
                            <AppIcon
                                name="chevron-down"
                                class-name="h-4 w-4 text-[#757575] transition-transform duration-200"
                                :class="{ 'rotate-180': isShowChecklistOpen }"
                            />
                        </div>
                    </button>

                    <div v-if="isShowChecklistOpen" class="space-y-3 pt-1">
                        <!-- Items present grid -->
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
                            <div class="flex items-center gap-1.5 p-2 rounded-lg bg-[#F5F5F5]">
                                <AppIcon
                                    :name="orden.orden_trabajo.checklist_recepcion.rueda_auxilio ? 'check' : 'x'"
                                    :class-name="`h-4 w-4 shrink-0 ${orden.orden_trabajo.checklist_recepcion.rueda_auxilio ? 'text-emerald-600' : 'text-red-500'}`"
                                />
                                <span :class="orden.orden_trabajo.checklist_recepcion.rueda_auxilio ? 'text-[#1A1A1A] font-medium' : 'text-[#757575] line-through'">
                                    Auxilio
                                </span>
                            </div>

                            <div class="flex items-center gap-1.5 p-2 rounded-lg bg-[#F5F5F5]">
                                <AppIcon
                                    :name="orden.orden_trabajo.checklist_recepcion.llave_cruz ? 'check' : 'x'"
                                    :class-name="`h-4 w-4 shrink-0 ${orden.orden_trabajo.checklist_recepcion.llave_cruz ? 'text-emerald-600' : 'text-red-500'}`"
                                />
                                <span :class="orden.orden_trabajo.checklist_recepcion.llave_cruz ? 'text-[#1A1A1A] font-medium' : 'text-[#757575] line-through'">
                                    Llave cruz
                                </span>
                            </div>

                            <div class="flex items-center gap-1.5 p-2 rounded-lg bg-[#F5F5F5]">
                                <AppIcon
                                    :name="orden.orden_trabajo.checklist_recepcion.gato_hidraulico ? 'check' : 'x'"
                                    :class-name="`h-4 w-4 shrink-0 ${orden.orden_trabajo.checklist_recepcion.gato_hidraulico ? 'text-emerald-600' : 'text-red-500'}`"
                                />
                                <span :class="orden.orden_trabajo.checklist_recepcion.gato_hidraulico ? 'text-[#1A1A1A] font-medium' : 'text-[#757575] line-through'">
                                    Gato hidráulico
                                </span>
                            </div>

                            <div class="flex items-center gap-1.5 p-2 rounded-lg bg-[#F5F5F5]">
                                <AppIcon
                                    :name="orden.orden_trabajo.checklist_recepcion.tuerca_seguridad ? 'check' : 'x'"
                                    :class-name="`h-4 w-4 shrink-0 ${orden.orden_trabajo.checklist_recepcion.tuerca_seguridad ? 'text-emerald-600' : 'text-red-500'}`"
                                />
                                <span :class="orden.orden_trabajo.checklist_recepcion.tuerca_seguridad ? 'text-[#1A1A1A] font-medium' : 'text-[#757575] line-through'">
                                    Tuerca seguridad
                                </span>
                            </div>

                            <div class="flex items-center gap-1.5 p-2 rounded-lg bg-[#F5F5F5]">
                                <AppIcon
                                    :name="orden.orden_trabajo.checklist_recepcion.documentos_vehiculo ? 'check' : 'x'"
                                    :class-name="`h-4 w-4 shrink-0 ${orden.orden_trabajo.checklist_recepcion.documentos_vehiculo ? 'text-emerald-600' : 'text-red-500'}`"
                                />
                                <span :class="orden.orden_trabajo.checklist_recepcion.documentos_vehiculo ? 'text-[#1A1A1A] font-medium' : 'text-[#757575] line-through'">
                                    Documentos
                                </span>
                            </div>

                            <div class="flex items-center gap-1.5 p-2 rounded-lg bg-[#F5F5F5]">
                                <AppIcon
                                    :name="orden.orden_trabajo.checklist_recepcion.antena ? 'check' : 'x'"
                                    :class-name="`h-4 w-4 shrink-0 ${orden.orden_trabajo.checklist_recepcion.antena ? 'text-emerald-600' : 'text-red-500'}`"
                                />
                                <span :class="orden.orden_trabajo.checklist_recepcion.antena ? 'text-[#1A1A1A] font-medium' : 'text-[#757575] line-through'">
                                    Antena
                                </span>
                            </div>

                            <div class="flex items-center gap-1.5 p-2 rounded-lg bg-[#F5F5F5]">
                                <AppIcon
                                    :name="orden.orden_trabajo.checklist_recepcion.taza_rueda ? 'check' : 'x'"
                                    :class-name="`h-4 w-4 shrink-0 ${orden.orden_trabajo.checklist_recepcion.taza_rueda ? 'text-emerald-600' : 'text-red-500'}`"
                                />
                                <span :class="orden.orden_trabajo.checklist_recepcion.taza_rueda ? 'text-[#1A1A1A] font-medium' : 'text-[#757575] line-through'">
                                    Tazas
                                </span>
                            </div>

                            <div class="flex items-center gap-1.5 p-2 rounded-lg bg-[#F5F5F5]">
                                <AppIcon
                                    :name="orden.orden_trabajo.checklist_recepcion.luces_funcionando ? 'check' : 'x'"
                                    :class-name="`h-4 w-4 shrink-0 ${orden.orden_trabajo.checklist_recepcion.luces_funcionando ? 'text-emerald-600' : 'text-red-500'}`"
                                />
                                <span :class="orden.orden_trabajo.checklist_recepcion.luces_funcionando ? 'text-[#1A1A1A] font-medium' : 'text-[#757575] line-through'">
                                    Luces OK
                                </span>
                            </div>
                        </div>

                        <!-- Scratches & Reception notes -->
                        <div
                            v-if="orden.orden_trabajo.checklist_recepcion.rayones_abolladuras || orden.orden_trabajo.checklist_recepcion.observaciones_recepcion"
                            class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-[#E5E5E5]"
                        >
                            <div v-if="orden.orden_trabajo.checklist_recepcion.rayones_abolladuras">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Rayones o Daños Previos:</span>
                                <p class="text-xs text-[#1A1A1A] mt-0.5 bg-[#F5F5F5] p-2 rounded-lg">
                                    {{ orden.orden_trabajo.checklist_recepcion.rayones_abolladuras }}
                                </p>
                            </div>
                            <div v-if="orden.orden_trabajo.checklist_recepcion.observaciones_recepcion">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-[#757575]">Observaciones de Recepción:</span>
                                <p class="text-xs text-[#1A1A1A] mt-0.5 bg-[#F5F5F5] p-2 rounded-lg">
                                    {{ orden.orden_trabajo.checklist_recepcion.observaciones_recepcion }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 1: UNIFIED ITEMS (PRODUCTS & SERVICES) -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white shadow-sm overflow-hidden">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between border-b border-[#E5E5E5] p-5">
                    <div>
                        <h2 class="text-base font-bold text-[#1A1A1A] flex items-center gap-2">
                            <AppIcon name="package" class-name="h-5 w-5 text-[#221BE7]" />
                            <span>Carga Unificada de Ítems (Productos y Servicios)</span>
                        </h2>
                        <p class="text-xs text-[#757575]">
                            Cubiertas, repuestos y mano de obra con congelamiento de costo histórico y liquidación de IVA.
                        </p>
                    </div>

                    <button
                        v-if="isEditable"
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-[#1b15be] transition-colors"
                        @click="openAddItemModal"
                    >
                        <AppIcon name="plus" class-name="h-4 w-4" />
                        <span>Agregar Producto o Servicio</span>
                    </button>
                </div>

                <!-- Items Table -->
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-[#1A1A1A]">
                        <thead class="border-b border-[#E5E5E5] bg-[#F5F5F5] text-xs font-semibold uppercase tracking-wider text-[#757575]">
                            <tr>
                                <th class="px-5 py-3">Tipo</th>
                                <th class="px-5 py-3">Descripción</th>
                                <th class="px-5 py-3">Técnico Ejecutor</th>
                                <th class="px-5 py-3 text-center">Cant.</th>
                                <th class="px-5 py-3 text-right">Precio Unit.</th>
                                <th class="px-5 py-3 text-right">Desc. Unit.</th>
                                <th class="px-5 py-3 text-right">Subtotal Bruto</th>
                                <th class="px-5 py-3 text-center">Tasa IVA</th>
                                <th class="px-5 py-3 text-right">IVA Liq.</th>
                                <th class="px-5 py-3 text-right">Subtotal Neto</th>
                                <th v-if="isEditable" class="px-5 py-3 text-center">Quitar</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E5E5E5]">
                            <tr
                                v-for="item in orden.items"
                                :key="item.id"
                                class="hover:bg-[#F5F5F5]/50 transition-colors"
                            >
                                <td class="whitespace-nowrap px-5 py-3.5">
                                    <span
                                        :class="[
                                            'rounded-md px-2 py-0.5 text-[10px] font-bold uppercase',
                                            item.tipo_item === 'servicio'
                                                ? 'bg-blue-100 text-blue-800'
                                                : 'bg-emerald-100 text-emerald-800',
                                        ]"
                                    >
                                        {{ item.tipo_item }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 font-medium text-[#1A1A1A]">
                                    {{ item.descripcion_historica }}
                                    <span v-if="item.producto?.medida_cubierta" class="text-xs text-[#757575] ml-1">
                                        [{{ item.producto.medida_cubierta }}]
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-xs text-[#757575]">
                                    {{ item.tecnico_ejecutor?.nombre_completo || '-' }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-center font-bold">
                                    {{ item.cantidad }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-right text-[#757575]">
                                    {{ formatGs(item.precio_unitario_con_iva) }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-right text-red-600 font-mono text-xs">
                                    {{ Number(item.descuento_monto) > 0 ? `-${formatGs(item.descuento_monto)}` : '-' }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-right font-bold text-[#1A1A1A]">
                                    {{ formatGs(item.subtotal_bruto) }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-center text-xs">
                                    <span class="rounded bg-neutral-100 px-1.5 py-0.5 font-semibold text-neutral-700">
                                        {{ item.tasa_iva }}%
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-right text-xs text-[#757575]">
                                    {{ formatGs(item.subtotal_iva) }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-right text-xs text-[#757575]">
                                    {{ formatGs(item.subtotal_neto_sin_iva) }}
                                </td>
                                <td v-if="isEditable" class="whitespace-nowrap px-5 py-3.5 text-center">
                                    <button
                                        type="button"
                                        class="rounded-lg p-1.5 text-red-500 hover:bg-red-50 hover:text-red-700 transition-colors"
                                        title="Eliminar ítem"
                                        @click="deleteItem(item)"
                                    >
                                        <AppIcon name="trash" class-name="h-4 w-4" />
                                    </button>
                                </td>
                            </tr>

                            <tr v-if="!orden.items || orden.items.length === 0">
                                <td :colspan="isEditable ? 11 : 10" class="px-5 py-8 text-center text-xs text-[#757575]">
                                    No hay ítems cargados en esta orden. Pulsa "Agregar Producto o Servicio" para imputar tareas o repuestos.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Financial Breakdown Totals Box -->
                <div class="border-t border-[#E5E5E5] bg-[#F5F5F5] p-5">
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
                        <div>
                            <span class="text-[#757575]">Gravadas 10% (Base):</span>
                            <p class="font-bold text-[#1A1A1A]">{{ formatGs(orden.total_gravado_10) }}</p>
                        </div>
                        <div>
                            <span class="text-[#757575]">Liquidación IVA 10%:</span>
                            <p class="font-bold text-[#1A1A1A]">{{ formatGs(orden.total_iva_10) }}</p>
                        </div>
                        <div>
                            <span class="text-[#757575]">Gravadas 5% + IVA 5%:</span>
                            <p class="font-bold text-[#1A1A1A]">{{ formatGs(Number(orden.total_gravado_5) + Number(orden.total_iva_5)) }}</p>
                        </div>
                        <div>
                            <span class="text-[#757575]">Exentas:</span>
                            <p class="font-bold text-[#1A1A1A]">{{ formatGs(orden.total_exento) }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 2: MULTI-PHOTO GALLERY (3 STAGES) -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white shadow-sm overflow-hidden p-6 space-y-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between border-b border-[#E5E5E5] pb-4">
                    <div>
                        <h2 class="text-base font-bold text-[#1A1A1A] flex items-center gap-2">
                            <AppIcon name="camera" class-name="h-5 w-5 text-[#221BE7]" />
                            <span>Galería Multifotos de Evidencia Técnica</span>
                        </h2>
                        <p class="text-xs text-[#757575]">
                            Registro visual obligatorio por etapa: estado de ingreso, alineadora 3D en proceso y vehículo terminado al egreso.
                        </p>
                    </div>

                    <!-- Hidden file input -->
                    <input
                        ref="photoUploadInput"
                        type="file"
                        accept="image/*"
                        class="hidden"
                        @change="handlePhotoSelected"
                    />

                    <button
                        v-if="canEditMetadata"
                        type="button"
                        :disabled="uploadingPhoto"
                        class="inline-flex items-center gap-2 rounded-xl bg-neutral-900 px-4 py-2 text-xs font-semibold text-white hover:bg-black disabled:opacity-50 transition-colors"
                        @click="triggerPhotoUpload"
                    >
                        <AppIcon name="upload" class-name="h-4 w-4" />
                        <span>{{ uploadingPhoto ? 'Subiendo Fotografía...' : `Subir Foto a "${activePhotoStage.toUpperCase()}"` }}</span>
                    </button>
                </div>

                <!-- Stage Selection Tabs -->
                <div class="flex rounded-xl bg-[#F5F5F5] p-1 border border-[#E5E5E5] gap-1">
                    <button
                        type="button"
                        :class="[
                            'flex-1 rounded-lg py-2 text-xs font-bold transition-colors flex items-center justify-center gap-2',
                            activePhotoStage === 'ingreso'
                                ? 'bg-white text-[#221BE7] shadow-sm'
                                : 'text-[#757575] hover:text-[#1A1A1A]',
                        ]"
                        @click="activePhotoStage = 'ingreso'"
                    >
                        <span>1. Ingreso / Recepción</span>
                        <span class="rounded-full bg-neutral-200 px-2 py-0.2 text-[10px] text-neutral-800">
                            {{ (orden.orden_trabajo?.archivos || []).filter(a => a.categoria_archivo === 'ingreso').length }}
                        </span>
                    </button>

                    <button
                        type="button"
                        :class="[
                            'flex-1 rounded-lg py-2 text-xs font-bold transition-colors flex items-center justify-center gap-2',
                            activePhotoStage === 'proceso'
                                ? 'bg-white text-[#221BE7] shadow-sm'
                                : 'text-[#757575] hover:text-[#1A1A1A]',
                        ]"
                        @click="activePhotoStage = 'proceso'"
                    >
                        <span>2. Proceso / Alineadora 3D</span>
                        <span class="rounded-full bg-neutral-200 px-2 py-0.2 text-[10px] text-neutral-800">
                            {{ (orden.orden_trabajo?.archivos || []).filter(a => a.categoria_archivo === 'proceso').length }}
                        </span>
                    </button>

                    <button
                        type="button"
                        :class="[
                            'flex-1 rounded-lg py-2 text-xs font-bold transition-colors flex items-center justify-center gap-2',
                            activePhotoStage === 'egreso'
                                ? 'bg-white text-[#221BE7] shadow-sm'
                                : 'text-[#757575] hover:text-[#1A1A1A]',
                        ]"
                        @click="activePhotoStage = 'egreso'"
                    >
                        <span>3. Egreso / Terminado</span>
                        <span class="rounded-full bg-neutral-200 px-2 py-0.2 text-[10px] text-neutral-800">
                            {{ (orden.orden_trabajo?.archivos || []).filter(a => a.categoria_archivo === 'egreso').length }}
                        </span>
                    </button>
                </div>

                <!-- Photos Grid for active stage -->
                <div v-if="filteredPhotos.length > 0" class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <div
                        v-for="photo in filteredPhotos"
                        :key="photo.id"
                        class="group relative overflow-hidden rounded-xl border border-[#E5E5E5] bg-[#F5F5F5]"
                    >
                        <img
                            :src="photo.url"
                            :alt="photo.nombre_original"
                            class="h-44 w-full object-cover cursor-pointer hover:scale-105 transition-transform duration-200"
                            @click="openPhotoPreview(photo.url)"
                        />

                        <!-- Photo Overlay Footer -->
                        <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/80 via-black/40 to-transparent p-2 text-[11px] text-white">
                            <p class="truncate font-medium">{{ photo.nombre_original }}</p>
                            <p class="text-[10px] text-neutral-300">{{ formatBytes(photo.peso_bytes) }}</p>
                        </div>

                        <!-- Delete Button Overlay -->
                        <button
                            v-if="canEditMetadata"
                            type="button"
                            class="absolute top-2 right-2 rounded-lg bg-red-600/90 p-1.5 text-white opacity-0 group-hover:opacity-100 transition-opacity hover:bg-red-700"
                            title="Eliminar foto"
                            @click="deletePhoto(photo)"
                        >
                            <AppIcon name="trash" class-name="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>

                <!-- Empty Photos State -->
                <div
                    v-else
                    class="flex flex-col items-center justify-center rounded-xl border-2 border-dashed border-[#E5E5E5] p-8 text-center"
                >
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-[#F5F5F5] text-[#757575]">
                        <AppIcon name="camera" class-name="h-6 w-6" />
                    </div>
                    <p class="mt-2 text-sm font-semibold text-[#1A1A1A]">
                        Sin evidencias en la etapa de {{ activePhotoStage.toUpperCase() }}
                    </p>
                    <p class="text-xs text-[#757575] mt-1 max-w-sm">
                        Sube fotos de la pantalla de alineadora, desgaste o vehículo para respaldo y trazabilidad técnica.
                    </p>
                    <button
                        v-if="canEditMetadata"
                        type="button"
                        class="mt-3 inline-flex items-center gap-1.5 rounded-lg border border-[#221BE7] bg-white px-3 py-1.5 text-xs font-semibold text-[#221BE7] hover:bg-[#221BE7]/5"
                        @click="triggerPhotoUpload"
                    >
                        <AppIcon name="upload" class-name="h-3.5 w-3.5" />
                        <span>Subir fotografía ahora</span>
                    </button>
                </div>
            </div>

            <!-- SECTION 3: ALIGNMENT VALUES & WORK PERFORMED -->
            <div class="rounded-xl border border-[#E5E5E5] bg-white shadow-sm p-6 space-y-4">
                <div class="border-b border-[#E5E5E5] pb-3">
                    <h2 class="text-base font-bold text-[#1A1A1A] flex items-center gap-2">
                        <AppIcon name="wrench" class-name="h-5 w-5 text-[#221BE7]" />
                        <span>Valores de Alineación 3D y Trabajo Realizado</span>
                    </h2>
                    <p class="text-xs text-[#757575]">
                        Parámetros geométricos registrados durante la prueba en alineadora.
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-xs">
                        <span class="text-[#757575] block font-semibold">Convergencia Delantera:</span>
                        <p class="font-mono font-bold text-sm text-[#1A1A1A] mt-1">
                            {{ (orden.orden_trabajo?.valores_alineacion as any)?.convergencia_del || 'No registrada' }}
                        </p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-xs">
                        <span class="text-[#757575] block font-semibold">Cámber Delantero:</span>
                        <p class="font-mono font-bold text-sm text-[#1A1A1A] mt-1">
                            {{ (orden.orden_trabajo?.valores_alineacion as any)?.camber_del || 'No registrado' }}
                        </p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-xs">
                        <span class="text-[#757575] block font-semibold">Cáster Delantero:</span>
                        <p class="font-mono font-bold text-sm text-[#1A1A1A] mt-1">
                            {{ (orden.orden_trabajo?.valores_alineacion as any)?.caster_del || 'No registrado' }}
                        </p>
                    </div>

                    <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-xs">
                        <span class="text-[#757575] block font-semibold">Alineación Trasera:</span>
                        <p class="font-mono font-bold text-sm text-[#1A1A1A] mt-1">
                            {{ (orden.orden_trabajo?.valores_alineacion as any)?.alineacion_tras || 'No registrada' }}
                        </p>
                    </div>
                </div>

                <div v-if="orden.orden_trabajo?.trabajo_realizado" class="rounded-xl border border-emerald-200 bg-emerald-50/50 p-4 text-xs">
                    <strong class="text-emerald-900 block font-bold text-sm">Resumen de Trabajo Realizado:</strong>
                    <p class="mt-1 text-emerald-800 whitespace-pre-line">{{ orden.orden_trabajo.trabajo_realizado }}</p>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- MODAL: AGREGAR ITEM (PRODUCTO / SERVICIO) -->
        <!-- ========================================== -->
        <Modal :show="isAddItemModalOpen" max-width="lg" @close="isAddItemModalOpen = false">
            <div class="p-6 space-y-4">
                <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-3">
                    <h3 class="text-base font-bold text-[#1A1A1A]">
                        Agregar Ítem a la Orden #{{ orden.numero_orden }}
                    </h3>
                    <button type="button" class="text-[#757575] hover:text-[#1A1A1A]" @click="isAddItemModalOpen = false">
                        <AppIcon name="x" class-name="h-5 w-5" />
                    </button>
                </div>

                <!-- Item Type Tab Switcher -->
                <div class="flex rounded-xl bg-[#F5F5F5] p-1 border border-[#E5E5E5]">
                    <button
                        type="button"
                        :class="[
                            'flex-1 rounded-lg py-2 text-xs font-bold transition-colors',
                            itemTab === 'servicio'
                                ? 'bg-white text-[#221BE7] shadow-sm'
                                : 'text-[#757575] hover:text-[#1A1A1A]',
                        ]"
                        @click="itemTab = 'servicio'"
                    >
                        Mano de Obra / Servicio
                    </button>

                    <button
                        type="button"
                        :class="[
                            'flex-1 rounded-lg py-2 text-xs font-bold transition-colors',
                            itemTab === 'producto'
                                ? 'bg-white text-[#221BE7] shadow-sm'
                                : 'text-[#757575] hover:text-[#1A1A1A]',
                        ]"
                        @click="itemTab = 'producto'"
                    >
                        Cubierta / Producto
                    </button>
                </div>

                <form @submit.prevent="submitAddItem" class="space-y-4">
                    <!-- Service Selector -->
                    <div v-if="itemTab === 'servicio'">
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Seleccionar Servicio <span class="text-red-500">*</span>
                        </label>
                        <select
                            v-model="itemForm.catalogo_servicio_id"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                            required
                            @change="onServiceSelect"
                        >
                            <option value="">-- Seleccionar --</option>
                            <option
                                v-for="s in servicios"
                                :key="s.id"
                                :value="s.id"
                            >
                                {{ s.nombre }} — {{ formatGs(s.precio_base) }} (IVA {{ s.tasa_iva }}%)
                            </option>
                        </select>
                    </div>

                    <!-- Product Selector -->
                    <div v-else>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Seleccionar Producto / Cubierta <span class="text-red-500">*</span>
                        </label>
                        <select
                            v-model="itemForm.producto_id"
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                            required
                            @change="onProductSelect"
                        >
                            <option value="">-- Seleccionar --</option>
                            <option
                                v-for="p in productos"
                                :key="p.id"
                                :value="p.id"
                            >
                                {{ p.nombre }} [Stock: {{ p.stock_actual }}] — {{ formatGs(p.precio_venta_sugerido) }}
                            </option>
                        </select>
                    </div>

                    <!-- Quantity & Price Row -->
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Cantidad <span class="text-red-500">*</span>
                            </label>
                            <input
                                v-model.number="itemForm.cantidad"
                                type="number"
                                step="any"
                                min="0.01"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                                required
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Precio Unitario (con IVA) <span class="text-red-500">*</span>
                            </label>
                            <input
                                v-model.number="itemForm.precio_unitario_con_iva"
                                type="number"
                                min="0"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                                required
                            />
                        </div>
                    </div>

                    <!-- Discount & Executor Tech -->
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Descuento Unitario (Gs.)
                            </label>
                            <input
                                v-model.number="itemForm.descuento_monto"
                                type="number"
                                min="0"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Técnico Ejecutor (Comisión)
                            </label>
                            <select
                                v-model="itemForm.tecnico_ejecutor_id"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                            >
                                <option value="">-- Mismo técnico principal --</option>
                                <option
                                    v-for="t in tecnicos"
                                    :key="t.id"
                                    :value="t.id"
                                >
                                    {{ t.nombre_completo }} ({{ t.cargo }})
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Computed Total Preview in Modal -->
                    <div class="rounded-xl bg-[#221BE7]/5 border border-[#221BE7]/20 p-3 text-right">
                        <span class="text-xs text-[#757575]">Subtotal a agregar:</span>
                        <p class="text-lg font-bold text-[#221BE7]">
                            {{ formatGs((itemForm.cantidad || 0) * ((itemForm.precio_unitario_con_iva || 0) - (itemForm.descuento_monto || 0))) }}
                        </p>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-semibold text-[#1A1A1A]"
                            @click="isAddItemModalOpen = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="itemForm.processing"
                            class="rounded-xl bg-[#221BE7] px-5 py-2 text-xs font-semibold text-white hover:bg-[#1b15be] disabled:opacity-50"
                        >
                            {{ itemForm.processing ? 'Agregando...' : 'Confirmar e Imputar a Orden' }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- ========================================== -->
        <!-- MODAL: FINALIZAR ORDEN (PASE A CAJA) -->
        <!-- ========================================== -->
        <Modal :show="isCompleteModalOpen" max-width="lg" @close="isCompleteModalOpen = false">
            <div class="p-6 space-y-4">
                <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-3">
                    <h3 class="text-base font-bold text-[#1A1A1A] flex items-center gap-2">
                        <AppIcon name="check" class-name="h-5 w-5 text-amber-600" />
                        <span>Finalizar Trabajo y Pasar a Caja</span>
                    </h3>
                    <button type="button" class="text-[#757575] hover:text-[#1A1A1A]" @click="isCompleteModalOpen = false">
                        <AppIcon name="x" class-name="h-5 w-5" />
                    </button>
                </div>

                <!-- Stock Deduction Notice -->
                <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-900 space-y-1">
                    <p class="font-bold flex items-center gap-1.5">
                        <AppIcon name="alert-triangle" class-name="h-4 w-4 text-amber-700" />
                        <span>Confirmación de Descuento en Kardex</span>
                    </p>
                    <p>
                        Al finalizar esta orden, se descontará automáticamente el stock físico de las cubiertas y repuestos imputados en el inventario, y la orden quedará disponible en la bandeja de cobros del cajero.
                    </p>
                </div>

                <form @submit.prevent="submitComplete" class="space-y-4">
                    <!-- Work Performed Text -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Detalle del Trabajo Realizado
                        </label>
                        <textarea
                            v-model="completeForm.trabajo_realizado"
                            rows="3"
                            placeholder="Ej: Se realizó alineación de tren delantero con corrección de convergencia + montaje y balanceo de 2 cubiertas..."
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                        ></textarea>
                    </div>

                    <!-- Alignment values in completion -->
                    <div class="border border-[#E5E5E5] rounded-xl p-3 bg-[#F5F5F5] space-y-2">
                        <span class="text-xs font-bold text-[#1A1A1A] block">Anotaciones de Alineación 3D:</span>
                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <input
                                v-model="completeForm.valores_alineacion.convergencia_del"
                                type="text"
                                placeholder="Convergencia Del."
                                class="rounded-lg border border-[#E5E5E5] bg-white p-2"
                            />
                            <input
                                v-model="completeForm.valores_alineacion.camber_del"
                                type="text"
                                placeholder="Cámber Del."
                                class="rounded-lg border border-[#E5E5E5] bg-white p-2"
                            />
                            <input
                                v-model="completeForm.valores_alineacion.caster_del"
                                type="text"
                                placeholder="Cáster Del."
                                class="rounded-lg border border-[#E5E5E5] bg-white p-2"
                            />
                            <input
                                v-model="completeForm.valores_alineacion.alineacion_tras"
                                type="text"
                                placeholder="Alineación Trasera"
                                class="rounded-lg border border-[#E5E5E5] bg-white p-2"
                            />
                        </div>
                    </div>

                    <!-- Next Service Recommendation -->
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Próximo Servicio (Km)
                            </label>
                            <input
                                v-model.number="completeForm.proximo_servicio_km"
                                type="number"
                                placeholder="Ej: 135000"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Próximo Servicio (Fecha)
                            </label>
                            <input
                                v-model="completeForm.proximo_servicio_fecha"
                                type="date"
                                class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                            />
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-[#E5E5E5]">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-semibold text-[#1A1A1A]"
                            @click="isCompleteModalOpen = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="completeForm.processing"
                            class="rounded-xl bg-amber-600 px-5 py-2 text-xs font-bold text-white hover:bg-amber-700 disabled:opacity-50"
                        >
                            {{ completeForm.processing ? 'Procesando Kardex...' : 'Finalizar y Pasar a Bandeja de Caja' }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- ========================================== -->
        <!-- MODAL: ANULAR ORDEN -->
        <!-- ========================================== -->
        <Modal :show="isCancelModalOpen" max-width="md" @close="isCancelModalOpen = false">
            <div class="p-6 space-y-4">
                <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-3">
                    <h3 class="text-base font-bold text-red-600 flex items-center gap-2">
                        <AppIcon name="alert-triangle" class-name="h-5 w-5" />
                        <span>Anular Orden de Trabajo #{{ orden.numero_orden }}</span>
                    </h3>
                    <button type="button" class="text-[#757575] hover:text-[#1A1A1A]" @click="isCancelModalOpen = false">
                        <AppIcon name="x" class-name="h-5 w-5" />
                    </button>
                </div>

                <p class="text-xs text-[#757575]">
                    Indica el motivo de la anulación. Esta acción quedará registrada en el historial inmutable de auditoría.
                </p>

                <form @submit.prevent="submitCancel" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Motivo de Anulación <span class="text-red-500">*</span>
                        </label>
                        <textarea
                            v-model="cancelForm.motivo"
                            rows="3"
                            required
                            placeholder="Ej: Cliente desistió por tiempo de espera prolongado..."
                            class="mt-1.5 w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-sm text-[#1A1A1A] focus:border-red-500 focus:bg-white"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-2">
                        <button
                            type="button"
                            class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-semibold text-[#1A1A1A]"
                            @click="isCancelModalOpen = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            :disabled="cancelForm.processing"
                            class="rounded-xl bg-red-600 px-5 py-2 text-xs font-bold text-white hover:bg-red-700 disabled:opacity-50"
                        >
                            {{ cancelForm.processing ? 'Anulando...' : 'Confirmar Anulación' }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- ========================================== -->
        <!-- LIGHTBOX PREVIEW MODAL -->
        <!-- ========================================== -->
        <Modal :show="previewPhotoUrl !== null" max-width="2xl" @close="previewPhotoUrl = null">
            <div class="p-4 space-y-3">
                <div class="flex justify-end">
                    <button type="button" class="text-[#757575] hover:text-[#1A1A1A]" @click="previewPhotoUrl = null">
                        <AppIcon name="x" class-name="h-5 w-5" />
                    </button>
                </div>
                <div v-if="previewPhotoUrl" class="flex items-center justify-center">
                    <img :src="previewPhotoUrl" alt="Foto Ampliada" class="max-h-[80vh] w-auto rounded-xl object-contain" />
                </div>
            </div>
        </Modal>

        <!-- ========================================== -->
        <!-- EDIT WORK ORDER METADATA MODAL -->
        <!-- ========================================== -->
        <Modal :show="isEditMetadataModalOpen" title="Editar Ficha de Orden de Trabajo" max-width="2xl" @close="isEditMetadataModalOpen = false">
            <form @submit.prevent="submitEditMetadata" class="space-y-4">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <!-- Vehículo -->
                    <div class="sm:col-span-2">
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                Vehículo / Chapa <span class="text-xs font-normal text-[#757575] normal-case">(Opcional)</span>
                            </label>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 text-xs font-bold text-[#221BE7] hover:underline"
                                @click="isQuickRegisterModalOpen = true"
                            >
                                <AppIcon name="plus" class-name="h-3.5 w-3.5" />
                                <span>Alta Rápida Cliente y Vehículo</span>
                            </button>
                        </div>
                        <select
                            v-model="metadataForm.vehiculo_id"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            @change="onMetadataVehiculoChange"
                        >
                            <option value="">-- Sin vehículo asignado --</option>
                            <option
                                v-for="v in localVehiculos"
                                :key="v.id"
                                :value="v.id"
                            >
                                {{ v.patente }} — {{ v.modelo }} ({{ v.cliente?.nombre_razon_social || 'Sin dueño' }})
                            </option>
                        </select>
                        <p v-if="selectedMetadataVehiculo?.mecanico_nombre || selectedMetadataVehiculo?.mecanico" class="mt-1 text-[11px] text-[#221BE7] font-semibold">
                            Mecánico asociado al vehículo: {{ selectedMetadataVehiculo.mecanico_nombre || selectedMetadataVehiculo.mecanico?.nombre_razon_social }}
                        </p>
                        <p v-if="metadataForm.errors.vehiculo_id" class="mt-1 text-xs text-red-600">
                            {{ metadataForm.errors.vehiculo_id }}
                        </p>
                    </div>

                    <!-- Cliente Titular -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A] mb-1">
                            Cliente Titular
                        </label>
                        <select
                            v-model="metadataForm.cliente_id"
                            :disabled="!puedeCambiarCliente"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white disabled:opacity-60"
                        >
                            <option value="">-- Sin cliente --</option>
                            <option
                                v-for="c in localClientes"
                                :key="c.id"
                                :value="c.id"
                            >
                                {{ c.nombre_razon_social }} {{ c.ruc_ci ? `(${c.ruc_ci})` : '' }}
                            </option>
                        </select>
                        <p v-if="!puedeCambiarCliente" class="mt-1 text-[11px] text-amber-700">
                            Cliente bloqueado porque la orden ya está facturada o acumulada en cuenta corriente.
                        </p>
                        <p v-if="metadataForm.errors.cliente_id" class="mt-1 text-xs text-red-600">
                            {{ metadataForm.errors.cliente_id }}
                        </p>
                    </div>

                    <!-- Técnico Principal -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A] mb-1">
                            Técnico Responsable
                        </label>
                        <select
                            v-model="metadataForm.tecnico_principal_id"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                        >
                            <option value="">-- Sin técnico asignado --</option>
                            <option
                                v-for="t in tecnicos"
                                :key="t.id"
                                :value="t.id"
                            >
                                {{ t.nombre_completo }} ({{ t.cargo }})
                            </option>
                        </select>
                        <p v-if="metadataForm.errors.tecnico_principal_id" class="mt-1 text-xs text-red-600">
                            {{ metadataForm.errors.tecnico_principal_id }}
                        </p>
                    </div>

                    <!-- Kilometraje de Ingreso -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A] mb-1">
                            Kilometraje de Ingreso (Km)
                        </label>
                        <input
                            v-model="metadataForm.kilometraje_ingreso"
                            type="number"
                            min="0"
                            placeholder="Ej: 125000"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                        />
                    </div>

                    <!-- Diagnóstico / Trabajo Realizado -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A] mb-1">
                            Trabajo Realizado / Diagnóstico
                        </label>
                        <input
                            v-model="metadataForm.trabajo_realizado"
                            type="text"
                            placeholder="Detalle breve del servicio ejecutado..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3.5 py-2.5 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                        />
                    </div>

                    <!-- Observaciones -->
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold uppercase tracking-wider text-[#1A1A1A] mb-1">
                            Observaciones
                        </label>
                        <textarea
                            v-model="metadataForm.observaciones"
                            rows="2"
                            placeholder="Notas adicionales, mecánico externo, aclaraciones..."
                            class="w-full rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-3 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                        ></textarea>
                    </div>
                </div>

                <!-- Asignación de técnico ejecutor por servicio (para comisiones) -->
                <div v-if="metadataForm.item_tecnicos.length > 0" class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5]/60 p-3.5 space-y-2.5">
                    <p class="text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                        Técnico Ejecutor por Servicio (Comisiones)
                    </p>
                    <div
                        v-for="itemTec in metadataForm.item_tecnicos"
                        :key="itemTec.id"
                        class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 rounded-lg bg-white border border-[#E5E5E5] px-3 py-2"
                    >
                        <span class="text-xs font-medium text-[#1A1A1A]">{{ itemTec.descripcion }}</span>
                        <select
                            v-model="itemTec.tecnico_ejecutor_id"
                            class="rounded-lg border border-[#E5E5E5] bg-[#F5F5F5] px-2.5 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                        >
                            <option value="">-- Sin técnico --</option>
                            <option v-for="t in tecnicos" :key="t.id" :value="t.id">
                                {{ t.nombre_completo }}
                            </option>
                        </select>
                    </div>
                </div>

                <!-- Checkbox marcar ficha completa -->
                <label class="flex items-center gap-2 rounded-xl border border-[#E5E5E5] bg-[#F5F5F5]/60 px-3.5 py-2.5 text-xs font-medium text-[#1A1A1A] cursor-pointer">
                    <input
                        v-model="metadataForm.marcar_ficha_completa"
                        type="checkbox"
                        class="h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                    />
                    <span>Marcar ficha como completa (quitar aviso de notificaciones pendientes)</span>
                </label>

                <div class="flex items-center justify-end gap-3 pt-2 border-t border-[#E5E5E5]">
                    <button
                        type="button"
                        class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-semibold text-[#1A1A1A]"
                        @click="isEditMetadataModalOpen = false"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        :disabled="metadataForm.processing"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-5 py-2 text-xs font-bold text-white hover:bg-[#1b15be] disabled:opacity-50"
                    >
                        <AppIcon name="check" class-name="h-4 w-4" />
                        <span>{{ metadataForm.processing ? 'Guardando...' : 'Guardar Ficha' }}</span>
                    </button>
                </div>
            </form>
        </Modal>

        <QuickClientVehicleModal
            :show="isQuickRegisterModalOpen"
            :clientes="localClientes"
            :mecanicos="mecanicos"
            :marcas="marcas"
            :initial-cliente-id="metadataForm.cliente_id"
            @close="isQuickRegisterModalOpen = false"
            @created="handleQuickRegisterCreated"
        />
    </AppLayout>
</template>
