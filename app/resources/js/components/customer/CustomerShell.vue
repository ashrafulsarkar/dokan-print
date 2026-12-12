<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import customer from '@/routes/customer';
import type { ShopBrand } from '@/types/dokan';

const props = defineProps<{
    title: string;
    shopName: string;
    /** The shop's customer page (/s/{slug}): its logo and name link there. */
    shopSlug: string;
    logoUrl?: string | null;
    brand?: ShopBrand | null;
}>();
const appName = computed(() => (usePage().props.name as string) ?? '');

/**
 * Shop colour (Phase 5): Tailwind 4 utilities read --color-* variables, so overriding the
 * teal shades here re-colours every teal button and highlight on the customer pages.
 */
const theme = computed(() =>
    props.brand
        ? {
              '--color-teal-700': props.brand.color,
              '--color-teal-600': props.brand.color,
              '--color-teal-800': props.brand.color,
              '--color-teal-50': props.brand.light,
              '--color-teal-100': props.brand.light,
          }
        : {},
);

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
        :style="theme"
        data-test="customer-shell"
    >
        <header
            class="sticky top-0 z-10 border-b bg-white/95 backdrop-blur dark:bg-slate-900/95"
        >
            <div class="mx-auto flex max-w-lg items-center gap-3 px-4 py-3">
                <Link
                    :href="customer.shop(shopSlug)"
                    class="flex min-w-0 flex-1 items-center gap-3"
                    data-test="shop-link"
                >
                    <img
                        v-if="brand?.logo_url ?? logoUrl"
                        :src="(brand?.logo_url ?? logoUrl) as string"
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
                </Link>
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
            <p
                v-if="brand?.powered_by"
                class="mt-8 text-center text-xs text-slate-400"
                data-test="powered-by"
            >
                {{ t('upload.powered_by', { app: appName }) }}
            </p>
        </main>
    </div>
</template>
