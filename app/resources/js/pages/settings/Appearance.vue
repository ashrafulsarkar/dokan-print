<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { Head } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import { edit } from '@/routes/appearance';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'account.appearance.head',
                href: edit(),
            },
        ],
    },
});
const { t } = useI18n();
</script>

<template>
    <Head :title="t('account.appearance.head')" />

    <h1 class="sr-only">{{ t('account.appearance.head') }}</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            :title="t('account.appearance.head')"
            :description="t('account.appearance.description')"
        />
        <AppearanceTabs />
    </div>
</template>
