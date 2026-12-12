<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { localDigits } from '@/i18n';
import { formatDate } from '@/lib/dates';
import { taka } from '@/lib/money';
import admin from '@/routes/admin';

/** Super admin dashboard (§11.1). */
const props = defineProps<{
    metrics: Record<string, number>;
    lastCronAt: string | null;
    cronLate: boolean;
}>();
const { t } = useI18n();

const money = ['mrr', 'revenue_month'];
const tiles = computed(() =>
    [
        'shops_total',
        'shops_active',
        'shops_trial',
        'shops_grace',
        'shops_expired',
        'shops_suspended',
        'mrr',
        'revenue_month',
        'signups_month',
        'churn_percent',
        'orders_today',
        'pages_today',
    ].map((k) => ({
        key: k,
        label: t(`admin.metrics.${k}`),
        value: money.includes(k)
            ? taka(props.metrics[k] ?? 0)
            : localDigits(props.metrics[k] ?? 0) +
              (k === 'churn_percent' ? '%' : ''),
    })),
);
</script>

<template>
    <Head :title="t('admin.nav.dashboard')" />
    <div class="space-y-4 p-4">
        <h1 class="text-xl font-semibold">{{ t('admin.title') }}</h1>

        <p
            class="rounded p-2 text-sm"
            :class="
                cronLate ? 'bg-red-50 text-red-900' : 'bg-teal-50 text-teal-900'
            "
            data-test="cron-status"
        >
            <template v-if="!lastCronAt">{{ t('admin.cron_never') }}</template>
            <template v-else-if="cronLate">{{ t('admin.cron_late') }}</template>
            <template v-else>{{
                t('admin.cron_ok', { at: formatDate(lastCronAt, true) })
            }}</template>
        </p>

        <Link
            v-if="metrics.pending_payments"
            :href="admin.payments({ query: { status: 'pending' } })"
            class="block rounded bg-amber-100 p-3 font-medium text-amber-950"
            data-test="pending-payments"
        >
            {{ t('admin.metrics.pending_payments') }}:
            {{ localDigits(metrics.pending_payments) }} →
        </Link>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            <div
                v-for="tile in tiles"
                :key="tile.key"
                class="rounded-xl border p-3"
                :data-test="'metric-' + tile.key"
            >
                <p class="text-xs text-slate-500">{{ tile.label }}</p>
                <p class="text-xl font-semibold">{{ tile.value }}</p>
            </div>
        </div>
    </div>
</template>
