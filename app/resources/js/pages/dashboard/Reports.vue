<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { localDigits } from '@/i18n';
import { billing } from '@/routes';
import dashboard from '@/routes/dashboard';

/** রিপোর্ট (§8.8): totals for a period; full plans add services, hours and CSV. */
type Period = 'today' | 'week' | 'month' | 'custom';
type Service = {
    key: string;
    name: string | null;
    income_display: string;
    count: number;
    share: number;
};

const props = defineProps<{
    full: boolean;
    period: Period;
    from: string;
    to: string;
    summary: {
        orders: number;
        income: string;
        paid: string;
        credit: string;
        unpaid: string;
        bw_pages: number;
        color_pages: number;
        photo_sheets: number;
        credit_due: string;
        credit_collected: string;
    };
    services: Service[] | null;
    hours: number[] | null;
}>();

const { t, locale } = useI18n();
const from = ref(props.from);
const to = ref(props.to);
const periods = computed<Period[]>(() =>
    props.full
        ? ['today', 'week', 'month', 'custom']
        : ['today', 'week', 'month'],
);

function show(period: Period) {
    const query: Record<string, string> = { period };

    if (period === 'custom') {
        query.from = from.value;
        query.to = to.value;
    }

    router.get(dashboard.reports().url, query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const csvUrl = computed(
    () =>
        dashboard.reports.csv({
            query: { period: props.period, from: props.from, to: props.to },
        }).url,
);

const cards = computed(() => [
    {
        label: t('reports.orders'),
        value: localDigits(props.summary.orders),
        strong: true,
    },
    { label: t('reports.income'), value: props.summary.income, strong: true },
    { label: t('reports.paid'), value: props.summary.paid },
    { label: t('reports.credit'), value: props.summary.credit },
    { label: t('reports.unpaid'), value: props.summary.unpaid },
    {
        label: t('reports.bw_pages'),
        value: localDigits(props.summary.bw_pages),
    },
    {
        label: t('reports.color_pages'),
        value: localDigits(props.summary.color_pages),
    },
    {
        label: t('reports.photo_sheets'),
        value: localDigits(props.summary.photo_sheets),
    },
    { label: t('reports.credit_due'), value: props.summary.credit_due },
    {
        label: t('reports.credit_collected'),
        value: props.summary.credit_collected,
    },
]);

const maxHour = computed(() => Math.max(1, ...(props.hours ?? [0])));
/** Shop hours are mostly daytime: show 6am–midnight unless orders came outside it. */
const hourRange = computed(() => {
    const h = props.hours ?? [];
    const used = h.map((n, i) => (n > 0 ? i : -1)).filter((i) => i >= 0);
    const start = Math.min(6, ...used);
    const end = Math.max(23, ...used);

    return Array.from({ length: end - start + 1 }, (_, i) => start + i);
});

/** "সকাল ৯টা" / "9am": how people at the counter say the time. */
function hourLabel(h: number): string {
    const twelve = h % 12 === 0 ? 12 : h % 12;

    if (locale.value !== 'bn') {
        return `${twelve}${h < 12 ? 'am' : 'pm'}`;
    }

    const part =
        h < 4
            ? 'রাত'
            : h < 12
              ? 'সকাল'
              : h < 15
                ? 'দুপুর'
                : h < 17
                  ? 'বিকাল'
                  : h < 19
                    ? 'সন্ধ্যা'
                    : 'রাত';

    return `${part} ${localDigits(twelve)}টা`;
}

const peak = computed(() => {
    const h = props.hours ?? [];
    const top = Math.max(0, ...h);

    return top > 0 ? { hour: h.indexOf(top), count: top } : null;
});
/** Gridlines at 0, half and the top; the top is even so the half is a whole number. */
const scaleTop = computed(() => {
    const m = maxHour.value;

    return Math.max(2, Math.ceil(m / 2) * 2);
});

function barHeight(h: number): string {
    return `${((props.hours?.[h] ?? 0) / scaleTop.value) * 100}%`;
}
</script>

<template>
    <Head :title="t('reports.title')" />
    <div class="space-y-4 p-4">
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="mr-2 text-xl font-semibold">{{ t('reports.title') }}</h1>
            <button
                v-for="p in periods"
                :key="p"
                type="button"
                :data-test="`period-${p}`"
                class="rounded-full border px-3 py-1 text-sm"
                :class="
                    period === p
                        ? 'border-teal-700 bg-teal-700 text-white'
                        : 'hover:bg-slate-50 dark:hover:bg-slate-800'
                "
                @click="p === 'custom' ? show('custom') : show(p)"
            >
                {{ t(`reports.periods.${p}`) }}
            </button>
            <a
                v-if="full"
                :href="csvUrl"
                data-test="reports-csv"
                class="ml-auto inline-flex items-center gap-1 rounded-md border px-3 py-1.5 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"
            >
                <Download class="size-4" /> {{ t('reports.csv') }}
            </a>
        </div>

        <form
            v-if="full && period === 'custom'"
            class="flex flex-wrap items-end gap-2 text-sm"
            @submit.prevent="show('custom')"
        >
            <label class="grid gap-1">
                <span class="text-muted-foreground">{{
                    t('reports.from')
                }}</span>
                <input
                    v-model="from"
                    type="date"
                    class="h-9 rounded-md border px-3"
                />
            </label>
            <label class="grid gap-1">
                <span class="text-muted-foreground">{{ t('reports.to') }}</span>
                <input
                    v-model="to"
                    type="date"
                    class="h-9 rounded-md border px-3"
                />
            </label>
            <button
                type="submit"
                class="h-9 rounded-md bg-teal-700 px-4 text-white"
            >
                {{ t('reports.show') }}
            </button>
        </form>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            <div
                v-for="c in cards"
                :key="c.label"
                class="rounded-lg border p-3"
                :class="
                    c.strong
                        ? 'border-teal-200 bg-teal-50 dark:border-teal-900 dark:bg-teal-950'
                        : ''
                "
            >
                <div class="text-xs text-muted-foreground">{{ c.label }}</div>
                <div
                    class="mt-1 font-semibold"
                    :class="
                        c.strong
                            ? 'text-2xl text-teal-800 dark:text-teal-300'
                            : 'text-lg'
                    "
                >
                    {{ c.value }}
                </div>
            </div>
        </div>
        <p class="text-xs text-muted-foreground">{{ t('reports.excludes') }}</p>

        <div
            v-if="!full"
            class="flex flex-wrap items-center gap-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"
            data-test="reports-upgrade"
        >
            <span>{{ t('reports.upgrade') }}</span>
            <Link
                :href="billing()"
                class="rounded-md bg-amber-600 px-3 py-1 text-white"
            >
                {{ t('reports.upgrade_cta') }}
            </Link>
        </div>

        <div v-if="full" class="grid items-start gap-4 lg:grid-cols-2">
            <section class="rounded-lg border p-4">
                <h2 class="mb-3 font-semibold">
                    {{ t('reports.by_service') }}
                </h2>
                <p
                    v-if="!services?.length"
                    class="text-sm text-muted-foreground"
                >
                    {{ t('reports.no_data') }}
                </p>
                <ul v-else class="space-y-3" data-test="reports-services">
                    <li v-for="s in services" :key="s.key + (s.name ?? '')">
                        <div
                            class="flex items-baseline justify-between gap-2 text-sm"
                        >
                            <span>
                                {{ s.name ?? t(`reports.service.${s.key}`) }}
                                <span class="text-xs text-muted-foreground">
                                    ·
                                    {{
                                        t('reports.items', {
                                            count: localDigits(s.count),
                                        })
                                    }}
                                </span>
                            </span>
                            <span class="font-medium whitespace-nowrap">
                                {{ s.income_display }}
                                <span class="text-xs text-muted-foreground"
                                    >({{ localDigits(s.share) }}%)</span
                                >
                            </span>
                        </div>
                        <div
                            class="mt-1 h-2 rounded-full bg-slate-100 dark:bg-slate-800"
                        >
                            <div
                                class="h-2 rounded-full bg-teal-600"
                                :style="{ width: `${s.share}%` }"
                            />
                        </div>
                    </li>
                </ul>
            </section>

            <section class="rounded-lg border p-4">
                <h2 class="mb-3 font-semibold">{{ t('reports.by_hour') }}</h2>
                <p v-if="!summary.orders" class="text-sm text-muted-foreground">
                    {{ t('reports.no_data') }}
                </p>
                <template v-else>
                    <p
                        v-if="peak"
                        class="mb-3 text-sm text-muted-foreground"
                        data-test="reports-peak"
                    >
                        {{
                            t('reports.peak', {
                                hour: hourLabel(peak.hour),
                                count: localDigits(peak.count),
                            })
                        }}
                    </p>
                    <div class="flex gap-2" data-test="reports-hours">
                        <div
                            class="flex h-40 flex-col justify-between pb-px text-right text-[10px] leading-none text-muted-foreground"
                        >
                            <span>{{ localDigits(scaleTop) }}</span>
                            <span>{{ localDigits(scaleTop / 2) }}</span>
                            <span>{{ localDigits(0) }}</span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div
                                class="relative h-40 border-b border-slate-300 dark:border-slate-600"
                            >
                                <div
                                    class="pointer-events-none absolute inset-x-0 top-0 border-t border-dashed border-slate-200 dark:border-slate-700"
                                />
                                <div
                                    class="pointer-events-none absolute inset-x-0 top-1/2 border-t border-dashed border-slate-200 dark:border-slate-700"
                                />
                                <div class="absolute inset-0 flex gap-1">
                                    <div
                                        v-for="h in hourRange"
                                        :key="h"
                                        class="group relative h-full flex-1 rounded-t hover:bg-slate-50 dark:hover:bg-slate-800/50"
                                        :title="
                                            t('reports.hour_orders', {
                                                hour: hourLabel(h),
                                                count: localDigits(
                                                    hours?.[h] ?? 0,
                                                ),
                                            })
                                        "
                                    >
                                        <div
                                            v-if="hours?.[h]"
                                            class="absolute inset-x-0 bottom-0 rounded-t"
                                            :class="
                                                peak?.hour === h
                                                    ? 'bg-teal-700'
                                                    : 'bg-teal-500'
                                            "
                                            :style="{ height: barHeight(h) }"
                                        >
                                            <span
                                                class="absolute inset-x-0 -top-4 text-center text-[10px] font-medium text-slate-700 dark:text-slate-200"
                                            >
                                                {{ localDigits(hours[h]) }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="flex gap-1 pt-1">
                                <div
                                    v-for="h in hourRange"
                                    :key="h"
                                    class="relative h-4 flex-1"
                                >
                                    <span
                                        v-if="h % 3 === 0"
                                        class="absolute left-1/2 -translate-x-1/2 text-[10px] whitespace-nowrap text-muted-foreground"
                                    >
                                        {{ hourLabel(h) }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </section>
        </div>
    </div>
</template>
