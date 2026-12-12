<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { localDigits } from '@/i18n';
import { formatDate } from '@/lib/dates';
import admin from '@/routes/admin';

/** Shop referrals (§10.5): who referred whom, top referrers, cancel abuse. */
defineProps<{
    referrals: {
        id: number;
        referrer: string | null;
        referred: string | null;
        status: 'pending' | 'qualified' | 'rejected';
        rejected_reason: string | null;
        qualified_at: string | null;
        created_at: string;
    }[];
    top: { shop: string | null; total: number; qualified: number }[];
}>();
const { t } = useI18n();

function reject(id: number) {
    const reason = prompt(t('admin.referrals.reason'));

    if (reason) {
        router.post(
            admin.referrals.reject(id).url,
            { reason },
            { preserveScroll: true },
        );
    }
}
</script>

<template>
    <Head :title="t('admin.nav.referrals')" />
    <div class="space-y-4 p-4">
        <h1 class="text-xl font-semibold">{{ t('admin.nav.referrals') }}</h1>

        <section v-if="top.length" class="space-y-2">
            <h2 class="font-semibold">{{ t('admin.referrals.top') }}</h2>
            <ol class="list-decimal space-y-1 pl-6 text-sm">
                <li v-for="r in top" :key="r.shop ?? ''">
                    {{ r.shop }} — {{ localDigits(r.qualified) }} /
                    {{ localDigits(r.total) }}
                </li>
            </ol>
        </section>

        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-left dark:bg-slate-800">
                    <tr>
                        <th class="p-2">{{ t('admin.referrals.referrer') }}</th>
                        <th class="p-2">{{ t('admin.referrals.referred') }}</th>
                        <th class="p-2"></th>
                        <th class="p-2">{{ t('billing.date') }}</th>
                        <th class="p-2"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in referrals" :key="r.id" class="border-t">
                        <td class="p-2">{{ r.referrer }}</td>
                        <td class="p-2">{{ r.referred }}</td>
                        <td class="p-2">
                            {{ t(`admin.referrals.status.${r.status}`) }}
                            <span
                                v-if="r.rejected_reason"
                                class="block text-xs text-red-700"
                                >{{ r.rejected_reason }}</span
                            >
                        </td>
                        <td class="p-2 text-xs whitespace-nowrap">
                            {{ formatDate(r.qualified_at ?? r.created_at) }}
                        </td>
                        <td class="p-2 text-right">
                            <button
                                v-if="r.status !== 'rejected'"
                                type="button"
                                class="text-xs text-red-700 underline"
                                @click="reject(r.id)"
                            >
                                {{ t('admin.referrals.reject') }}
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!referrals.length">
                        <td colspan="5" class="p-6 text-center text-slate-400">
                            {{ t('admin.referrals.empty') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
