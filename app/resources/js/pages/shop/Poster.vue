<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import shopRoutes from '@/routes/shop';

defineProps<{
    upload_url: string;
    qr_svg: string;
    telegram_url: string | null;
}>();
const { t } = useI18n();
</script>

<template>
    <Head :title="t('poster.title')" />
    <div class="max-w-xl space-y-4 p-4">
        <h1 class="text-xl font-semibold">{{ t('poster.title') }}</h1>
        <p class="text-sm text-slate-600">{{ t('poster.intro') }}</p>
        <!-- qr_svg is generated server-side by bacon-qr-code from the shop's own URL -->
        <div class="w-64 rounded-lg border bg-white p-3" v-html="qr_svg" />
        <p class="text-sm">
            <a
                :href="upload_url"
                target="_blank"
                class="text-teal-700 underline"
                >{{ upload_url }}</a
            >
        </p>
        <p v-if="telegram_url" class="text-sm">
            {{ t('poster.telegram') }}:
            <a
                :href="telegram_url"
                target="_blank"
                class="text-sky-700 underline"
                >{{ telegram_url }}</a
            >
        </p>
        <div class="flex flex-wrap gap-2 text-sm">
            <a
                :href="shopRoutes.poster.pdf('A4').url"
                target="_blank"
                class="rounded bg-teal-700 px-4 py-2 text-white"
                >{{ t('poster.a4') }}</a
            >
            <a
                :href="shopRoutes.poster.pdf('A5').url"
                target="_blank"
                class="rounded border px-4 py-2"
                >{{ t('poster.a5') }}</a
            >
            <a
                :href="shopRoutes.poster.qr().url"
                class="rounded border px-4 py-2"
                >{{ t('poster.qr') }}</a
            >
        </div>
    </div>
</template>
