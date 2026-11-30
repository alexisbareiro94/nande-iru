<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppIcon from '../ui/AppIcon.vue';
import Modal from '../ui/Modal.vue';

const props = defineProps<{
    show: boolean;
    tipo: 'productos' | 'servicios';
    uploadUrl: string;
    templateUrl: string;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const page = usePage();
const fileInputRef = ref<HTMLInputElement | null>(null);
const isDragging = ref(false);
const localErrors = ref<string[]>([]);

const form = useForm({
    archivo: null as File | null,
    actualizar_existentes: false,
});

const isProductos = computed(() => props.tipo === 'productos');

const modalTitle = computed(() =>
    isProductos.value ? 'Importar Productos desde Excel (.xlsx)' : 'Importar Servicios desde Excel (.xlsx)'
);

const columnsSpec = computed(() => {
    if (isProductos.value) {
        return [
            { name: 'nombre', required: true, hint: 'Nombre del producto (máx. 180)' },
            { name: 'precio_venta', required: true, hint: 'Precio en Gs. (>= 0)' },
            { name: 'codigo_sku', required: false, hint: 'SKU único por empresa' },
            { name: 'categoria', required: false, hint: 'Se crea si no existe' },
            { name: 'marca', required: false, hint: 'Se crea si no existe' },
            { name: 'proveedor', required: false, hint: 'Razón social o RUC registrado' },
            { name: 'medida_cubierta', required: false, hint: 'Ej. 205/55 R16' },
            { name: 'costo_unitario', required: false, hint: 'Costo en Gs. (default 0)' },
            { name: 'tasa_iva', required: false, hint: '10, 5 o 0 (default 10)' },
            { name: 'stock_inicial', required: false, hint: 'Solo para nuevos (Kardex)' },
            { name: 'stock_minimo', required: false, hint: 'Umbral bajo stock (default 0)' },
            { name: 'activo', required: false, hint: 'SI / NO (default SI)' },
        ];
    }

    return [
        { name: 'nombre', required: true, hint: 'Nombre único (máx. 150)' },
        { name: 'precio_base', required: true, hint: 'Precio en Gs. (>= 0)' },
        { name: 'codigo', required: false, hint: 'Código único por empresa' },
        { name: 'categoria', required: false, hint: 'Se crea si no existe' },
        { name: 'descripcion', required: false, hint: 'Detalle técnico (máx. 1000)' },
        { name: 'costo_operativo', required: false, hint: 'Costo estimado (default 0)' },
        { name: 'tasa_iva', required: false, hint: '10, 5 o 0 (default 10)' },
        { name: 'duracion_min', required: false, hint: 'Entero >= 1 (minutos)' },
        { name: 'activo', required: false, hint: 'SI / NO (default SI)' },
    ];
});

const flashImportErrors = computed<string[]>(() => {
    const flash = page.props.flash as { importErrors?: string[] | null } | undefined;
    return Array.isArray(flash?.importErrors) ? flash.importErrors : [];
});

const displayedErrors = computed<string[]>(() => {
    if (localErrors.value.length > 0) {
        return localErrors.value;
    }

    return flashImportErrors.value;
});

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen) {
            form.reset();
            form.clearErrors();
            localErrors.value = [];
            if (fileInputRef.value) {
                fileInputRef.value.value = '';
            }
        }
    }
);

const formatFileSize = (bytes: number) => {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
};

const selectFile = (file: File | null) => {
    localErrors.value = [];
    form.clearErrors();

    if (!file) {
        form.archivo = null;
        return;
    }

    if (!file.name.toLowerCase().endsWith('.xlsx')) {
        form.archivo = null;
        localErrors.value = ['Solo se permiten archivos de Excel en formato .xlsx.'];
        return;
    }

    if (file.size > 5 * 1024 * 1024) {
        form.archivo = null;
        localErrors.value = ['El archivo supera el tamaño máximo permitido de 5 MB.'];
        return;
    }

    form.archivo = file;
};

const handleFileChange = (event: Event) => {
    const target = event.target as HTMLInputElement;
    selectFile(target.files?.[0] ?? null);
};

const handleDrop = (event: DragEvent) => {
    isDragging.value = false;
    selectFile(event.dataTransfer?.files?.[0] ?? null);
};

const removeFile = () => {
    form.archivo = null;
    localErrors.value = [];
    form.clearErrors();
    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
};

const handleClose = () => {
    if (form.processing) {
        return;
    }
    emit('close');
};

const submitImport = () => {
    if (!form.archivo) {
        localErrors.value = ['Seleccione un archivo Excel (.xlsx) antes de continuar.'];
        return;
    }

    localErrors.value = [];
    form.post(props.uploadUrl, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            emit('close');
        },
    });
};
</script>

<template>
    <Modal :show="show" :title="modalTitle" max-width="2xl" @close="handleClose">
        <form class="space-y-5" @submit.prevent="submitImport">
            <!-- Paso 1: Plantilla Oficial -->
            <div class="rounded-2xl border border-[#221BE7]/20 bg-[#ecebfe]/40 p-4 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-[#221BE7]">
                            1. Descargue la plantilla oficial
                        </p>
                        <p class="text-xs text-[#1A1A1A] mt-0.5">
                            Utilice este archivo como base para respetar el formato exacto de columnas. Incluye ejemplos y una hoja de instrucciones con sus catálogos actuales.
                        </p>
                    </div>
                    <a
                        :href="templateUrl"
                        download
                        class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-[#221BE7] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#1a14b5] transition-colors"
                    >
                        <AppIcon name="download" class-name="h-4 w-4" />
                        <span>Descargar Plantilla (.xlsx)</span>
                    </a>
                </div>

                <!-- Columnas esperadas -->
                <div class="rounded-xl border border-[#E5E5E5] bg-white p-3">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-[#757575] mb-2">
                        Columnas aceptadas (obligatorias con <span class="text-red-600">*</span>)
                    </p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1.5 text-[11px]">
                        <div
                            v-for="col in columnsSpec"
                            :key="col.name"
                            class="flex items-baseline justify-between gap-2 border-b border-[#F5F5F5] pb-1"
                        >
                            <span class="font-mono font-semibold text-[#1A1A1A]">
                                {{ col.name }}<span v-if="col.required" class="text-red-600"> *</span>
                            </span>
                            <span class="text-[#757575] text-right truncate">{{ col.hint }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Paso 2: Subir archivo -->
            <div class="space-y-3">
                <p class="text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                    2. Suba el archivo completado (.xlsx)
                </p>

                <div
                    class="rounded-2xl border-2 border-dashed p-5 text-center transition-colors"
                    :class="[
                        isDragging
                            ? 'border-[#221BE7] bg-[#ecebfe]/30'
                            : 'border-[#E5E5E5] bg-[#F5F5F5]/60 hover:border-[#221BE7]/50',
                    ]"
                    @dragover.prevent="isDragging = true"
                    @dragleave.prevent="isDragging = false"
                    @drop.prevent="handleDrop"
                >
                    <input
                        ref="fileInputRef"
                        type="file"
                        accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                        class="hidden"
                        @change="handleFileChange"
                    />

                    <div v-if="!form.archivo" class="flex flex-col items-center gap-2">
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white border border-[#E5E5E5] text-[#221BE7]">
                            <AppIcon name="upload" class-name="h-5 w-5" />
                        </span>
                        <p class="text-xs font-medium text-[#1A1A1A]">
                            Arrastre su archivo <span class="font-mono font-semibold">.xlsx</span> aquí o
                            <button
                                type="button"
                                class="font-semibold text-[#221BE7] hover:underline"
                                @click="fileInputRef?.click()"
                            >
                                búsquelo en su equipo
                            </button>
                        </p>
                        <p class="text-[11px] text-[#757575]">
                            Máximo 1.000 filas y 5 MB. Si se detecta algún error, no se cargará ningún registro hasta corregirlo.
                        </p>
                    </div>

                    <div v-else class="flex items-center justify-between gap-3 rounded-xl border border-[#E5E5E5] bg-white px-4 py-3 text-left">
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-700">
                                <AppIcon name="file-text" class-name="h-4 w-4" />
                            </span>
                            <div class="min-w-0">
                                <p class="text-xs font-semibold text-[#1A1A1A] truncate">
                                    {{ form.archivo.name }}
                                </p>
                                <p class="text-[11px] text-[#757575]">
                                    {{ formatFileSize(form.archivo.size) }}
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="rounded-lg p-1.5 text-[#757575] hover:bg-red-50 hover:text-red-600 transition-colors"
                            title="Quitar archivo"
                            @click="removeFile"
                        >
                            <AppIcon name="x" class-name="h-4 w-4" />
                        </button>
                    </div>
                </div>

                <!-- Opción actualizar existentes -->
                <label class="flex items-start gap-2.5 rounded-xl border border-[#E5E5E5] bg-white p-3 cursor-pointer">
                    <input
                        v-model="form.actualizar_existentes"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-[#E5E5E5] text-[#221BE7] focus:ring-[#221BE7]"
                    />
                    <span class="text-xs text-[#1A1A1A]">
                        <span class="font-semibold block">Actualizar registros existentes</span>
                        <span class="text-[11px] text-[#757575]">
                            {{
                                isProductos
                                    ? 'Si un producto con el mismo codigo_sku ya existe, actualiza sus datos y precios (sin modificar el stock actual del Kardex).'
                                    : 'Si un servicio con el mismo codigo o nombre ya existe, actualiza su tarifa y configuración.'
                            }}
                        </span>
                    </span>
                </label>
            </div>

            <!-- Errores de validación -->
            <div
                v-if="form.errors.archivo || displayedErrors.length > 0"
                class="rounded-2xl border border-red-200 bg-red-50 p-4 space-y-2"
            >
                <div class="flex items-center gap-2 text-red-700">
                    <AppIcon name="alert-circle" class-name="h-4 w-4 shrink-0" />
                    <p class="text-xs font-bold">
                        {{ form.errors.archivo || 'No se pudo completar la importación.' }}
                    </p>
                </div>

                <ul
                    v-if="displayedErrors.length > 0"
                    class="max-h-48 overflow-y-auto space-y-1 pl-5 list-disc text-xs text-red-700"
                >
                    <li v-for="(err, idx) in displayedErrors" :key="idx">
                        {{ err }}
                    </li>
                </ul>
            </div>

            <!-- Botones -->
            <div class="flex items-center justify-end gap-2 pt-3 border-t border-[#E5E5E5]">
                <button
                    type="button"
                    :disabled="form.processing"
                    class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2 text-xs font-medium text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors disabled:opacity-50"
                    @click="handleClose"
                >
                    Cancelar
                </button>
                <button
                    type="submit"
                    :disabled="form.processing || !form.archivo"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-4 py-2 text-xs font-semibold text-white hover:bg-[#1a14b5] transition-colors disabled:opacity-50"
                >
                    <AppIcon name="upload" class-name="h-4 w-4" />
                    <span>{{ form.processing ? 'Validando e importando...' : 'Importar Archivo Excel' }}</span>
                </button>
            </div>
        </form>
    </Modal>
</template>
