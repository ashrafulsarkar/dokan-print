<script setup lang="ts">
/** Eyebrow, title and lead used by every section of the public pages. */
withDefaults(
    defineProps<{
        eyebrow?: string;
        title: string;
        lead?: string;
        center?: boolean;
        dark?: boolean;
    }>(),
    { center: true },
);
</script>

<template>
    <div :class="center ? 'mx-auto max-w-2xl text-center' : 'max-w-2xl'">
        <p
            v-if="eyebrow"
            class="mb-3 text-sm font-semibold tracking-wide"
            :class="dark ? 'text-teal-300' : 'text-teal-600'"
        >
            {{ eyebrow }}
        </p>
        <h2
            class="text-3xl leading-tight font-bold tracking-tight sm:text-4xl"
            :class="dark ? 'text-white' : 'text-slate-900'"
        >
            {{ title }}
        </h2>
        <p
            v-if="lead"
            class="mt-4 text-lg leading-relaxed"
            :class="dark ? 'text-slate-300' : 'text-slate-600'"
        >
            {{ lead }}
        </p>
    </div>
</template>
