<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { quickStoreClient } from '@/actions/App/Http/Controllers/FacturacionController';
import AppIcon from '../ui/AppIcon.vue';

export interface BillingClientOption {
    id: number;
    nombre_razon_social: string;
    ruc_ci?: string | null;
    telefono?: string | null;
    tipo_cliente?: string | null;
    direccion?: string | null;
}

const props = withDefaults(
    defineProps<{
        clientes: BillingClientOption[];
        modelValue: number | null;
        label?: string;
        placeholder?: string;
    }>(),
    {
        label: 'Cliente a quien acumular la factura',
        placeholder: 'Buscar cliente por nombre, razón social o RUC/CI...',
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', value: number | null): void;
    (e: 'client-created', cliente: BillingClientOption): void;
}>();

const searchQuery = ref('');
const showQuickCreate = ref(false);
const localCreatedClients = ref<BillingClientOption[]>([]);

const quickHttp = useHttp<
    {
        nombre_razon_social: string;
        ruc_ci: string;
        telefono: string;
        tipo_cliente: 'particular' | 'flota';
    },
    { cliente: BillingClientOption }
>({
    nombre_razon_social: '',
    ruc_ci: '',
    telefono: '',
    tipo_cliente: 'particular',
});

const allClients = computed<BillingClientOption[]>(() => {
    const byId = new Map<number, BillingClientOption>();
    for (const c of props.clientes) {
        byId.set(c.id, c);
    }
    for (const c of localCreatedClients.value) {
        byId.set(c.id, c);
    }
    return Array.from(byId.values()).sort((a, b) =>
        a.nombre_razon_social.localeCompare(b.nombre_razon_social, 'es'),
    );
});

const selectedClient = computed<BillingClientOption | null>(() => {
    if (props.modelValue === null) {
        return null;
    }
    return allClients.value.find((c) => c.id === props.modelValue) ?? null;
});

const filteredClients = computed<BillingClientOption[]>(() => {
    const q = searchQuery.value.trim().toLowerCase();
    const list = allClients.value;
    if (!q) {
        return list.slice(0, 40);
    }
    return list
        .filter(
            (c) =>
                c.nombre_razon_social.toLowerCase().includes(q) ||
                (c.ruc_ci || '').toLowerCase().includes(q) ||
                (c.telefono || '').toLowerCase().includes(q),
        )
        .slice(0, 40);
});

const selectClient = (cliente: BillingClientOption) => {
    emit('update:modelValue', cliente.id);
    showQuickCreate.value = false;
};

const clearSelection = () => {
    emit('update:modelValue', null);
};

const openQuickCreate = () => {
    quickHttp.clearErrors();
    if (searchQuery.value.trim() && !quickHttp.nombre_razon_social) {
        const q = searchQuery.value.trim();
        if (/^[\d-]+$/.test(q)) {
            quickHttp.ruc_ci = q;
        } else {
            quickHttp.nombre_razon_social = q;
        }
    }
    showQuickCreate.value = true;
};

const submitQuickCreate = () => {
    quickHttp.post(quickStoreClient.url(), {
        onSuccess: (response) => {
            if (response?.cliente) {
                localCreatedClients.value.push(response.cliente);
                emit('client-created', response.cliente);
                emit('update:modelValue', response.cliente.id);
                quickHttp.reset();
                searchQuery.value = '';
                showQuickCreate.value = false;
            }
        },
    });
};
</script>

<template>
    <div class="space-y-2.5">
        <div class="flex items-center justify-between gap-2">
            <label class="block text-[11px] font-bold uppercase tracking-wider text-[#1A1A1A]">
                {{ label }}
            </label>
            <button
                type="button"
                class="inline-flex items-center gap-1 rounded-lg border border-[#221BE7]/30 bg-white px-2.5 py-1 text-[11px] font-bold text-[#221BE7] transition hover:bg-[#221BE7]/5"
                @click="showQuickCreate ? (showQuickCreate = false) : openQuickCreate()"
            >
                <AppIcon :name="showQuickCreate ? 'x' : 'user-plus'" class-name="h-3.5 w-3.5" />
                <span>{{ showQuickCreate ? 'Volver al buscador' : 'Nuevo cliente rápido' }}</span>
            </button>
        </div>

        <!-- Cliente seleccionado actualmente -->
        <div
            v-if="selectedClient && !showQuickCreate"
            class="flex items-center justify-between gap-3 rounded-xl border-2 border-blue-500 bg-white p-3 shadow-xs"
        >
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-blue-600 text-white">
                        <AppIcon name="check" class-name="h-3 w-3" />
                    </span>
                    <p class="truncate text-xs font-extrabold text-[#1A1A1A]">
                        {{ selectedClient.nombre_razon_social }}
                    </p>
                </div>
                <p class="mt-0.5 pl-7 font-mono text-[11px] text-[#757575]">
                    RUC/CI: {{ selectedClient.ruc_ci || 'Sin RUC/CI' }}
                    <span v-if="selectedClient.telefono" class="ml-2">
                        &bull; Tel: {{ selectedClient.telefono }}
                    </span>
                </p>
            </div>
            <button
                type="button"
                class="shrink-0 rounded-lg border border-[#E5E5E5] bg-[#F5F5F5] px-2.5 py-1 text-[11px] font-bold text-[#1A1A1A] transition hover:bg-neutral-200"
                @click="clearSelection"
            >
                Cambiar
            </button>
        </div>

        <!-- Formulario inline de creación rápida de cliente -->
        <div
            v-if="showQuickCreate"
            class="space-y-3 rounded-xl border border-[#221BE7]/25 bg-white p-3.5 shadow-xs"
        >
            <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-2">
                <span class="text-xs font-bold text-[#1A1A1A]">
                    Registrar Nuevo Cliente para Facturación
                </span>
                <span class="text-[10px] font-medium text-[#757575]">
                    Se seleccionará automáticamente
                </span>
            </div>

            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-[10px] font-bold uppercase text-[#757575]">
                        Nombre o Razón Social *
                    </label>
                    <input
                        v-model="quickHttp.nombre_razon_social"
                        type="text"
                        placeholder="Ej: Transportes del Sur S.A."
                        class="w-full rounded-lg border border-[#E5E5E5] bg-[#FAFAFA] px-2.5 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                    />
                    <p v-if="quickHttp.errors.nombre_razon_social" class="mt-0.5 text-[11px] font-medium text-red-600">
                        {{ quickHttp.errors.nombre_razon_social }}
                    </p>
                </div>

                <div>
                    <label class="mb-1 block text-[10px] font-bold uppercase text-[#757575]">
                        RUC / C.I. *
                    </label>
                    <input
                        v-model="quickHttp.ruc_ci"
                        type="text"
                        placeholder="Ej: 80012345-6"
                        class="w-full rounded-lg border border-[#E5E5E5] bg-[#FAFAFA] px-2.5 py-1.5 font-mono text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                    />
                    <p v-if="quickHttp.errors.ruc_ci" class="mt-0.5 text-[11px] font-medium text-red-600">
                        {{ quickHttp.errors.ruc_ci }}
                    </p>
                </div>

                <div>
                    <label class="mb-1 block text-[10px] font-bold uppercase text-[#757575]">
                        Teléfono (opcional)
                    </label>
                    <input
                        v-model="quickHttp.telefono"
                        type="text"
                        placeholder="Ej: 0981 123 456"
                        class="w-full rounded-lg border border-[#E5E5E5] bg-[#FAFAFA] px-2.5 py-1.5 text-xs text-[#1A1A1A] focus:border-[#221BE7] focus:bg-white"
                    />
                </div>

                <div class="sm:col-span-2">
                    <label class="mb-1 block text-[10px] font-bold uppercase text-[#757575]">
                        Tipo de Cliente
                    </label>
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            class="rounded-lg border px-3 py-1.5 text-xs font-bold transition"
                            :class="
                                quickHttp.tipo_cliente === 'particular'
                                    ? 'border-[#221BE7] bg-[#221BE7]/10 text-[#221BE7]'
                                    : 'border-[#E5E5E5] bg-[#FAFAFA] text-[#757575]'
                            "
                            @click="quickHttp.tipo_cliente = 'particular'"
                        >
                            Particular
                        </button>
                        <button
                            type="button"
                            class="rounded-lg border px-3 py-1.5 text-xs font-bold transition"
                            :class="
                                quickHttp.tipo_cliente === 'flota'
                                    ? 'border-[#221BE7] bg-[#221BE7]/10 text-[#221BE7]'
                                    : 'border-[#E5E5E5] bg-[#FAFAFA] text-[#757575]'
                            "
                            @click="quickHttp.tipo_cliente = 'flota'"
                        >
                            Flota / Empresa
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-1">
                <button
                    type="button"
                    class="rounded-lg border border-[#E5E5E5] px-3 py-1.5 text-xs font-semibold text-[#757575] hover:bg-[#F5F5F5]"
                    @click="showQuickCreate = false"
                >
                    Cancelar
                </button>
                <button
                    type="button"
                    :disabled="quickHttp.processing || !quickHttp.nombre_razon_social.trim() || !quickHttp.ruc_ci.trim()"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-[#221BE7] px-3.5 py-1.5 text-xs font-bold text-white transition hover:bg-[#1b15be] disabled:opacity-50"
                    @click="submitQuickCreate"
                >
                    <AppIcon name="check" class-name="h-3.5 w-3.5" />
                    <span>{{ quickHttp.processing ? 'Guardando...' : 'Guardar y Seleccionar' }}</span>
                </button>
            </div>
        </div>

        <!-- Buscador y listado de clientes cuando no hay uno fijado -->
        <div v-else-if="!selectedClient" class="space-y-2">
            <div class="relative">
                <AppIcon name="search" class-name="absolute left-3 top-2.5 h-3.5 w-3.5 text-[#757575]" />
                <input
                    v-model="searchQuery"
                    type="text"
                    :placeholder="placeholder"
                    class="w-full rounded-xl border border-[#E5E5E5] bg-white py-2 pr-3 pl-8 text-xs text-[#1A1A1A] focus:border-[#221BE7]"
                />
            </div>

            <div class="max-h-44 overflow-y-auto divide-y divide-[#E5E5E5] rounded-xl border border-[#E5E5E5] bg-white">
                <button
                    v-for="cli in filteredClients"
                    :key="cli.id"
                    type="button"
                    class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left transition hover:bg-blue-50"
                    @click="selectClient(cli)"
                >
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xs font-bold text-[#1A1A1A]">
                            {{ cli.nombre_razon_social }}
                        </p>
                        <p class="font-mono text-[10px] text-[#757575]">
                            RUC/CI: {{ cli.ruc_ci || 'S/N' }}
                        </p>
                    </div>
                    <span class="shrink-0 rounded-lg bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-blue-700">
                        Elegir
                    </span>
                </button>

                <div v-if="filteredClients.length === 0" class="p-4 text-center text-xs text-[#757575]">
                    No se encontraron clientes para "{{ searchQuery }}".
                    <button
                        type="button"
                        class="ml-1 font-bold text-[#221BE7] hover:underline"
                        @click="openQuickCreate"
                    >
                        Crear nuevo cliente
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
