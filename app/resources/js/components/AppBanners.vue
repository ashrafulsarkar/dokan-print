<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { localDigits } from '@/i18n';
import { formatDate } from '@/lib/dates';
import { billing as billingPage } from '@/routes';
import impersonate from '@/routes/impersonate';
import type { BillingSummaryProp } from '@/types/dokan';

/** Banners on every dashboard page: impersonation (red), plan state (§10), announcement. */
const { t } = useI18n();
const page = usePage();
const billing = computed(() => page.props.billing as BillingSummaryProp | null);
const impersonating = computed(() => Boolean(page.props.impersonating));
const announcement = computed(() => page.props.announcement as string | null);
const onAdmin = computed(() => page.url.startsWith('/admin'));
const onBilling = computed(() => page.url.startsWith('/dashboard/billing'));

const banner = computed(() => {
    const b = billing.value;

    if (!b?.banner || onAdmin.value) {
        return null;
    }

    const urgent = ['expired', 'grace', 'usage_full'].includes(b.banner);
    const text = t(`banner.${b.banner}`, {
        date: formatDate(b.grace_ends_at),
        n: localDigits(
            b.banner === 'usage_near' ? (b.usage.percent ?? 0) : b.days_left,
        ),
    });

    return { urgent, text, key: b.banner };
});
</script>

<template>
    <div
        v-if="impersonating"
        class="flex flex-wrap items-center justify-center gap-3 bg-red-700 px-4 py-2 text-sm text-white"
        data-test="impersonation-banner"
    >
        {{ t('banner.impersonating') }}
        <button
            type="button"
            class="rounded bg-white px-3 py-1 font-medium text-red-800"
            @click="router.post(impersonate.stop().url)"
        >
            {{ t('banner.stop') }}
        </button>
    </div>
    <div
        v-if="banner"
        class="flex flex-wrap items-center gap-3 px-4 py-2 text-sm"
        :class="
            banner.urgent
                ? 'bg-red-50 text-red-900 dark:bg-red-950 dark:text-red-100'
                : 'bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-100'
        "
        :data-test="'billing-banner-' + banner.key"
    >
        <span class="flex-1">{{ banner.text }}</span>
        <Link
            v-if="!onBilling"
            :href="billingPage()"
            class="rounded bg-slate-900 px-3 py-1 text-white"
            >{{ t('banner.action') }}</Link
        >
    </div>
    <div
        v-if="announcement"
        class="bg-sky-50 px-4 py-2 text-sm text-sky-900 dark:bg-sky-950 dark:text-sky-100"
        data-test="announcement"
    >
        {{ announcement }}
    </div>
</template>
