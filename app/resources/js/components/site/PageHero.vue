<script setup lang="ts">
/** Heading band of the inner public pages. */
defineProps<{ title: string; lead: string; note?: string }>();
</script>

<template>
    <section
        class="relative overflow-hidden border-b border-slate-100 bg-gradient-to-b from-teal-50/80 via-white to-white"
    >
        <div
            class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_1px_1px,rgb(15_118_110/0.08)_1px,transparent_0)] [mask-image:linear-gradient(to_bottom,black,transparent)] [background-size:24px_24px]"
            aria-hidden="true"
        />
        <div
            class="pointer-events-none absolute -top-24 right-0 size-72 rounded-full bg-teal-200/40 blur-3xl"
            aria-hidden="true"
        />
        <div class="relative mx-auto max-w-4xl px-4 py-14 sm:py-20">
            <h1
                class="text-4xl leading-tight font-bold tracking-tight text-slate-900 sm:text-5xl"
            >
                {{ title }}
            </h1>
            <p class="mt-5 max-w-2xl text-lg leading-relaxed text-slate-600">
                {{ lead }}
            </p>
            <p v-if="note" class="mt-4 text-sm text-slate-500">{{ note }}</p>
            <slot />
        </div>
    </section>
</template>
