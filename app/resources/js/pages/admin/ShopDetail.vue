<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AuditList from '@/components/admin/AuditList.vue';
import StatusPill from '@/components/admin/StatusPill.vue';
import { localDigits } from '@/i18n';
import { formatDate } from '@/lib/dates';
import admin from '@/routes/admin';
import type { AdminShopRow, AuditEntry, BillingCycle } from '@/types/dokan';

/** One shop (§11.4): plan change, extend, suspend, log in as the owner. */
const props = defineProps<{
    shop: AdminShopRow & {
        address: string | null;
        district: string | null;
        referral_code: string;
        upload_url: string;
        cycle: BillingCycle | null;
        members: { name: string; email: string; role: string }[];
        devices: {
            name: string;
            online: boolean;
            version: string | null;
            last_seen_at: string | null;
        }[];
    };
    payments: {
        id: number;
        date: string;
        amount: string;
        gateway: string;
        status: string;
        transaction_id: string | null;
        plan: string | null;
    }[];
    audit: AuditEntry[];
    plans: { id: number; slug: string; name: { bn: string; en: string } }[];
}>();
const { t, locale } = useI18n();

const planForm = useForm({
    plan_id: props.shop.plan_id ?? props.plans[0]?.id,
    cycle: props.shop.cycle ?? 'monthly',
    until: '',
});
const extendForm = useForm({ days: 30 });

function suspend(on: boolean) {
    if (!on || confirm(t('admin.shops.suspend_confirm'))) {
        router.post(
            admin.shops.suspend(props.shop.id).url,
            { suspend: on },
            { preserveScroll: true },
        );
    }
}
</script>

<template>
    <Head :title="shop.name" />
    <div class="space-y-5 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">{{ shop.name }}</h1>
                <p class="text-sm text-slate-600">
                    {{ shop.phone }} · {{ shop.address }} {{ shop.district }} ·
                    <a
                        :href="shop.upload_url"
                        target="_blank"
                        class="underline"
                        >{{ shop.slug }}</a
                    >
                </p>
                <p class="mt-1 text-sm">
                    {{ shop.plan }} <StatusPill :status="shop.status" />
                    <span v-if="shop.ends_at" class="text-slate-500">
                        · {{ t('admin.shops.ends') }}
                        {{ formatDate(shop.ends_at) }}</span
                    >
                    · {{ t('admin.shops.orders_month') }}:
                    {{ localDigits(shop.orders_month) }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    class="rounded bg-slate-800 px-3 py-2 text-sm text-white"
                    data-test="impersonate"
                    @click="router.post(admin.shops.impersonate(shop.id).url)"
                >
                    {{ t('admin.shops.impersonate') }}
                </button>
                <button
                    type="button"
                    class="rounded px-3 py-2 text-sm"
                    :class="
                        shop.suspended
                            ? 'bg-teal-700 text-white'
                            : 'bg-red-700 text-white'
                    "
                    data-test="suspend"
                    @click="suspend(!shop.suspended)"
                >
                    {{
                        shop.suspended
                            ? t('admin.shops.unsuspend')
                            : t('admin.shops.suspend')
                    }}
                </button>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <form
                class="space-y-2 rounded-xl border p-4 text-sm"
                @submit.prevent="
                    planForm.post(admin.shops.plan(shop.id).url, {
                        preserveScroll: true,
                    })
                "
            >
                <h2 class="font-semibold">
                    {{ t('admin.shops.change_plan') }}
                </h2>
                <div class="flex gap-2">
                    <select
                        v-model="planForm.plan_id"
                        class="h-9 flex-1 rounded-md border px-3 text-sm"
                    >
                        <option v-for="p in plans" :key="p.id" :value="p.id">
                            {{ p.name[locale as 'bn' | 'en'] ?? p.slug }}
                        </option>
                    </select>
                    <select
                        v-model="planForm.cycle"
                        class="h-9 rounded-md border px-3 text-sm"
                    >
                        <option value="monthly">
                            {{ t('plans.monthly') }}
                        </option>
                        <option value="six_months">
                            {{ t('plans.six_months') }}
                        </option>
                        <option value="yearly">{{ t('plans.yearly') }}</option>
                    </select>
                </div>
                <label class="block"
                    >{{ t('admin.shops.until') }}
                    <input
                        v-model="planForm.until"
                        type="date"
                        class="h-9 w-full rounded-md border px-3 text-sm"
                    />
                    <span class="text-xs text-red-700">{{
                        planForm.errors.until
                    }}</span>
                </label>
                <button
                    type="submit"
                    :disabled="planForm.processing"
                    class="rounded bg-teal-700 px-4 py-1.5 text-white"
                >
                    {{ t('common.save') }}
                </button>
            </form>

            <form
                class="space-y-2 rounded-xl border p-4 text-sm"
                @submit.prevent="
                    extendForm.post(admin.shops.extend(shop.id).url, {
                        preserveScroll: true,
                    })
                "
            >
                <h2 class="font-semibold">{{ t('admin.shops.extend') }}</h2>
                <label class="flex items-center gap-2">
                    <input
                        v-model="extendForm.days"
                        type="number"
                        min="1"
                        max="730"
                        class="h-9 w-24 rounded-md border px-3 text-sm"
                        data-test="extend-days"
                    />
                    {{ t('admin.shops.days') }}
                </label>
                <button
                    type="submit"
                    :disabled="extendForm.processing"
                    class="rounded bg-teal-700 px-4 py-1.5 text-white"
                    data-test="extend"
                >
                    {{ t('admin.shops.extend') }}
                </button>
            </form>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <section class="space-y-2">
                <h2 class="font-semibold">{{ t('admin.shops.members') }}</h2>
                <ul class="divide-y rounded-lg border text-sm">
                    <li
                        v-for="m in shop.members"
                        :key="m.email"
                        class="flex justify-between p-2"
                    >
                        <span
                            >{{ m.name }}
                            <span class="text-xs text-slate-500">{{
                                m.email
                            }}</span></span
                        >
                        <span class="text-xs">{{ m.role }}</span>
                    </li>
                </ul>
            </section>
            <section class="space-y-2">
                <h2 class="font-semibold">{{ t('admin.shops.devices') }}</h2>
                <ul class="divide-y rounded-lg border text-sm">
                    <li
                        v-for="d in shop.devices"
                        :key="d.name"
                        class="flex justify-between p-2"
                    >
                        <span
                            :class="
                                d.online ? 'text-teal-700' : 'text-slate-500'
                            "
                            >● {{ d.name }}</span
                        >
                        <span class="text-xs text-slate-500"
                            >v{{ d.version ?? '?' }} ·
                            {{
                                d.last_seen_at
                                    ? formatDate(d.last_seen_at, true)
                                    : t('admin.shops.never')
                            }}</span
                        >
                    </li>
                    <li v-if="!shop.devices.length" class="p-2 text-slate-400">
                        —
                    </li>
                </ul>
            </section>
        </div>

        <section class="space-y-2">
            <h2 class="font-semibold">{{ t('admin.shops.payments') }}</h2>
            <div class="overflow-x-auto rounded-lg border">
                <table class="w-full text-sm">
                    <tbody>
                        <tr
                            v-for="p in payments"
                            :key="p.id"
                            class="border-t first:border-t-0"
                        >
                            <td class="p-2 whitespace-nowrap">
                                {{ formatDate(p.date) }}
                            </td>
                            <td class="p-2">{{ p.plan }}</td>
                            <td class="p-2">{{ p.amount }}</td>
                            <td class="p-2">
                                {{ t(`billing.gateways.${p.gateway}`) }}
                                <span class="font-mono text-xs">{{
                                    p.transaction_id
                                }}</span>
                            </td>
                            <td class="p-2">
                                <StatusPill :status="p.status" />
                            </td>
                        </tr>
                        <tr v-if="!payments.length">
                            <td class="p-4 text-center text-slate-400">—</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="space-y-2">
            <h2 class="font-semibold">{{ t('admin.shops.activity') }}</h2>
            <AuditList :entries="audit" />
        </section>
    </div>
</template>
