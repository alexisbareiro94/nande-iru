<script setup lang="ts">
import { computed, ref } from 'vue';

export interface TrendBarItem {
    fecha: string;
    label: string;
    ingresos: number;
    utilidad_neta: number;
}

const props = withDefaults(
    defineProps<{
        items: TrendBarItem[];
        granularidad: 'dia' | 'mes';
        formatValue?: (val: number) => string;
    }>(),
    {
        formatValue: (val: number) =>
            'Gs. ' + new Intl.NumberFormat('es-PY').format(Math.round(val || 0)),
    },
);

const hoveredIdx = ref<number | null>(null);

const maxScaleValue = computed(() => {
    let maxVal = 0;
    for (const item of props.items) {
        maxVal = Math.max(maxVal, Math.abs(item.ingresos || 0), Math.abs(item.utilidad_neta || 0));
    }
    return maxVal > 0 ? maxVal : 1;
});

const hasAnyActivity = computed(() => {
    return props.items.some((i) => Math.abs(i.ingresos) > 0 || Math.abs(i.utilidad_neta) > 0);
});

const barHeightPct = (value: number): number => {
    const abs = Math.abs(value || 0);
    if (abs <= 0) return 0;
    return Math.max(4, Math.min(100, Math.round((abs / maxScaleValue.value) * 100)));
};

const showLabelAt = (idx: number): boolean => {
    const total = props.items.length;
    if (total <= 14) return true;
    const step = Math.ceil(total / 10);
    return idx === 0 || idx === total - 1 || idx % step === 0;
};

const activeItem = computed(() => {
    if (hoveredIdx.value === null) return null;
    return props.items[hoveredIdx.value] ?? null;
});
</script>

<template>
    <div class="w-full space-y-3">
        <!-- Leyenda + Tooltip activo -->
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-4">
                <span class="inline-flex items-center gap-1.5 font-semibold text-[#1A1A1A]">
                    <span class="h-2.5 w-2.5 rounded-sm bg-[#221BE7]"></span>
                    <span>Ingresos</span>
                </span>
                <span class="inline-flex items-center gap-1.5 font-semibold text-[#1A1A1A]">
                    <span class="h-2.5 w-2.5 rounded-sm bg-emerald-500"></span>
                    <span>Utilidad Neta</span>
                </span>
            </div>

            <div
                v-if="activeItem"
                class="flex flex-wrap items-center gap-3 rounded-lg border border-[#E5E5E5] bg-[#F5F5F5] px-2.5 py-1 text-[11px]"
            >
                <span class="font-bold text-[#1A1A1A]">{{ activeItem.label }}:</span>
                <span class="font-bold text-[#221BE7]">Ing: {{ formatValue(activeItem.ingresos) }}</span>
                <span
                    class="font-bold"
                    :class="activeItem.utilidad_neta >= 0 ? 'text-emerald-700' : 'text-red-600'"
                >
                    Util: {{ formatValue(activeItem.utilidad_neta) }}
                </span>
            </div>
            <span v-else class="text-[11px] text-[#757575]">
                {{ granularidad === 'mes' ? 'Agrupado por mes' : 'Agrupado por día' }} (pasá el cursor por una barra)
            </span>
        </div>

        <div
            v-if="!hasAnyActivity || items.length === 0"
            class="flex h-44 items-center justify-center rounded-xl border border-dashed border-[#E5E5E5] bg-[#FAFAFA] text-xs font-medium text-[#757575]"
        >
            Sin ingresos ni movimientos registrados en este rango.
        </div>

        <!-- Gráfico de Barras -->
        <div v-else class="rounded-xl border border-[#E5E5E5] bg-[#FAFAFA] p-4">
            <div class="flex h-44 items-end gap-1 sm:gap-1.5">
                <div
                    v-for="(item, idx) in items"
                    :key="item.fecha"
                    class="group flex h-full flex-1 flex-col items-center justify-end gap-1 cursor-pointer"
                    @mouseenter="hoveredIdx = idx"
                    @mouseleave="hoveredIdx = null"
                >
                    <div class="flex h-36 w-full items-end justify-center gap-0.5 rounded-md px-0.5 transition-colors group-hover:bg-white">
                        <!-- Barra Ingresos -->
                        <div
                            class="w-1/2 max-w-[14px] rounded-t-sm bg-[#221BE7] transition-all duration-200 group-hover:opacity-90"
                            :style="{ height: `${barHeightPct(item.ingresos)}%` }"
                        ></div>
                        <!-- Barra Utilidad -->
                        <div
                            class="w-1/2 max-w-[14px] rounded-t-sm transition-all duration-200 group-hover:opacity-90"
                            :class="item.utilidad_neta >= 0 ? 'bg-emerald-500' : 'bg-red-500'"
                            :style="{ height: `${barHeightPct(item.utilidad_neta)}%` }"
                        ></div>
                    </div>
                    <span
                        class="h-4 truncate text-[9px] font-semibold text-[#757575]"
                        :class="hoveredIdx === idx ? 'text-[#221BE7] font-bold' : ''"
                    >
                        {{ showLabelAt(idx) || hoveredIdx === idx ? item.label : '' }}
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>
