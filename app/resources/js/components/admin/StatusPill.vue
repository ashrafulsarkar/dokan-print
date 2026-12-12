<script setup lang="ts">
import { useI18n } from 'vue-i18n';

defineProps<{ status: string }>();
const { t } = useI18n();
const colors: Record<string, string> = {
    trialing: 'bg-sky-100 text-sky-900',
    active: 'bg-teal-100 text-teal-900',
    grace: 'bg-amber-100 text-amber-900',
    expired: 'bg-red-100 text-red-900',
    suspended: 'bg-slate-800 text-white',
    pending: 'bg-amber-100 text-amber-900',
    paid: 'bg-teal-100 text-teal-900',
    failed: 'bg-red-100 text-red-900',
    refunded: 'bg-slate-200 text-slate-800',
};
</script>

<template>
    <span
        class="rounded-full px-2 py-0.5 text-xs whitespace-nowrap"
        :class="colors[status] ?? 'bg-slate-100'"
        >{{ t(`billing.status.${status}`) }}</span
    >
</template>
