<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';

/** A native select with our own arrow: the browser's own sits against the edge. */
defineOptions({ inheritAttrs: false });
const value = defineModel<string>({ required: true });
</script>

<template>
    <span class="relative block">
        <select
            v-model="value"
            v-bind="$attrs"
            class="h-12 w-full cursor-pointer appearance-none truncate rounded-xl border border-slate-300 bg-white pr-11 pl-4 text-base font-normal text-slate-900 hover:border-slate-400 focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none"
        >
            <slot />
        </select>
        <ChevronDown
            class="pointer-events-none absolute top-1/2 right-4 size-5 -translate-y-1/2 text-slate-500"
            aria-hidden="true"
        />
    </span>
</template>
