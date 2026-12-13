<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { localDigits } from '@/i18n';
import dashboard from '@/routes/dashboard';
import type { CreditCustomerRow, CurrentShopProp } from '@/types/dokan';

interface Entry {
    id: number;
    type: 'charge' | 'payment' | 'adjustment';
    amount: number;
    amount_display: string;
    balance_display: string;
    method: string | null;
    note: string | null;
    order: { id: number; token_no: number } | null;
    occurred_at: string;
    deletable: boolean;
}

/** One credit customer's ledger, payments and monthly statement (§8.10). */
const props = defineProps<{
    customer: CreditCustomerRow & { credit_limit_value: number | null };
    entries: Entry[];
    months: { value: string; label: string }[];
}>();
const { t, locale } = useI18n();
const page = usePage();
const isOwner = computed(
    () => (page.props.shop as CurrentShopProp | null)?.role === 'owner',
);

const today = new Date().toISOString().slice(0, 10);
const payment = useForm({
    amount: '' as string | number,
    method: 'cash',
    date: today,
    note: '',
});
const adjusting = ref(false);
const adjustment = useForm({ amount: '' as string | number, note: '' });
const editing = ref(false);
const edit = useForm({
    name: props.customer.name,
    phone: props.customer.phone,
    organization: props.customer.organization ?? '',
    credit_limit: (props.customer.credit_limit_value ?? '') as string | number,
    note: props.customer.note ?? '',
});
const month = ref(props.months[0]?.value ?? '');

const date = (iso: string) =>
    new Date(iso).toLocaleDateString(locale.value === 'bn' ? 'bn-BD' : 'en-GB');

function pay() {
    payment.post(dashboard.credit.payments(props.customer.id).url, {
        preserveScroll: true,
        onSuccess: () => payment.reset('amount', 'note'),
    });
}

function adjust() {
    adjustment.post(dashboard.credit.adjustments(props.customer.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            adjustment.reset();
            adjusting.value = false;
        },
    });
}

function remove(entry: Entry) {
    if (confirm(t('credit.confirm_delete_entry'))) {
        router.delete(dashboard.credit.entries.destroy(entry.id).url, {
            preserveScroll: true,
        });
    }
}

function statementUrl(download = false) {
    return dashboard.credit.statement(
        { customer: props.customer.id, month: month.value },
        download ? { query: { download: 1 } } : undefined,
    ).url;
}
</script>

<template>
    <Head :title="customer.name" />
    <div class="space-y-4 p-4">
        <Link
            :href="dashboard.credit().url"
            class="text-sm text-teal-700 underline"
            >← {{ t('credit.title') }}</Link
        >

        <div class="flex flex-wrap items-start gap-4">
            <div class="min-w-0 flex-1">
                <h1 class="text-xl font-semibold">{{ customer.name }}</h1>
                <p class="text-sm text-slate-600">
                    {{ customer.phone
                    }}<span v-if="customer.organization">
                        · {{ customer.organization }}</span
                    >
                </p>
                <p v-if="customer.note" class="text-sm text-slate-500">
                    {{ customer.note }}
                </p>
                <button
                    type="button"
                    class="mt-1 text-sm text-teal-700 underline"
                    @click="editing = !editing"
                >
                    {{ t('common.edit') }}
                </button>
            </div>
            <div
                class="rounded-xl p-4 text-right"
                :class="
                    customer.over_limit
                        ? 'bg-red-50 text-red-900'
                        : 'bg-amber-50 text-amber-950'
                "
            >
                <p class="text-sm">{{ t('credit.due') }}</p>
                <p class="text-2xl font-bold" data-test="customer-balance">
                    {{ customer.balance_display }}
                </p>
                <p v-if="customer.credit_limit_display" class="text-xs">
                    {{ t('credit.limit') }}: {{ customer.credit_limit_display }}
                </p>
            </div>
        </div>

        <form
            v-if="editing"
            class="grid gap-2 rounded-lg border p-3 text-sm sm:grid-cols-2"
            @submit.prevent="
                edit.put(dashboard.credit.update(customer.id).url, {
                    preserveScroll: true,
                    onSuccess: () => (editing = false),
                })
            "
        >
            <input
                v-model="edit.name"
                required
                class="h-9 rounded-md border px-3 text-sm"
            />
            <input
                v-model="edit.phone"
                required
                class="h-9 rounded-md border px-3 text-sm"
            />
            <input
                v-model="edit.organization"
                class="h-9 rounded-md border px-3 text-sm"
                :placeholder="t('credit.organization')"
            />
            <input
                v-model="edit.credit_limit"
                type="number"
                min="0"
                class="h-9 rounded-md border px-3 text-sm"
                :placeholder="t('credit.limit_placeholder')"
            />
            <input
                v-model="edit.note"
                class="h-9 rounded-md border px-3 text-sm sm:col-span-2"
                :placeholder="t('credit.note')"
            />
            <p
                v-if="Object.keys(edit.errors).length"
                class="text-xs text-red-700 sm:col-span-2"
            >
                {{ Object.values(edit.errors)[0] }}
            </p>
            <div class="flex gap-2 sm:col-span-2">
                <button
                    type="submit"
                    class="rounded bg-teal-700 px-4 py-2 text-white"
                >
                    {{ t('common.save') }}
                </button>
                <button
                    v-if="isOwner && customer.balance === 0"
                    type="button"
                    class="rounded border border-red-300 px-3 py-2 text-red-700"
                    @click="
                        router.delete(dashboard.credit.destroy(customer.id).url)
                    "
                >
                    {{ t('credit.delete_customer') }}
                </button>
            </div>
        </form>

        <div class="grid gap-4 lg:grid-cols-2">
            <!-- টাকা জমা -->
            <form
                class="space-y-2 rounded-lg border p-3 text-sm"
                data-test="payment-form"
                @submit.prevent="pay"
            >
                <h2 class="font-semibold">{{ t('credit.receive') }}</h2>
                <div class="flex flex-wrap gap-2">
                    <input
                        v-model="payment.amount"
                        type="number"
                        min="0.5"
                        step="0.5"
                        required
                        class="h-9 w-28 rounded-md border px-3 text-sm"
                        :placeholder="t('credit.amount')"
                        data-test="payment-amount"
                    />
                    <select
                        v-model="payment.method"
                        class="h-9 rounded-md border px-3 text-sm"
                    >
                        <option
                            v-for="m in ['cash', 'bkash', 'nagad']"
                            :key="m"
                            :value="m"
                        >
                            {{ t('credit.methods.' + m) }}
                        </option>
                    </select>
                    <input
                        v-model="payment.date"
                        type="date"
                        :max="today"
                        class="h-9 rounded-md border px-3 text-sm"
                    />
                </div>
                <input
                    v-model="payment.note"
                    class="h-9 w-full rounded-md border px-3 text-sm"
                    :placeholder="t('credit.note')"
                />
                <p v-if="payment.errors.amount" class="text-xs text-red-700">
                    {{ payment.errors.amount }}
                </p>
                <div class="flex items-center gap-3">
                    <button
                        type="submit"
                        :disabled="payment.processing"
                        class="rounded bg-teal-700 px-4 py-2 text-white"
                        data-test="payment-save"
                    >
                        {{ t('credit.receive') }}
                    </button>
                    <button
                        type="button"
                        class="text-xs text-slate-500 underline"
                        @click="adjusting = !adjusting"
                    >
                        {{ t('credit.adjust') }}
                    </button>
                </div>
                <div
                    v-if="adjusting"
                    class="flex flex-wrap gap-2 border-t pt-2"
                >
                    <input
                        v-model="adjustment.amount"
                        type="number"
                        step="0.5"
                        class="h-9 w-28 rounded-md border px-3 text-sm"
                        :placeholder="t('credit.adjust_amount')"
                    />
                    <input
                        v-model="adjustment.note"
                        class="h-9 min-w-0 flex-1 rounded-md border px-3 text-sm"
                        :placeholder="t('credit.adjust_reason')"
                    />
                    <button
                        type="button"
                        class="rounded border px-3"
                        @click="adjust"
                    >
                        {{ t('common.save') }}
                    </button>
                </div>
            </form>

            <!-- মাসিক বিবরণী -->
            <div class="space-y-2 rounded-lg border p-3 text-sm">
                <h2 class="font-semibold">{{ t('credit.statement') }}</h2>
                <select
                    v-model="month"
                    class="h-9 w-full rounded-md border px-3 text-sm"
                >
                    <option v-for="m in months" :key="m.value" :value="m.value">
                        {{ m.label }}
                    </option>
                </select>
                <div class="flex gap-2">
                    <a
                        :href="statementUrl()"
                        target="_blank"
                        class="rounded bg-slate-800 px-4 py-2 text-white"
                        data-test="statement-open"
                        >🖨 {{ t('credit.print_statement') }}</a
                    >
                    <a
                        :href="statementUrl(true)"
                        class="rounded border px-4 py-2"
                        >⬇ {{ t('board.download') }}</a
                    >
                </div>
            </div>
        </div>

        <!-- লেজার -->
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm" data-test="ledger">
                <thead class="bg-slate-50 text-left dark:bg-slate-800">
                    <tr>
                        <th class="p-2">{{ t('credit.date') }}</th>
                        <th class="p-2">{{ t('credit.details') }}</th>
                        <th class="p-2 text-right">{{ t('credit.charge') }}</th>
                        <th class="p-2 text-right">{{ t('credit.paid') }}</th>
                        <th class="p-2 text-right">
                            {{ t('credit.balance') }}
                        </th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="e in entries" :key="e.id" class="border-t">
                        <td class="p-2 whitespace-nowrap">
                            {{ date(e.occurred_at) }}
                        </td>
                        <td class="p-2">
                            <template v-if="e.order">{{
                                t('credit.order_token', {
                                    n: localDigits(e.order.token_no),
                                })
                            }}</template>
                            <template v-else>{{
                                t('credit.types.' + e.type)
                            }}</template>
                            <span v-if="e.method">
                                ({{ t('credit.methods.' + e.method) }})</span
                            >
                            <span
                                v-if="e.note && !e.order"
                                class="text-slate-500"
                            >
                                — {{ e.note }}</span
                            >
                        </td>
                        <td class="p-2 text-right">
                            {{ e.amount > 0 ? e.amount_display : '' }}
                        </td>
                        <td class="p-2 text-right text-teal-800">
                            {{ e.amount < 0 ? e.amount_display : '' }}
                        </td>
                        <td class="p-2 text-right font-medium">
                            {{ e.balance_display }}
                        </td>
                        <td class="p-2 text-right">
                            <button
                                v-if="e.deletable"
                                type="button"
                                class="text-slate-400"
                                :title="t('common.remove')"
                                @click="remove(e)"
                            >
                                ✕
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!entries.length">
                        <td colspan="6" class="p-6 text-center text-slate-400">
                            {{ t('credit.no_entries') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
