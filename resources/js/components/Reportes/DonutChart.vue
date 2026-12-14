<script setup lang="ts">
import { computed, ref } from 'vue';

export interface DonutSegment {
    key: string;
    label: string;
    value: number;
    color?: string;
    subtitle?: string;
}

const DEFAULT_PALETTE = [
    '#221BE7',
    '#10B981',
    '#F59E0B',
    '#06B6D4',
    '#8B5CF6',
    '#EC4899',
    '#64748B',
];

const props = withDefaults(
    defineProps<{
        segments: DonutSegment[];
        centerLabel?: string;
        emptyText?: string;
        formatValue?: (val: number) => string;
    }>(),
    {
        centerLabel: 'Total',
        emptyText: 'Sin movimientos registrados en el período.',
        formatValue: (val: number) =>
            'Gs. ' + new Intl.NumberFormat('es-PY').format(Math.round(val || 0)),
    },
);

const hoveredIndex = ref<number | null>(null);

const radius = 52;
const circumference = 2 * Math.PI * radius;

const totalValue = computed(() => {
    return props.segments.reduce((acc, seg) => acc + Math.max(0, Number(seg.value || 0)), 0);
});

const computedSlices = computed(() => {
    const total = totalValue.value;
    if (total <= 0) {
        return [];
    }

    let accumulatedPct = 0;
    return props.segments
        .filter((s) => Number(s.value || 0) > 0)
        .map((seg, idx) => {
            const val = Math.max(0, Number(seg.value || 0));
            const pct = (val / total) * 100;
            const dashLength = (pct / 100) * circumference;
            const dashOffset = -(accumulatedPct / 100) * circumference;
            accumulatedPct += pct;

            return {
                ...seg,
                value: val,
                pct,
                color: seg.color || DEFAULT_PALETTE[idx % DEFAULT_PALETTE.length],
                dashArray: `${dashLength} ${circumference}`,
                dashOffset,
            };
        });
});

const activeSlice = computed(() => {
    if (hoveredIndex.value === null) {
        return null;
    }
    return computedSlices.value[hoveredIndex.value] ?? null;
});
</script>

<template>
    <div class="w-full">
        <div
            v-if="computedSlices.length === 0"
            class="flex flex-col items-center justify-center rounded-xl border border-dashed border-[#E5E5E5] bg-[#FAFAFA] px-4 py-10 text-center"
        >
            <div class="mb-2 h-12 w-12 rounded-full border-4 border-[#E5E5E5]"></div>
            <p class="text-xs font-medium text-[#757575]">{{ emptyText }}</p>
        </div>

        <div v-else class="flex flex-col items-center gap-6 sm:flex-row sm:items-center">
            <!-- Gráfico SVG Dona / Torta -->
            <div class="relative h-44 w-44 shrink-0">
                <svg viewBox="0 0 140 140" class="h-full w-full -rotate-90">
                    <!-- Fondo gris sutil -->
                    <circle
                        cx="70"
                        cy="70"
                        :r="radius"
                        fill="transparent"
                        stroke="#F3F4F6"
                        stroke-width="22"
                    />
                    <!-- Segmentos -->
                    <circle
                        v-for="(slice, idx) in computedSlices"
                        :key="slice.key"
                        cx="70"
                        cy="70"
                        :r="radius"
                        fill="transparent"
                        :stroke="slice.color"
                        :stroke-width="hoveredIndex === idx ? 26 : 22"
                        :stroke-dasharray="slice.dashArray"
                        :stroke-dashoffset="slice.dashOffset"
                        class="cursor-pointer transition-all duration-200"
                        :class="hoveredIndex !== null && hoveredIndex !== idx ? 'opacity-40' : 'opacity-100'"
                        @mouseenter="hoveredIndex = idx"
                        @mouseleave="hoveredIndex = null"
                    />
                </svg>

                <!-- Texto central dinámico -->
                <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center px-4 text-center">
                    <span class="max-w-[96px] truncate text-[10px] font-bold uppercase tracking-wider text-[#757575]">
                        {{ activeSlice ? activeSlice.label : centerLabel }}
                    </span>
                    <span class="mt-0.5 text-xs font-extrabold text-[#1A1A1A] leading-tight">
                        {{ formatValue(activeSlice ? activeSlice.value : totalValue) }}
                    </span>
                    <span
                        v-if="activeSlice"
                        class="mt-0.5 rounded-full bg-[#F5F5F5] px-2 py-0.5 text-[10px] font-bold"
                        :style="{ color: activeSlice.color }"
                    >
                        {{ activeSlice.pct.toFixed(1) }}%
                    </span>
                </div>
            </div>

            <!-- Leyenda interactiva -->
            <div class="w-full flex-1 space-y-2">
                <div
                    v-for="(slice, idx) in computedSlices"
                    :key="slice.key"
                    class="flex cursor-pointer items-center justify-between gap-2 rounded-xl border px-3 py-2 text-xs transition-colors"
                    :class="
                        hoveredIndex === idx
                            ? 'border-[#221BE7]/40 bg-[#F5F5F5]'
                            : 'border-[#E5E5E5] bg-white hover:bg-[#FAFAFA]'
                    "
                    @mouseenter="hoveredIndex = idx"
                    @mouseleave="hoveredIndex = null"
                >
                    <div class="flex min-w-0 items-center gap-2.5">
                        <span
                            class="h-3 w-3 shrink-0 rounded-full"
                            :style="{ backgroundColor: slice.color }"
                        ></span>
                        <div class="min-w-0">
                            <p class="truncate font-bold text-[#1A1A1A]">{{ slice.label }}</p>
                            <p v-if="slice.subtitle" class="text-[10px] text-[#757575]">
                                {{ slice.subtitle }}
                            </p>
                        </div>
                    </div>

                    <div class="shrink-0 text-right">
                        <p class="font-extrabold text-[#1A1A1A]">{{ formatValue(slice.value) }}</p>
                        <p class="text-[10px] font-bold" :style="{ color: slice.color }">
                            {{ slice.pct.toFixed(1) }}%
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
