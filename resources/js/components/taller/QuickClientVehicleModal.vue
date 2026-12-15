<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { quickRegisterClientVehicle } from '../../actions/App/Http/Controllers/WorkOrderController';
import type { Cliente, Marca, Vehiculo } from '../../types';
import AppIcon from '../ui/AppIcon.vue';
import Modal from '../ui/Modal.vue';

const props = withDefaults(
    defineProps<{
        show: boolean;
        clientes: Cliente[];
        mecanicos?: Cliente[];
        marcas?: Marca[];
        initialClienteId?: number | string;
    }>(),
    {
        mecanicos: () => [],
        marcas: () => [],
        initialClienteId: '',
    }
);

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'created', data: { cliente: Cliente | null; vehiculo: Vehiculo }): void;
}>();

const clienteModo = ref<'nuevo' | 'existente'>('nuevo');

const http = useHttp({
    cliente_id: '' as number | string,
    nombre_razon_social: '',
    ruc_ci: '',
    telefono: '',
    patente: '',
    marca_id: '' as number | string,
    modelo: '',
    color: '',
    anio: null as number | null,
    kilometraje_actual: null as number | null,
    medida_cubierta_habitual: '',
    mecanico_id: '' as number | string,
    mecanico_nombre: '',
    mecanico_telefono: '',
    observaciones: '',
});

const serverErrorMessage = ref('');

const resetForm = () => {
    http.reset();
    http.clearErrors();
    serverErrorMessage.value = '';
    if (props.initialClienteId) {
        clienteModo.value = 'existente';
        http.cliente_id = props.initialClienteId;
    } else {
        clienteModo.value = 'nuevo';
        http.cliente_id = '';
    }
};

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen) {
            resetForm();
        }
    }
);

const handlePatenteInput = (e: Event) => {
    const target = e.target as HTMLInputElement;
    http.patente = target.value.toUpperCase();
};

const handleClose = () => {
    emit('close');
};

const submit = () => {
    serverErrorMessage.value = '';
    http.clearErrors();

    const payload = {
        cliente_id: clienteModo.value === 'existente' && http.cliente_id ? Number(http.cliente_id) : null,
        nombre_razon_social: clienteModo.value === 'nuevo' && http.nombre_razon_social ? http.nombre_razon_social.trim() : null,
        ruc_ci: clienteModo.value === 'nuevo' && http.ruc_ci ? http.ruc_ci.trim() : null,
        telefono: http.telefono ? http.telefono.trim() : null,
        patente: http.patente.trim().toUpperCase(),
        marca_id: http.marca_id ? Number(http.marca_id) : null,
        modelo: http.modelo.trim(),
        color: http.color ? http.color.trim() : null,
        anio: http.anio ? Number(http.anio) : null,
        kilometraje_actual: http.kilometraje_actual !== null && http.kilometraje_actual !== ('' as unknown)
            ? Number(http.kilometraje_actual)
            : null,
        medida_cubierta_habitual: http.medida_cubierta_habitual ? http.medida_cubierta_habitual.trim() : null,
        mecanico_id: http.mecanico_id ? Number(http.mecanico_id) : null,
        mecanico_nombre: http.mecanico_nombre ? http.mecanico_nombre.trim() : null,
        mecanico_telefono: http.mecanico_telefono ? http.mecanico_telefono.trim() : null,
        observaciones: http.observaciones ? http.observaciones.trim() : null,
    };

    http.transform(() => payload).post(quickRegisterClientVehicle.url(), {
        onSuccess: (responseData: unknown) => {
            const data = responseData as { cliente?: Cliente | null; vehiculo?: Vehiculo; message?: string };
            if (data?.vehiculo) {
                emit('created', {
                    cliente: data.cliente ?? null,
                    vehiculo: data.vehiculo,
                });
                handleClose();
            }
        },
        onError: (errors: Record<string, string>) => {
            if (errors?.message) {
                serverErrorMessage.value = errors.message;
            }
        },
    });
};
</script>

<template>
    <Modal :show="show" max-width="2xl" @close="handleClose">
        <div class="space-y-6">
            <!-- Modal Header -->
            <div class="flex items-start gap-3 border-b border-[#E5E5E5] pb-4">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#221BE7]/10 text-[#221BE7]">
                    <AppIcon name="car" class-name="h-6 w-6" />
                </div>
                <div>
                    <h3 class="text-lg font-bold text-[#1A1A1A]">
                        Registro Rápido: Cliente y Vehículo
                    </h3>
                    <p class="text-xs text-[#757575]">
                        Registra en un solo paso al propietario y al vehículo para abrir la orden sin salir de taller.
                    </p>
                </div>
            </div>

            <!-- General Server Error Alert if any -->
            <div
                v-if="serverErrorMessage"
                class="flex items-center gap-2 rounded-xl border border-red-200 bg-red-50 p-3 text-xs font-semibold text-red-700"
            >
                <AppIcon name="alert-circle" class-name="h-4 w-4 shrink-0" />
                <span>{{ serverErrorMessage }}</span>
            </div>

            <form @submit.prevent="submit" class="space-y-4">
                <!-- Personas Asociadas -->
                <div class="rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] p-4 space-y-4">
                    <div class="flex items-center gap-2 border-b border-[#E5E5E5] pb-2">
                        <AppIcon name="users" class-name="h-4 w-4 text-[#221BE7]" />
                        <span class="text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                            Personas Asociadas al Vehículo
                        </span>
                    </div>

                    <!-- Dueño / Cliente Titular -->
                    <div class="space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                            <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider">
                                1. Cliente Propietario / Dueño <span class="text-xs font-normal text-[#757575] normal-case">(Opcional)</span>
                            </label>

                            <!-- Segmented Mode Toggle -->
                            <div class="inline-flex rounded-lg border border-[#E5E5E5] bg-white p-0.5 text-xs self-start sm:self-auto">
                                <button
                                    type="button"
                                    class="rounded-md px-2.5 py-1 font-medium transition-colors"
                                    :class="clienteModo === 'nuevo' ? 'bg-[#221BE7] text-white shadow-sm' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                    @click="clienteModo = 'nuevo'"
                                >
                                    + Nuevo Cliente
                                </button>
                                <button
                                    type="button"
                                    class="rounded-md px-2.5 py-1 font-medium transition-colors"
                                    :class="clienteModo === 'existente' ? 'bg-[#221BE7] text-white shadow-sm' : 'text-[#757575] hover:text-[#1A1A1A]'"
                                    @click="clienteModo = 'existente'"
                                >
                                    Cliente Ya Registrado
                                </button>
                            </div>
                        </div>

                        <!-- Mode: Existing Client Selector -->
                        <div v-if="clienteModo === 'existente'">
                            <select
                                v-model="http.cliente_id"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                :class="{ 'border-red-500': http.errors.cliente_id }"
                            >
                                <option value="">-- Sin cliente asignado (Opcional) --</option>
                                <option
                                    v-for="c in clientes"
                                    :key="c.id"
                                    :value="c.id"
                                >
                                    {{ c.nombre_razon_social }} {{ c.ruc_ci ? `(${c.ruc_ci})` : '' }}
                                </option>
                            </select>
                            <p class="mt-1 text-[11px] text-[#757575]">
                                Titular legal del vehículo
                            </p>
                            <p v-if="http.errors.cliente_id" class="mt-1 text-xs text-red-600">
                                {{ http.errors.cliente_id }}
                            </p>
                        </div>

                        <!-- Mode: New Client Inputs -->
                        <div v-else class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-semibold text-[#757575] uppercase tracking-wider mb-1">
                                    Nombre Completo o Razón Social <span class="text-xs font-normal text-[#757575] normal-case">(Opcional)</span>
                                </label>
                                <input
                                    v-model="http.nombre_razon_social"
                                    type="text"
                                    placeholder="Ej: Juan Carlos Pérez o Transporte San Blas S.A."
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                    :class="{ 'border-red-500': http.errors.nombre_razon_social }"
                                />
                                <p v-if="http.errors.nombre_razon_social" class="mt-1 text-xs text-red-600">
                                    {{ http.errors.nombre_razon_social }}
                                </p>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-[#757575] uppercase tracking-wider mb-1">
                                    RUC o Cédula de Identidad
                                </label>
                                <input
                                    v-model="http.ruc_ci"
                                    type="text"
                                    placeholder="Ej: 4567890-1 o 3456789"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                    :class="{ 'border-red-500': http.errors.ruc_ci }"
                                />
                                <p v-if="http.errors.ruc_ci" class="mt-1 text-xs text-red-600">
                                    {{ http.errors.ruc_ci }}
                                </p>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-[#757575] uppercase tracking-wider mb-1">
                                    Teléfono / WhatsApp
                                </label>
                                <input
                                    v-model="http.telefono"
                                    type="text"
                                    placeholder="Ej: 0981 123 456"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                    :class="{ 'border-red-500': http.errors.telefono }"
                                />
                                <p v-if="http.errors.telefono" class="mt-1 text-xs text-red-600">
                                    {{ http.errors.telefono }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Mecánico o Taller Externo -->
                    <div class="border-t border-[#E5E5E5] pt-3 space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                                2. Mecánico o Taller Externo <span class="text-xs font-normal text-[#757575] normal-case">(Opcional)</span>
                            </label>
                            <select
                                v-model="http.mecanico_id"
                                class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                :class="{ 'border-red-500': http.errors.mecanico_id }"
                            >
                                <option value="">Seleccione taller registrado (si aplica)...</option>
                                <option
                                    v-for="m in (mecanicos && mecanicos.length > 0 ? mecanicos : clientes)"
                                    :key="m.id"
                                    :value="m.id"
                                >
                                    {{ m.nombre_razon_social }} {{ m.telefono ? `(${m.telefono})` : '' }}
                                </option>
                            </select>
                            <p v-if="http.errors.mecanico_id" class="mt-1 text-xs text-red-600">
                                {{ http.errors.mecanico_id }}
                            </p>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-[#757575] uppercase tracking-wider mb-1">
                                    Nombre del Mecánico que lo trae
                                </label>
                                <input
                                    v-model="http.mecanico_nombre"
                                    type="text"
                                    placeholder="Ej. Ramón Valdés (o taller no registrado)"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                    :class="{ 'border-red-500': http.errors.mecanico_nombre }"
                                />
                                <p v-if="http.errors.mecanico_nombre" class="mt-1 text-xs text-red-600">
                                    {{ http.errors.mecanico_nombre }}
                                </p>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-[#757575] uppercase tracking-wider mb-1">
                                    Teléfono del Mecánico
                                </label>
                                <input
                                    v-model="http.mecanico_telefono"
                                    type="text"
                                    placeholder="Ej. 0981 889900"
                                    class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                                    :class="{ 'border-red-500': http.errors.mecanico_telefono }"
                                />
                                <p v-if="http.errors.mecanico_telefono" class="mt-1 text-xs text-red-600">
                                    {{ http.errors.mecanico_telefono }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Datos Técnicos del Vehículo -->
                <div>
                    <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                        Chapa / Patente (Mercosur o Tradicional) *
                    </label>
                    <input
                        :value="http.patente"
                        type="text"
                        maxlength="15"
                        placeholder="Ej. ABC 123 o ABCD 123"
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm uppercase font-mono font-bold text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        :class="{ 'border-red-500': http.errors.patente }"
                        @input="handlePatenteInput"
                    />
                    <p class="mt-1 text-[11px] text-[#757575]">Se guarda normalizada automáticamente en mayúsculas sin guiones.</p>
                    <p v-if="http.errors.patente" class="mt-1 text-xs text-red-600">
                        {{ http.errors.patente }}
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Marca de Vehículo
                        </label>
                        <select
                            v-model="http.marca_id"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            :class="{ 'border-red-500': http.errors.marca_id }"
                        >
                            <option value="">Seleccione marca (Toyota, Ford, etc.)...</option>
                            <option v-for="m in marcas" :key="m.id" :value="m.id">
                                {{ m.nombre }}
                            </option>
                        </select>
                        <p v-if="http.errors.marca_id" class="mt-1 text-xs text-red-600">
                            {{ http.errors.marca_id }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Modelo *
                        </label>
                        <input
                            v-model="http.modelo"
                            type="text"
                            placeholder="Ej. Hilux D/C 4x4 o Onix"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            :class="{ 'border-red-500': http.errors.modelo }"
                        />
                        <p v-if="http.errors.modelo" class="mt-1 text-xs text-red-600">
                            {{ http.errors.modelo }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Año
                        </label>
                        <input
                            v-model.number="http.anio"
                            type="number"
                            min="1950"
                            :max="new Date().getFullYear() + 1"
                            placeholder="Ej. 2022"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            :class="{ 'border-red-500': http.errors.anio }"
                        />
                        <p v-if="http.errors.anio" class="mt-1 text-xs text-red-600">
                            {{ http.errors.anio }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Color
                        </label>
                        <input
                            v-model="http.color"
                            type="text"
                            placeholder="Ej. Gris plata"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            :class="{ 'border-red-500': http.errors.color }"
                        />
                        <p v-if="http.errors.color" class="mt-1 text-xs text-red-600">
                            {{ http.errors.color }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Medida Habitual Cubiertas
                        </label>
                        <input
                            v-model="http.medida_cubierta_habitual"
                            type="text"
                            placeholder="Ej. 265/70 R16"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm font-mono text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            :class="{ 'border-red-500': http.errors.medida_cubierta_habitual }"
                        />
                        <p v-if="http.errors.medida_cubierta_habitual" class="mt-1 text-xs text-red-600">
                            {{ http.errors.medida_cubierta_habitual }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                            Kilometraje Actual
                        </label>
                        <input
                            v-model.number="http.kilometraje_actual"
                            type="number"
                            min="0"
                            placeholder="Ej. 120000"
                            class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                            :class="{ 'border-red-500': http.errors.kilometraje_actual }"
                        />
                        <p v-if="http.errors.kilometraje_actual" class="mt-1 text-xs text-red-600">
                            {{ http.errors.kilometraje_actual }}
                        </p>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#1A1A1A] uppercase tracking-wider mb-1">
                        Observaciones
                    </label>
                    <textarea
                        v-model="http.observaciones"
                        rows="2"
                        placeholder="Nro. de móvil, notas de tren delantero, especificaciones..."
                        class="w-full rounded-xl border border-[#E5E5E5] bg-white px-3.5 py-2 text-sm text-[#1A1A1A] focus:border-[#221BE7] focus:outline-none focus:ring-1 focus:ring-[#221BE7]"
                        :class="{ 'border-red-500': http.errors.observaciones }"
                    />
                    <p v-if="http.errors.observaciones" class="mt-1 text-xs text-red-600">
                        {{ http.errors.observaciones }}
                    </p>
                </div>

                <!-- Footer Actions -->
                <div class="flex items-center justify-end gap-3 pt-2 border-t border-[#E5E5E5]">
                    <button
                        type="button"
                        class="rounded-xl border border-[#E5E5E5] bg-white px-4 py-2.5 text-sm font-semibold text-[#1A1A1A] hover:bg-[#F5F5F5] transition-colors"
                        @click="handleClose"
                    >
                        Cancelar
                    </button>

                    <button
                        type="submit"
                        :disabled="http.processing"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#221BE7] px-5 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-[#1b15be] focus:outline-none focus:ring-2 focus:ring-[#221BE7] focus:ring-offset-2 disabled:opacity-50 transition-colors"
                    >
                        <AppIcon name="check" class-name="h-4 w-4" />
                        <span>{{ http.processing ? 'Guardando...' : 'Guardar y Seleccionar' }}</span>
                    </button>
                </div>
            </form>
        </div>
    </Modal>
</template>
