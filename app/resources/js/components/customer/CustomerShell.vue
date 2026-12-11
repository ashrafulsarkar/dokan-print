<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

defineProps<{ title: string; shopName: string; logoUrl?: string | null }>();

const { t, locale } = useI18n();

function switchLanguage() {
    const url = new URL(window.location.href);
    url.searchParams.set('lang', locale.value === 'bn' ? 'en' : 'bn');
    window.location.href = url.toString();
}
</script>

<template>
    <Head :title="title" />
    <div
        class="min-h-dvh bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100"
    >
        <header
            class="sticky top-0 z-10 border-b bg-white/95 backdrop-blur dark:bg-slate-900/95"
        >
            <div class="mx-auto flex max-w-lg items-center gap-3 px-4 py-3">
                <img
                    v-if="logoUrl"
                    :src="logoUrl"
                    alt=""
                    class="size-9 rounded-md object-cover"
                />
                <div
                    v-else
                    class="flex size-9 items-center justify-center rounded-md bg-teal-700 text-lg font-semibold text-white"
                >
                    {{ shopName.slice(0, 1) }}
                </div>
                <h1 class="min-w-0 flex-1 truncate text-lg font-semibold">
                    {{ shopName }}
                </h1>
                <button
                    type="button"
                    class="rounded px-2 py-1 text-sm text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800"
                    @click="switchLanguage"
                >
                    {{ t('common.language') }}
                </button>
            </div>
        </header>
        <main class="mx-auto max-w-lg px-4 pt-4 pb-24">
            <slot />
        </main>
    </div>
</template>
