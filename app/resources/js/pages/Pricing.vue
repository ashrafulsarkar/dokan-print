<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import CycleToggle from '@/components/billing/CycleToggle.vue';
import PlanFeatureList from '@/components/billing/PlanFeatureList.vue';
import { localDigits } from '@/i18n';
import { dashboard, home, login } from '@/routes';
import pricingRoutes from '@/routes/pricing';
import type { PlanCard } from '@/types/dokan';

/** Public pricing page (§10.1): monthly/yearly toggle, saving badge from the database. */
const props = defineProps<{
    plans: PlanCard[];
    defaultDiscount: number;
    trialDays: number;
    referralCode: string | null;
}>();
const { t } = useI18n();
const page = usePage();
const user = computed(() => (page.props.auth as { user?: unknown }).user);
const cycle = ref<'monthly' | 'yearly'>('monthly');

// The badge shows the biggest saving any plan offers (usually the default discount).
const savings = computed(() =>
    Math.max(0, ...props.plans.map((p) => p.savings_percent)),
);
</script>

<template>
    <Head :title="t('plans.title')" />
    <div class="min-h-screen bg-slate-50 dark:bg-slate-950">
        <header class="flex items-center justify-between px-4 py-3">
            <Link :href="home()" class="text-lg font-bold text-teal-800"
                >DokanPrint</Link
            >
            <Link
                :href="user ? dashboard() : login()"
                class="rounded border px-3 py-1.5 text-sm"
                >{{ user ? t('nav.orders') : t('plans.login') }}</Link
            >
        </header>

        <main class="mx-auto max-w-6xl space-y-6 px-4 pb-12">
            <div class="space-y-2 pt-4 text-center">
                <h1 class="text-2xl font-bold sm:text-3xl">
                    {{ t('plans.title') }}
                </h1>
                <p class="text-slate-600">
                    {{ t('plans.subtitle', { days: localDigits(trialDays) }) }}
                </p>
                <CycleToggle v-model="cycle" :savings="savings" />
                <p
                    v-if="referralCode"
                    class="mx-auto max-w-md rounded bg-teal-50 p-2 text-sm text-teal-900"
                    data-test="referral-note"
                >
                    {{ t('plans.referral_note', { code: referralCode }) }}
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-3">
                <section
                    v-for="plan in plans"
                    :key="plan.id"
                    class="relative flex flex-col gap-4 rounded-xl border bg-white p-5 dark:bg-slate-900"
                    :class="plan.is_popular ? 'border-2 border-teal-600' : ''"
                    :data-test="'plan-' + plan.slug"
                >
                    <span
                        v-if="plan.is_popular"
                        class="absolute -top-3 left-5 rounded-full bg-teal-700 px-3 py-0.5 text-xs text-white"
                        >{{ t('plans.popular') }}</span
                    >
                    <div>
                        <h2 class="text-lg font-semibold">{{ plan.name }}</h2>
                        <p
                            v-if="plan.description"
                            class="text-sm text-slate-500"
                        >
                            {{ plan.description }}
                        </p>
                    </div>

                    <div data-test="plan-price">
                        <template v-if="cycle === 'monthly'">
                            <span class="text-3xl font-bold">{{
                                plan.monthly_display
                            }}</span>
                            <span class="text-slate-500">{{
                                t('plans.per_month')
                            }}</span>
                        </template>
                        <template v-else>
                            <span class="text-3xl font-bold">{{
                                plan.yearly_display
                            }}</span>
                            <span class="text-slate-500">{{
                                t('plans.per_year')
                            }}</span>
                            <p
                                v-if="plan.monthly > 0"
                                class="text-sm text-teal-800"
                            >
                                {{
                                    t('plans.yearly_per_month', {
                                        amount: plan.yearly_per_month_display,
                                    })
                                }}
                            </p>
                        </template>
                    </div>

                    <Link
                        :href="pricingRoutes.start(plan.slug)"
                        class="rounded-lg py-2.5 text-center font-medium"
                        :class="
                            plan.is_popular
                                ? 'bg-teal-700 text-white'
                                : 'border border-teal-700 text-teal-800'
                        "
                        :data-test="'start-' + plan.slug"
                        >{{ t('plans.start') }}</Link
                    >
                    <p
                        v-if="plan.trial_days > 0"
                        class="-mt-2 text-center text-xs text-slate-500"
                    >
                        {{
                            t('plans.trial', {
                                n: localDigits(plan.trial_days),
                            })
                        }}
                    </p>

                    <PlanFeatureList :plan="plan" />
                </section>
            </div>
        </main>
    </div>
</template>
