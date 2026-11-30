<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { PaginationLink } from '../../types';

defineProps<{
    links: PaginationLink[];
}>();
</script>

<template>
    <div v-if="links.length > 3" class="flex flex-wrap items-center justify-end gap-1.5 pt-4">
        <template v-for="(link, index) in links" :key="index">
            <span
                v-if="!link.url"
                class="rounded-lg px-3 py-1.5 text-xs text-[#757575] border border-transparent select-none"
                v-html="link.label"
            />
            <Link
                v-else
                :href="link.url"
                class="rounded-lg px-3 py-1.5 text-xs font-medium transition-colors"
                :class="[
                    link.active
                        ? 'bg-[#221BE7] text-white'
                        : 'border border-[#E5E5E5] bg-white text-[#1A1A1A] hover:bg-[#F5F5F5]'
                ]"
                v-html="link.label"
            />
        </template>
    </div>
</template>
