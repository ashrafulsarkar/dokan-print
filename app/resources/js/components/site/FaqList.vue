<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import type { FaqItem } from '@/types/site';

/** Questions that open one at a time (native details, works without JS too). */
defineProps<{ items: FaqItem[]; name?: string }>();
</script>

<template>
    <div
        class="divide-y divide-slate-200 rounded-2xl border border-slate-200 bg-white"
    >
        <details
            v-for="item in items"
            :key="item.q"
            :name="name ?? 'faq'"
            class="group px-5 sm:px-6"
            data-test="faq-item"
        >
            <summary
                class="flex cursor-pointer list-none items-center justify-between gap-4 py-5 text-left text-[17px] font-semibold text-slate-900 [&::-webkit-details-marker]:hidden"
            >
                {{ item.q }}
                <ChevronDown
                    class="size-5 shrink-0 text-slate-400 transition-transform group-open:rotate-180"
                />
            </summary>
            <p class="-mt-1 pb-5 leading-relaxed text-slate-600">
                {{ item.a }}
            </p>
        </details>
    </div>
</template>
