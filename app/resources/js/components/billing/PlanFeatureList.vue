<script setup lang="ts">
import { Check, X } from '@lucide/vue';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { localDigits } from '@/i18n';
import type { PlanCard } from '@/types/dokan';

/** Limits then features of a plan, as on the pricing page (§10.1). */
const props = defineProps<{ plan: PlanCard }>();
const { t } = useI18n();
const page = usePage();
// SMS appears only once the platform's SMS gateway is switched on.
const smsOn = computed(
    () => (page.props.channels as { sms?: boolean } | undefined)?.sms === true,
);

const limitKeys = [
    'orders_per_month',
    'devices',
    'staff',
    'file_size_mb',
    'sms_per_month',
];
const featureKeys = [
    'photo_tool',
    'nid_tool',
    'manual_services',
    'credit_ledger',
    'saved_photos',
    'branding',
    'online_payment',
    'counter_display',
    'counter_folder',
    'directory',
    'featured',
    'branches',
];

// What the plan has comes first, what it lacks after that; each part keeps the order above.
const features = computed(() => {
    const has = (k: string) => Boolean(props.plan.features[k]);

    return [
        ...featureKeys.filter(has),
        ...(has('reports') ? ['reports'] : []),
        ...featureKeys.filter((k) => !has(k)),
    ];
});

const limits = computed(() =>
    limitKeys
        .filter((k) => props.plan.limits[k] !== null)
        .filter((k) => k !== 'sms_per_month' || smsOn.value)
        .map((k) => {
            const n = props.plan.limits[k] as number;

            return n < 0
                ? t(`plans.unlimited_limits.${k}`)
                : t(`plans.limits.${k}`, { n: localDigits(n) });
        }),
);
</script>

<template>
    <ul class="space-y-1.5 text-sm">
        <li v-for="l in limits" :key="l" class="flex gap-2 font-medium">
            <Check class="mt-0.5 size-4 shrink-0 text-teal-700" />{{ l }}
        </li>
        <li
            v-for="f in features"
            :key="f"
            class="flex gap-2"
            :class="plan.features[f] ? '' : 'text-slate-400 line-through'"
        >
            <Check
                v-if="plan.features[f]"
                class="mt-0.5 size-4 shrink-0 text-teal-700"
            />
            <X v-else class="mt-0.5 size-4 shrink-0" />
            {{ t(`plans.features.${f}`) }}
        </li>
    </ul>
</template>
