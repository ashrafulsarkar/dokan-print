<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import type { Crumb } from '@/types/site';

defineProps<{ crumbs: Crumb[] }>();
</script>

<template>
    <nav class="flex flex-wrap items-center gap-1 text-sm text-slate-500">
        <template v-for="(crumb, i) in crumbs" :key="crumb.url">
            <ChevronRight v-if="i" class="size-3.5" aria-hidden="true" />
            <Link :href="crumb.url" class="hover:text-teal-700 hover:underline">
                {{ crumb.label }}
            </Link>
        </template>
    </nav>
</template>
