<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import CycleToggle from '@/components/billing/CycleToggle.vue';
import PlanFeatureList from '@/components/billing/PlanFeatureList.vue';
import { localDigits } from '@/i18n';
import { formatDate } from '@/lib/dates';
import billingRoutes from '@/routes/billing';
import type { BillingCycle, BillingSummaryProp, PlanCard } from '@/types/dokan';

/**
 * Owner billing page (§8.9): plan and end date, orders this month against the limit, change
 * plan or cycle, pay (online or bKash/Nagad with TrxID), history with invoices, and the
 * referral link (§10.5).
 */
type PaymentRow = {
    id: number;
    date: string;
    plan: string | null;
    cycle: BillingCycle | null;
    amount_display: string;
    gateway: string;
    status: string;
    transaction_id: string | null;
    rejected_reason: string | null;
    invoice: { number: string; url: string } | null;
};

const props = defineProps<{
    canManage: boolean;
    summary: BillingSummaryProp;
    currentPlanId: number | null;
    currentCycle: BillingCycle;
    plans: PlanCard[];
    payments: PaymentRow[];
    manual: { bkash: string | null; nagad: string | null };
    online: string[];
    referral: {
        code: string;
        link: string;
        reward_days: number;
        stats: {
            referred: number;
            pending: number;
            qualified: number;
            free_days: number;
        };
    } | null;
}>();
const { t } = useI18n();

const cycle = ref<BillingCycle>(props.currentCycle);
const planId = ref<number | null>(props.currentPlanId);
const coupon = ref('');
const quote = ref<{
    subtotal: string;
    discount: string | null;
    total: string;
    total_paisa: number;
} | null>(null);
const quoteError = ref<string | null>(null);
const copied = ref(false);

const selected = computed(() => props.plans.find((p) => p.id === planId.value));
const savings = computed(() => ({
    six_months: Math.max(
        0,
        ...props.plans.map((p) => p.six_months_savings_percent),
    ),
    yearly: Math.max(0, ...props.plans.map((p) => p.savings_percent)),
}));
const priceKey = {
    monthly: ['monthly_display', 'plans.per_month'],
    six_months: ['six_months_display', 'plans.per_six_months'],
    yearly: ['yearly_display', 'plans.per_year'],
} as const;
const usage = computed(() => props.summary.usage);
const manualGateways = computed(() =>
    (['bkash', 'nagad'] as const).filter((g) => props.manual[g]),
);

const form = useForm({
    plan_id: 0,
    cycle: 'monthly',
    coupon: '',
    gateway: 'manual_bkash',
    transaction_id: '',
    sender_number: '',
});
if (manualGateways.value[0] === 'nagad') {
    form.gateway = 'manual_nagad';
}

async function loadQuote() {
    quoteError.value = null;

    if (!selected.value) {
        quote.value = null;

        return;
    }

    const url = billingRoutes.quote({
        query: {
            plan_id: selected.value.id,
            cycle: cycle.value,
            ...(coupon.value ? { coupon: coupon.value } : {}),
        },
    }).url;
    const res = await fetch(url, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    });
    const body = await res.json();

    if (res.ok) {
        quote.value = body;
    } else {
        quote.value = null;
        quoteError.value =
            (
                Object.values(body.errors ?? {})[0] as string[] | undefined
            )?.[0] ??
            body.message ??
            t('common.error');
    }
}

watch(
    [planId, cycle],
    () => {
        if (props.canManage) {
            void loadQuote();
        }
    },
    { immediate: true },
);

function payload() {
    return {
        plan_id: planId.value,
        cycle: cycle.value,
        coupon: coupon.value || null,
    };
}

function payOnline() {
    router.post(billingRoutes.online().url, {
        ...payload(),
        gateway: props.online[0],
    });
}

function submitManual() {
    form.transform((d) => ({ ...d, ...payload() })).post(
        billingRoutes.manual().url,
        {
            preserveScroll: true,
            onSuccess: () => form.reset('transaction_id', 'sender_number'),
        },
    );
}

const manualNumber = computed(() =>
    form.gateway === 'manual_nagad' ? props.manual.nagad : props.manual.bkash,
);

async function copyLink() {
    if (props.referral) {
        await navigator.clipboard?.writeText(props.referral.link);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    }
}

const whatsappUrl = computed(() =>
    props.referral
        ? 'https://wa.me/?text=' +
          encodeURIComponent(
              t('billing.referral.share_text', { link: props.referral.link }),
          )
        : '',
);

const statusClass: Record<string, string> = {
    trialing: 'bg-sky-100 text-sky-900',
    active: 'bg-teal-100 text-teal-900',
    grace: 'bg-amber-100 text-amber-900',
    expired: 'bg-red-100 text-red-900',
    pending: 'bg-amber-100 text-amber-900',
    paid: 'bg-teal-100 text-teal-900',
    failed: 'bg-red-100 text-red-900',
    refunded: 'bg-slate-200 text-slate-800',
};
</script>

<template>
    <Head :title="t('billing.title')" />
    <div class="space-y-6 p-4">
        <h1 class="text-xl font-semibold">{{ t('billing.title') }}</h1>

        <!-- Current plan and usage -->
        <section
            class="grid gap-4 rounded-xl border p-4 sm:grid-cols-2"
            data-test="billing-current"
        >
            <div class="space-y-1">
                <p class="text-sm text-slate-500">{{ t('billing.current') }}</p>
                <p
                    class="flex flex-wrap items-center gap-2 text-lg font-semibold"
                >
                    {{ summary.plan.name }}
                    <span
                        class="rounded-full px-2 py-0.5 text-xs"
                        :class="statusClass[summary.status]"
                        data-test="billing-status"
                        >{{ t(`billing.status.${summary.status}`) }}</span
                    >
                </p>
                <p v-if="summary.ends_at" class="text-sm text-slate-600">
                    <template v-if="summary.status === 'grace'">{{
                        t('billing.grace_ends', {
                            date: formatDate(summary.grace_ends_at),
                        })
                    }}</template>
                    <template v-else
                        >{{
                            t('billing.ends', {
                                date: formatDate(summary.ends_at),
                            })
                        }}
                        ·
                        {{
                            t('billing.days_left', {
                                n: localDigits(summary.days_left),
                            })
                        }}</template
                    >
                </p>
            </div>
            <div class="space-y-1">
                <p class="text-sm text-slate-500">{{ t('billing.usage') }}</p>
                <p class="text-lg font-semibold" data-test="billing-usage">
                    {{
                        usage.limit < 0
                            ? t('billing.usage_unlimited', {
                                  used: localDigits(usage.orders),
                              })
                            : t('billing.usage_of', {
                                  used: localDigits(usage.orders),
                                  limit: localDigits(usage.limit),
                              })
                    }}
                </p>
                <div
                    v-if="usage.percent !== null"
                    class="h-2 overflow-hidden rounded-full bg-slate-200"
                >
                    <div
                        class="h-full rounded-full"
                        :class="
                            usage.percent >= 100
                                ? 'bg-red-600'
                                : usage.percent >= 80
                                  ? 'bg-amber-500'
                                  : 'bg-teal-600'
                        "
                        :style="{ width: Math.min(100, usage.percent) + '%' }"
                    />
                </div>
            </div>
            <p
                v-for="(o, key) in summary.over"
                :key="key"
                class="rounded bg-amber-50 p-2 text-sm text-amber-900 sm:col-span-2"
            >
                {{
                    t(`billing.over_${key}`, {
                        used: localDigits(o!.used),
                        limit: localDigits(o!.limit),
                    })
                }}
            </p>
        </section>

        <!-- Plans -->
        <section class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold">{{ t('billing.choose') }}</h2>
                <CycleToggle v-model="cycle" :savings="savings" />
            </div>
            <p v-if="!canManage" class="text-sm text-slate-500">
                {{ t('billing.staff_readonly') }}
            </p>
            <div class="grid gap-3 md:grid-cols-3">
                <button
                    v-for="plan in plans"
                    :key="plan.id"
                    type="button"
                    :disabled="!canManage"
                    class="flex flex-col gap-3 rounded-xl border p-4 text-left disabled:cursor-default"
                    :class="
                        planId === plan.id
                            ? 'border-2 border-teal-600 bg-teal-50/50 dark:bg-teal-950/30'
                            : ''
                    "
                    :data-test="'billing-plan-' + plan.slug"
                    @click="planId = plan.id"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span class="font-semibold">{{ plan.name }}</span>
                        <span
                            v-if="plan.id === currentPlanId"
                            class="rounded-full bg-slate-800 px-2 py-0.5 text-xs text-white"
                            >{{ t('billing.this_plan') }}</span
                        >
                    </div>
                    <div>
                        <span class="text-2xl font-bold">{{
                            plan[priceKey[cycle][0]]
                        }}</span>
                        <span class="text-sm text-slate-500">{{
                            t(priceKey[cycle][1])
                        }}</span>
                    </div>
                    <PlanFeatureList :plan="plan" />
                </button>
            </div>
        </section>

        <!-- Checkout -->
        <section
            v-if="canManage && selected"
            class="max-w-xl space-y-4 rounded-xl border p-4"
            data-test="checkout"
        >
            <h2 class="font-semibold">
                {{
                    t('billing.pay_title', {
                        plan: selected.name,
                        cycle: t(`plans.${cycle}`),
                    })
                }}
            </h2>

            <form class="flex gap-2" @submit.prevent="loadQuote">
                <input
                    v-model="coupon"
                    class="flex-1 rounded border px-3 py-2 uppercase"
                    :placeholder="t('billing.coupon')"
                    data-test="coupon-input"
                />
                <button
                    type="submit"
                    class="rounded bg-slate-800 px-4 text-white"
                >
                    {{ t('billing.apply') }}
                </button>
            </form>
            <p
                v-if="quoteError"
                class="text-sm text-red-700"
                data-test="quote-error"
            >
                {{ quoteError }}
            </p>

            <dl v-if="quote" class="space-y-1 text-sm" data-test="quote">
                <div class="flex justify-between">
                    <dt>{{ t('billing.subtotal') }}</dt>
                    <dd>{{ quote.subtotal }}</dd>
                </div>
                <div
                    v-if="quote.discount"
                    class="flex justify-between text-teal-800"
                >
                    <dt>{{ t('billing.discount') }}</dt>
                    <dd>− {{ quote.discount }}</dd>
                </div>
                <div
                    class="flex justify-between border-t pt-1 text-base font-semibold"
                >
                    <dt>{{ t('billing.total') }}</dt>
                    <dd data-test="quote-total">{{ quote.total }}</dd>
                </div>
            </dl>
            <p class="text-xs text-slate-500">{{ t('billing.carry_note') }}</p>

            <button
                v-if="online.length && quote"
                type="button"
                class="w-full rounded-lg bg-teal-700 py-2.5 font-medium text-white"
                data-test="pay-online"
                @click="payOnline"
            >
                {{ t('billing.pay_online') }}
            </button>

            <div class="space-y-3 border-t pt-3">
                <p class="text-sm font-medium">{{ t('billing.or_manual') }}</p>
                <p v-if="!manualGateways.length" class="text-sm text-slate-500">
                    {{ t('billing.manual_none') }}
                </p>
                <form
                    v-else
                    class="grid gap-2 sm:grid-cols-2"
                    @submit.prevent="submitManual"
                >
                    <div class="flex gap-2 sm:col-span-2">
                        <label
                            v-for="g in manualGateways"
                            :key="g"
                            class="flex flex-1 cursor-pointer items-center justify-center gap-2 rounded border py-2 text-sm"
                            :class="
                                form.gateway === 'manual_' + g
                                    ? 'border-teal-600 bg-teal-50 dark:bg-teal-950/40'
                                    : ''
                            "
                        >
                            <input
                                v-model="form.gateway"
                                type="radio"
                                :value="'manual_' + g"
                                class="sr-only"
                            />
                            {{ t(`billing.gateways.manual_${g}`) }}
                        </label>
                    </div>
                    <p
                        v-if="quote && manualNumber"
                        class="rounded bg-slate-100 p-2 text-sm sm:col-span-2 dark:bg-slate-800"
                        data-test="send-to"
                    >
                        {{
                            t('billing.send_to', {
                                amount: quote.total,
                                number: manualNumber,
                                gateway: t(`billing.gateways.${form.gateway}`),
                            })
                        }}
                    </p>
                    <div>
                        <input
                            v-model="form.transaction_id"
                            required
                            class="w-full rounded border px-3 py-2 uppercase"
                            :placeholder="t('billing.trx')"
                            data-test="trx-input"
                        />
                        <p
                            v-if="form.errors.transaction_id"
                            class="text-xs text-red-700"
                        >
                            {{ form.errors.transaction_id }}
                        </p>
                    </div>
                    <div>
                        <input
                            v-model="form.sender_number"
                            required
                            inputmode="tel"
                            class="w-full rounded border px-3 py-2"
                            :placeholder="t('billing.sender')"
                            data-test="sender-input"
                        />
                        <p
                            v-if="form.errors.sender_number"
                            class="text-xs text-red-700"
                        >
                            {{ form.errors.sender_number }}
                        </p>
                    </div>
                    <p
                        v-if="form.errors.coupon || form.errors.plan_id"
                        class="text-xs text-red-700 sm:col-span-2"
                    >
                        {{ form.errors.coupon || form.errors.plan_id }}
                    </p>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg border border-teal-700 py-2 font-medium text-teal-800 sm:col-span-2"
                        data-test="submit-manual"
                    >
                        {{ t('billing.submit_manual') }}
                    </button>
                </form>
            </div>
        </section>

        <!-- Referral -->
        <section
            v-if="referral"
            class="max-w-xl space-y-2 rounded-xl border border-dashed border-teal-600 p-4"
            data-test="referral"
        >
            <h2 class="font-semibold">{{ t('billing.referral.title') }}</h2>
            <p class="text-sm text-slate-600">
                {{
                    t('billing.referral.body', {
                        n: localDigits(referral.reward_days),
                    })
                }}
            </p>
            <p class="text-sm">
                {{ t('billing.referral.code') }}:
                <strong class="font-mono" data-test="referral-code">{{
                    referral.code
                }}</strong>
            </p>
            <input
                :value="referral.link"
                readonly
                class="w-full rounded border bg-slate-50 px-3 py-2 text-sm dark:bg-slate-800"
                @focus="($event.target as HTMLInputElement).select()"
            />
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    class="rounded bg-slate-800 px-3 py-1.5 text-sm text-white"
                    @click="copyLink"
                >
                    {{
                        copied
                            ? t('common.copied')
                            : t('billing.referral.copy_link')
                    }}
                </button>
                <a
                    :href="whatsappUrl"
                    target="_blank"
                    rel="noopener"
                    class="rounded bg-green-600 px-3 py-1.5 text-sm text-white"
                    >{{ t('billing.referral.whatsapp') }}</a
                >
            </div>
            <p class="text-xs text-slate-500">
                {{
                    t('billing.referral.stats', {
                        referred: localDigits(referral.stats.referred),
                        qualified: localDigits(referral.stats.qualified),
                        days: localDigits(referral.stats.free_days),
                    })
                }}
            </p>
        </section>

        <!-- History -->
        <section class="space-y-2">
            <h2 class="text-lg font-semibold">{{ t('billing.history') }}</h2>
            <div class="overflow-x-auto rounded-lg border">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-left dark:bg-slate-800">
                        <tr>
                            <th class="p-2">{{ t('billing.date') }}</th>
                            <th class="p-2">{{ t('billing.plan') }}</th>
                            <th class="p-2 text-right">
                                {{ t('billing.amount') }}
                            </th>
                            <th class="p-2">{{ t('billing.gateway') }}</th>
                            <th class="p-2"></th>
                            <th class="p-2">{{ t('billing.invoice') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="p in payments"
                            :key="p.id"
                            class="border-t"
                            :data-test="'payment-' + p.id"
                        >
                            <td class="p-2 whitespace-nowrap">
                                {{ formatDate(p.date) }}
                            </td>
                            <td class="p-2">
                                {{ p.plan }}
                                <span
                                    v-if="p.cycle"
                                    class="text-xs text-slate-500"
                                    >({{ t(`plans.${p.cycle}`) }})</span
                                >
                            </td>
                            <td class="p-2 text-right">
                                {{ p.amount_display }}
                            </td>
                            <td class="p-2">
                                {{ t(`billing.gateways.${p.gateway}`) }}
                                <span
                                    v-if="p.transaction_id"
                                    class="block font-mono text-xs text-slate-500"
                                    >{{ p.transaction_id }}</span
                                >
                            </td>
                            <td class="p-2">
                                <span
                                    class="rounded-full px-2 py-0.5 text-xs"
                                    :class="statusClass[p.status]"
                                    >{{ t(`billing.status.${p.status}`) }}</span
                                >
                                <span
                                    v-if="
                                        p.rejected_reason &&
                                        p.rejected_reason !== 'gateway_error'
                                    "
                                    class="block text-xs text-red-700"
                                    >{{ p.rejected_reason }}</span
                                >
                            </td>
                            <td class="p-2">
                                <a
                                    v-if="p.invoice"
                                    :href="p.invoice.url"
                                    target="_blank"
                                    class="text-teal-800 underline"
                                    >{{ p.invoice.number }}</a
                                >
                            </td>
                        </tr>
                        <tr v-if="!payments.length">
                            <td
                                colspan="6"
                                class="p-6 text-center text-slate-400"
                            >
                                {{ t('billing.history_empty') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
