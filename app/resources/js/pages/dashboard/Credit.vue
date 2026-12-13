<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { localDigits } from '@/i18n';
import dashboard from '@/routes/dashboard';
import type { CreditCustomerRow } from '@/types/dokan';

/** বাকির খাতা (§8.10): who owes how much, most first, and for how long. */
const props = defineProps<{
    customers: CreditCustomerRow[];
    totals: { due: string; collected_this_month: string };
    q: string;
}>();
const { t } = useI18n();
const search = ref(props.q);
const adding = ref(false);
const form = useForm({
    name: '',
    phone: '',
    organization: '',
    credit_limit: '' as string | number,
    note: '',
});

function submitSearch() {
    router.get(
        dashboard.credit().url,
        search.value ? { q: search.value } : {},
        { preserveState: true, replace: true },
    );
}

function days(since: string | null | undefined): number | null {
    return since
        ? Math.max(0, Math.floor((Date.now() - Date.parse(since)) / 86400000))
        : null;
}
</script>

<template>
    <Head :title="t('credit.title')" />
    <div class="space-y-4 p-4">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-xl font-semibold">{{ t('credit.title') }}</h1>
            <span
                class="rounded-full bg-amber-100 px-3 py-1 text-sm text-amber-900"
                data-test="credit-total-due"
                >{{ t('credit.total_due') }}: {{ totals.due }}</span
            >
            <span
                class="rounded-full bg-teal-100 px-3 py-1 text-sm text-teal-900"
                >{{ t('credit.collected_this_month') }}:
                {{ totals.collected_this_month }}</span
            >
            <button
                type="button"
                class="ml-auto rounded bg-teal-700 px-3 py-2 text-sm text-white"
                @click="adding = !adding"
            >
                + {{ t('credit.new_customer') }}
            </button>
        </div>

        <form
            v-if="adding"
            class="grid gap-2 rounded-lg border p-3 text-sm sm:grid-cols-2"
            @submit.prevent="form.post(dashboard.credit.store().url)"
        >
            <input
                v-model="form.name"
                required
                class="h-9 rounded-md border px-3 text-sm"
                :placeholder="t('credit.name')"
            />
            <div>
                <input
                    v-model="form.phone"
                    required
                    inputmode="tel"
                    class="h-9 w-full rounded-md border px-3 text-sm"
                    :placeholder="t('credit.phone')"
                />
                <p v-if="form.errors.phone" class="text-xs text-red-700">
                    {{ form.errors.phone }}
                </p>
            </div>
            <input
                v-model="form.organization"
                class="h-9 rounded-md border px-3 text-sm"
                :placeholder="t('credit.organization')"
            />
            <input
                v-model="form.credit_limit"
                type="number"
                min="0"
                class="h-9 rounded-md border px-3 text-sm"
                :placeholder="t('credit.limit_placeholder')"
            />
            <input
                v-model="form.note"
                class="h-9 rounded-md border px-3 text-sm sm:col-span-2"
                :placeholder="t('credit.note')"
            />
            <button
                type="submit"
                :disabled="form.processing"
                class="rounded bg-teal-700 py-2 text-white sm:col-span-2"
            >
                {{ t('common.save') }}
            </button>
        </form>

        <form class="flex max-w-md gap-2" @submit.prevent="submitSearch">
            <input
                v-model="search"
                type="search"
                :placeholder="t('credit.search_placeholder')"
                class="flex-1 rounded border px-3 py-2"
            />
            <button type="submit" class="rounded bg-slate-800 px-4 text-white">
                {{ t('common.search') }}
            </button>
        </form>

        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-left dark:bg-slate-800">
                    <tr>
                        <th class="p-2">{{ t('credit.name') }}</th>
                        <th class="p-2">{{ t('credit.phone') }}</th>
                        <th class="p-2 text-right">{{ t('credit.due') }}</th>
                        <th class="p-2">{{ t('credit.since') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="c in customers"
                        :key="c.id"
                        class="border-t"
                        :data-test="'credit-row-' + c.id"
                    >
                        <td class="p-2">
                            <Link
                                :href="dashboard.credit.show(c.id).url"
                                class="font-medium text-teal-800 underline"
                                >{{ c.name }}</Link
                            >
                            <span
                                v-if="c.organization"
                                class="block text-xs text-slate-500"
                                >{{ c.organization }}</span
                            >
                        </td>
                        <td class="p-2">{{ c.phone }}</td>
                        <td
                            class="p-2 text-right font-semibold"
                            :class="
                                c.over_limit
                                    ? 'text-red-700'
                                    : c.balance > 0
                                      ? ''
                                      : 'text-slate-400'
                            "
                        >
                            {{ c.balance_display }}
                            <span v-if="c.over_limit" class="block text-xs"
                                >⚠ {{ t('credit.over_limit') }}</span
                            >
                        </td>
                        <td class="p-2 text-slate-600">
                            <template v-if="days(c.owing_since) !== null">{{
                                t('credit.days', {
                                    n: localDigits(days(c.owing_since)!),
                                })
                            }}</template>
                        </td>
                    </tr>
                    <tr v-if="!customers.length">
                        <td colspan="4" class="p-6 text-center text-slate-400">
                            {{ t('credit.empty') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
