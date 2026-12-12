<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { localDigits } from '@/i18n';
import type { BillingCycle } from '@/types/dokan';

/** মাসিক / ৬ মাস / বাৎসরিক toggle with saving badges (the percents come from the database). */
defineProps<{ savings: Partial<Record<BillingCycle, number>> }>();
const cycle = defineModel<BillingCycle>({ required: true });
const { t } = useI18n();
const cycles: BillingCycle[] = ['monthly', 'six_months', 'yearly'];
</script>

<template>
    <div
        class="inline-flex flex-wrap items-center justify-center gap-1 rounded-3xl border bg-white p-1 text-sm sm:rounded-full dark:bg-slate-900"
        role="radiogroup"
    >
        <button
            v-for="c in cycles"
            :key="c"
            type="button"
            role="radio"
            :aria-checked="cycle === c"
            :data-test="'cycle-' + c"
            class="rounded-full px-3 py-1.5 sm:px-4"
            :class="cycle === c ? 'bg-teal-700 text-white' : ''"
            @click="cycle = c"
        >
            {{ t(`plans.${c}`) }}
            <span
                v-if="(savings[c] ?? 0) > 0"
                class="ml-1 rounded-full bg-amber-300 px-2 py-0.5 text-xs font-semibold text-amber-950"
                :data-test="
                    c === 'yearly' ? 'savings-badge' : 'savings-badge-' + c
                "
                >{{
                    t('plans.save_badge', { n: localDigits(savings[c] ?? 0) })
                }}</span
            >
        </button>
    </div>
</template>
