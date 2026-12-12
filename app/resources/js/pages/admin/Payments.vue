<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import StatusPill from '@/components/admin/StatusPill.vue';
import { formatDate } from '@/lib/dates';
import admin from '@/routes/admin';
import type { BillingCycle } from '@/types/dokan';

/** Payments (§11.5): manual bKash/Nagad waiting for approval first; approve, reject, refund. */
type AdminPayment = {
    id: number;
    date: string;
    shop: { id: number; name: string } | null;
    plan: string | null;
    cycle: BillingCycle | null;
    amount: string;
    discount: string | null;
    coupon: string | null;
    gateway: string;
    status: string;
    transaction_id: string | null;
    sender_number: string | null;
    rejected_reason: string | null;
    approver: string | null;
    invoice_url: string | null;
};

defineProps<{
    payments: AdminPayment[];
    links: { prev: string | null; next: string | null };
    status: string;
}>();
const { t } = useI18n();

function approve(p: AdminPayment) {
    if (confirm(t('admin.payments.approve_confirm'))) {
        router.post(
            admin.payments.approve(p.id).url,
            {},
            { preserveScroll: true },
        );
    }
}

function reject(p: AdminPayment) {
    const reason = prompt(t('admin.payments.reason'));

    if (reason) {
        router.post(
            admin.payments.reject(p.id).url,
            { reason },
            { preserveScroll: true },
        );
    }
}

function refund(p: AdminPayment) {
    if (confirm(t('admin.payments.refund_confirm'))) {
        router.post(
            admin.payments.refund(p.id).url,
            {},
            { preserveScroll: true },
        );
    }
}
</script>

<template>
    <Head :title="t('admin.nav.payments')" />
    <div class="space-y-4 p-4">
        <h1 class="text-xl font-semibold">{{ t('admin.nav.payments') }}</h1>
        <nav class="flex flex-wrap gap-2 text-sm">
            <Link
                v-for="s in ['pending', 'paid', 'failed', 'refunded', 'all']"
                :key="s"
                :href="admin.payments({ query: { status: s } })"
                class="rounded-full border px-3 py-1"
                :class="status === s ? 'bg-slate-800 text-white' : ''"
                >{{
                    s === 'all'
                        ? t('admin.payments.all')
                        : t(`billing.status.${s}`)
                }}</Link
            >
        </nav>

        <div class="space-y-2">
            <div
                v-for="p in payments"
                :key="p.id"
                class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border p-3 text-sm"
                :data-test="'admin-payment-' + p.id"
            >
                <div class="min-w-40 flex-1">
                    <Link
                        v-if="p.shop"
                        :href="admin.shops.show(p.shop.id)"
                        class="font-medium text-teal-800 underline"
                        >{{ p.shop.name }}</Link
                    >
                    <span class="block text-xs text-slate-500">{{
                        formatDate(p.date, true)
                    }}</span>
                </div>
                <div>
                    {{ p.plan }}
                    <span v-if="p.cycle" class="text-xs"
                        >({{ t(`plans.${p.cycle}`) }})</span
                    >
                    <span class="block font-semibold">{{ p.amount }}</span>
                    <span v-if="p.discount" class="block text-xs text-teal-800"
                        >− {{ p.discount }} {{ p.coupon }}</span
                    >
                </div>
                <div>
                    {{ t(`billing.gateways.${p.gateway}`) }}
                    <span
                        v-if="p.transaction_id"
                        class="block font-mono text-xs"
                        >{{ p.transaction_id }}</span
                    >
                    <span
                        v-if="p.sender_number"
                        class="block text-xs text-slate-500"
                        >{{ t('admin.payments.sender') }}:
                        {{ p.sender_number }}</span
                    >
                </div>
                <div>
                    <StatusPill :status="p.status" />
                    <span
                        v-if="p.approver"
                        class="block text-xs text-slate-500"
                        >{{
                            t('admin.payments.by', { name: p.approver })
                        }}</span
                    >
                    <span
                        v-if="p.rejected_reason"
                        class="block text-xs text-red-700"
                        >{{ p.rejected_reason }}</span
                    >
                </div>
                <div class="flex gap-2">
                    <template v-if="p.status === 'pending'">
                        <button
                            type="button"
                            class="rounded bg-teal-700 px-3 py-1.5 text-white"
                            data-test="approve"
                            @click="approve(p)"
                        >
                            {{ t('admin.payments.approve') }}
                        </button>
                        <button
                            type="button"
                            class="rounded border border-red-700 px-3 py-1.5 text-red-700"
                            @click="reject(p)"
                        >
                            {{ t('admin.payments.reject') }}
                        </button>
                    </template>
                    <button
                        v-if="p.status === 'paid'"
                        type="button"
                        class="text-xs underline"
                        @click="refund(p)"
                    >
                        {{ t('admin.payments.refund') }}
                    </button>
                    <a
                        v-if="p.invoice_url"
                        :href="p.invoice_url"
                        target="_blank"
                        class="text-xs text-teal-800 underline"
                        >{{ t('billing.invoice') }}</a
                    >
                </div>
            </div>
            <p
                v-if="!payments.length"
                class="rounded-lg border p-6 text-center text-slate-400"
            >
                {{ t('admin.payments.empty') }}
            </p>
        </div>
        <div class="flex gap-2">
            <Link
                v-if="links.prev"
                :href="links.prev"
                class="rounded border px-3 py-1"
                >{{ t('admin.shops.prev') }}</Link
            >
            <Link
                v-if="links.next"
                :href="links.next"
                class="rounded border px-3 py-1"
                >{{ t('admin.shops.next') }}</Link
            >
        </div>
    </div>
</template>
