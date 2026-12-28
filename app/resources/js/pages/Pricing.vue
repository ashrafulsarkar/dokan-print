<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import CycleToggle from '@/components/billing/CycleToggle.vue';
import PlanFeatureList from '@/components/billing/PlanFeatureList.vue';
import CtaBand from '@/components/site/CtaBand.vue';
import FaqList from '@/components/site/FaqList.vue';
import SectionHeading from '@/components/site/SectionHeading.vue';
import SiteHead from '@/components/site/SiteHead.vue';
import { localDigits } from '@/i18n';
import pricingRoutes from '@/routes/pricing';
import type { BillingCycle, PlanCard } from '@/types/dokan';
import type { FaqGroup, SiteShared } from '@/types/site';

/** Public pricing page (§10.1): monthly / 6-month / yearly toggle, saving badges from the database. */
const props = defineProps<{
    plans: PlanCard[];
    defaultDiscount: number;
    trialDays: number;
    referralCode: string | null;
    content: { faq: FaqGroup } | null;
    site: SiteShared;
}>();
const { t } = useI18n();
const cycle = ref<BillingCycle>('monthly');

// Each badge shows the biggest saving any plan offers (usually the default discount).
const savings = computed(() => ({
    six_months: Math.max(
        0,
        ...props.plans.map((p) => p.six_months_savings_percent),
    ),
    yearly: Math.max(0, ...props.plans.map((p) => p.savings_percent)),
}));
</script>

<template>
    <SiteHead />
    <section
        class="relative overflow-hidden bg-gradient-to-b from-teal-50/80 via-white to-white"
    >
        <div
            class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_1px_1px,rgb(15_118_110/0.08)_1px,transparent_0)] [mask-image:linear-gradient(to_bottom,black,transparent)] [background-size:24px_24px]"
            aria-hidden="true"
        />
        <div class="relative mx-auto max-w-6xl space-y-10 px-4 pt-14 pb-16">
            <div class="mx-auto max-w-2xl space-y-4 text-center">
                <h1
                    class="text-4xl font-bold tracking-tight text-slate-900 sm:text-5xl"
                >
                    {{ t('plans.title') }}
                </h1>
                <p class="text-lg text-slate-600">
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

            <div class="grid items-start gap-6 md:grid-cols-3">
                <section
                    v-for="plan in plans"
                    :key="plan.id"
                    class="relative flex flex-col gap-5 rounded-3xl border bg-white p-7"
                    :class="
                        plan.is_popular
                            ? 'border-teal-500 shadow-2xl ring-1 shadow-teal-900/10 ring-teal-500 md:-mt-3'
                            : 'border-slate-200 shadow-sm'
                    "
                    :data-test="'plan-' + plan.slug"
                >
                    <span
                        v-if="plan.is_popular"
                        class="absolute -top-3 left-1/2 -translate-x-1/2 rounded-full bg-teal-600 px-3 py-1 text-xs font-semibold text-white"
                        >{{ t('plans.popular') }}</span
                    >
                    <div>
                        <h2 class="text-xl font-bold text-slate-900">
                            {{ plan.name }}
                        </h2>
                        <p
                            v-if="plan.description"
                            class="text-sm text-slate-500"
                        >
                            {{ plan.description }}
                        </p>
                    </div>

                    <div data-test="plan-price">
                        <template v-if="cycle === 'monthly'">
                            <span
                                class="text-4xl font-bold tracking-tight text-slate-900"
                                >{{ plan.monthly_display }}</span
                            >
                            <span class="text-slate-500">{{
                                t('plans.per_month')
                            }}</span>
                        </template>
                        <template v-else-if="cycle === 'six_months'">
                            <span
                                class="text-4xl font-bold tracking-tight text-slate-900"
                                >{{ plan.six_months_display }}</span
                            >
                            <span class="text-slate-500">{{
                                t('plans.per_six_months')
                            }}</span>
                            <p
                                v-if="plan.monthly > 0"
                                class="text-sm text-teal-800"
                            >
                                {{
                                    t('plans.six_months_per_month', {
                                        amount: plan.six_months_per_month_display,
                                    })
                                }}
                            </p>
                        </template>
                        <template v-else>
                            <span
                                class="text-4xl font-bold tracking-tight text-slate-900"
                                >{{ plan.yearly_display }}</span
                            >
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
                        class="rounded-xl py-3 text-center font-semibold transition"
                        :class="
                            plan.is_popular
                                ? 'bg-teal-600 text-white shadow-lg shadow-teal-600/25 hover:bg-teal-700'
                                : 'bg-slate-900 text-white hover:bg-slate-800'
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
        </div>
    </section>

    <section
        v-if="content?.faq"
        class="border-t border-slate-100 bg-slate-50/70 py-16 sm:py-20"
    >
        <div class="mx-auto max-w-3xl px-4">
            <SectionHeading :title="content.faq.title" />
            <FaqList :items="content.faq.items" class="mt-10" />
        </div>
    </section>

    <CtaBand :cta="site.cta" />
</template>
