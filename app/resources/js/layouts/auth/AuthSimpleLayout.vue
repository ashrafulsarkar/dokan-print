<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Globe } from '@lucide/vue';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();

const page = usePage();
const { t, locale } = useI18n();
// Same page in the other language (the locale middleware reads ?lang=).
const langHref = computed(() => {
    const [path, query = ''] = page.url.split('?');
    const params = new URLSearchParams(query);
    params.set('lang', locale.value === 'bn' ? 'en' : 'bn');

    return `${path}?${params}`;
});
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

        <a
            :href="langHref"
            class="absolute top-4 right-4 z-10 inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800"
            data-test="auth-lang-switch"
        >
            <Globe class="size-4" />{{ t('common.language') }}
        </a>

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
