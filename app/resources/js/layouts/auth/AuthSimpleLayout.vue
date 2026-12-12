<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="auth-theme relative flex min-h-svh flex-col items-center justify-center overflow-hidden bg-slate-50 p-6 text-slate-800 md:p-10 dark:bg-slate-950 dark:text-slate-100"
    >
        <!-- Soft teal glow, as on the home page hero -->
        <div
            class="pointer-events-none absolute inset-0 bg-gradient-to-b from-teal-50 via-slate-50 to-slate-50 dark:from-teal-950/40 dark:via-slate-950 dark:to-slate-950"
        />
        <div
            class="pointer-events-none absolute -top-40 left-1/2 h-[28rem] w-[56rem] -translate-x-1/2 rounded-full bg-teal-300/25 blur-3xl dark:bg-teal-500/10"
        />

        <div class="relative w-full max-w-md">
            <Link
                :href="home()"
                class="mx-auto mb-6 flex w-fit items-center gap-2.5 text-lg font-bold tracking-tight text-slate-900 dark:text-white"
            >
                <img
                    src="/icons/icon-192.png"
                    alt=""
                    class="size-10 rounded-xl shadow-sm"
                />
                {{ $page.props.name }}
            </Link>

            <div
                class="rounded-2xl border border-slate-200 bg-card p-6 shadow-xl shadow-teal-900/5 sm:p-8 dark:border-slate-800 dark:shadow-black/20"
            >
                <div class="mb-6 space-y-1.5 text-center">
                    <h1
                        class="text-xl font-semibold text-slate-900 dark:text-white"
                    >
                        {{ title }}
                    </h1>
                    <p v-if="description" class="text-sm text-muted-foreground">
                        {{ description }}
                    </p>
                </div>
                <slot />
            </div>

            <Link
                :href="home()"
                class="mx-auto mt-6 flex w-fit items-center gap-1.5 text-sm text-slate-500 transition-colors hover:text-teal-700 dark:text-slate-400 dark:hover:text-teal-400"
            >
                <ArrowLeft class="size-4" />
                {{ $page.props.name }}
            </Link>
        </div>
    </div>
</template>
