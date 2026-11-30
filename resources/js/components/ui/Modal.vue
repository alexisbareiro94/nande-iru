<script setup lang="ts">
import { onMounted, onUnmounted, watch } from 'vue';
import AppIcon from './AppIcon.vue';

const props = withDefaults(
    defineProps<{
        show: boolean;
        title?: string;
        maxWidth?: 'sm' | 'md' | 'lg' | 'xl' | '2xl' | '3xl' | '4xl' | '5xl' | '6xl' | '7xl' | 'full';
    }>(),
    {
        title: '',
        maxWidth: 'lg',
    }
);

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const close = () => {
    emit('close');
};

const handleKeyDown = (e: KeyboardEvent) => {
    if (e.key === 'Escape' && props.show) {
        close();
    }
};

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen) {
            document.body.style.overflow = 'hidden';
        } else {
            document.body.style.overflow = '';
        }
    }
);

onMounted(() => {
    window.addEventListener('keydown', handleKeyDown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleKeyDown);
    document.body.style.overflow = '';
});

const maxWidthClass = {
    sm: 'max-w-sm',
    md: 'max-w-md',
    lg: 'max-w-lg',
    xl: 'max-w-xl',
    '2xl': 'max-w-2xl',
    '3xl': 'max-w-3xl',
    '4xl': 'max-w-4xl',
    '5xl': 'max-w-5xl',
    '6xl': 'max-w-6xl',
    '7xl': 'max-w-7xl',
    full: 'max-w-[96vw] xl:max-w-[94vw] 2xl:max-w-[1560px]',
}[props.maxWidth];
</script>

<template>
    <div
        v-if="show"
        class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto p-4 sm:p-6"
        role="dialog"
        aria-modal="true"
    >
        <!-- Backdrop -->
        <div
            class="fixed inset-0 bg-black/40 transition-opacity"
            @click="close"
        />

        <!-- Dialog Panel -->
        <div
            class="relative z-10 w-full max-h-[92vh] overflow-y-auto rounded-2xl border border-[#E5E5E5] bg-white p-6 text-[#1A1A1A] shadow-none"
            :class="maxWidthClass"
        >
            <div v-if="title" class="mb-4 flex items-center justify-between pb-3 border-b border-[#E5E5E5]">
                <h3 class="text-lg font-semibold text-[#1A1A1A]">
                    {{ title }}
                </h3>
                <button
                    type="button"
                    class="rounded-lg p-1 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#1A1A1A] focus:outline-none focus:ring-2 focus:ring-[#221BE7]"
                    aria-label="Cerrar modal"
                    @click="close"
                >
                    <AppIcon name="x" class-name="h-5 w-5" />
                </button>
            </div>
            <button
                v-else
                type="button"
                class="absolute top-4 right-4 z-20 rounded-lg p-1.5 text-[#757575] hover:bg-[#F5F5F5] hover:text-[#1A1A1A] focus:outline-none focus:ring-2 focus:ring-[#221BE7]"
                aria-label="Cerrar modal"
                @click="close"
            >
                <AppIcon name="x" class-name="h-5 w-5" />
            </button>

            <div>
                <slot />
            </div>
        </div>
    </div>
</template>
