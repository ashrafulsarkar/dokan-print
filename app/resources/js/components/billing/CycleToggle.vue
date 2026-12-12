<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { localDigits } from '@/i18n';

/** মাসিক / বাৎসরিক toggle with the saving badge (the percent comes from the database). */
defineProps<{ savings: number }>();
const cycle = defineModel<'monthly' | 'yearly'>({ required: true });
const { t } = useI18n();
</script>

<template>
    <div
        class="inline-flex items-center gap-1 rounded-full border bg-white p-1 text-sm dark:bg-slate-900"
        role="radiogroup"
    >
        <button
            v-for="c in ['monthly', 'yearly'] as const"
            :key="c"
            type="button"
            role="radio"
            :aria-checked="cycle === c"
            :data-test="'cycle-' + c"
            class="rounded-full px-4 py-1.5"
            :class="cycle === c ? 'bg-teal-700 text-white' : ''"
            @click="cycle = c"
        >
            {{ t(`plans.${c}`) }}
            <span
                v-if="c === 'yearly' && savings > 0"
                class="ml-1 rounded-full bg-amber-300 px-2 py-0.5 text-xs font-semibold text-amber-950"
                data-test="savings-badge"
                >{{ t('plans.save_badge', { n: localDigits(savings) }) }}</span
            >
        </button>
    </div>
</template>
