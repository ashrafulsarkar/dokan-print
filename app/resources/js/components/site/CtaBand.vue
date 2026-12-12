<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { pricing, register } from '@/routes';
import type { SiteShared } from '@/types/site';

defineProps<{ cta: SiteShared['cta'] }>();
</script>

<template>
    <section class="px-4 py-16 sm:py-20">
        <div
            class="relative mx-auto max-w-6xl overflow-hidden rounded-3xl bg-slate-900 px-6 py-14 text-center sm:px-12 sm:py-16"
        >
            <div
                class="pointer-events-none absolute -top-32 -left-20 size-96 rounded-full bg-teal-500/30 blur-3xl"
                aria-hidden="true"
            />
            <div
                class="pointer-events-none absolute -right-20 -bottom-32 size-96 rounded-full bg-emerald-400/20 blur-3xl"
                aria-hidden="true"
            />
            <div class="relative">
                <h2
                    class="text-3xl font-bold tracking-tight text-white sm:text-4xl"
                >
                    {{ cta.title }}
                </h2>
                <p class="mx-auto mt-4 max-w-xl text-lg text-slate-300">
                    {{ cta.body }}
                </p>
                <div
                    class="mt-8 flex flex-col justify-center gap-3 sm:flex-row"
                >
                    <Link
                        :href="register()"
                        class="inline-flex items-center justify-center gap-2 rounded-xl bg-teal-500 px-6 py-3.5 text-base font-semibold text-white shadow-lg shadow-teal-500/30 transition hover:bg-teal-400"
                        data-test="cta-start"
                    >
                        {{ cta.start }} <ArrowRight class="size-4" />
                    </Link>
                    <Link
                        :href="pricing()"
                        class="inline-flex items-center justify-center rounded-xl border border-white/20 px-6 py-3.5 text-base font-semibold text-white transition hover:bg-white/10"
                        >{{ cta.pricing }}</Link
                    >
                </div>
            </div>
        </div>
    </section>
</template>
