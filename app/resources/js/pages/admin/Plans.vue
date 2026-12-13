<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AuditList from '@/components/admin/AuditList.vue';
import { localDigits } from '@/i18n';
import { postJson } from '@/lib/chunkedUpload';
import admin from '@/routes/admin';
import type { AuditEntry } from '@/types/dokan';

/**
 * Plan management (§11.2): create, edit, reorder, archive. Prices in taka here; the server
 * stores paisa. Yearly price preview comes from PlanPricing on the server, never from JS.
 */
type AdminPlan = {
    id: number;
    slug: string;
    name: { bn: string; en: string };
    description: { bn?: string; en?: string } | null;
    trial_days: number;
    sort_order: number;
    is_popular: boolean;
    is_visible: boolean;
    is_active: boolean;
    yearly_discount_percent: number | null;
    monthly_price: number;
    yearly_price_override: number | null;
    yearly_display: string;
    six_month_discount_percent: number | null;
    six_month_price_override: number | null;
    six_month_display: string;
    features: Record<string, string>;
    shops: number;
};

const props = defineProps<{ plans: AdminPlan[]; audit: AuditEntry[] }>();
const { t } = useI18n();

const FEATURES = [
    'photo_tool',
    'nid_tool',
    'manual_services',
    'online_payment',
    'counter_display',
    'branding',
    'counter_folder',
    'credit_ledger',
    'saved_photos',
    'directory',
    'featured',
    'branches',
];
const LIMITS = [
    'orders_per_month',
    'devices',
    'staff',
    'file_size_mb',
    'sms_per_month',
];

const editing = ref<AdminPlan | null>(null);
const open = ref(false);

function blank() {
    return {
        slug: '',
        name: { bn: '', en: '' },
        description: { bn: '', en: '' },
        monthly_price: 0 as number | string,
        yearly_discount_percent: '' as number | string | null,
        yearly_price_override: '' as number | string | null,
        six_month_discount_percent: '' as number | string | null,
        six_month_price_override: '' as number | string | null,
        trial_days: 14,
        is_popular: false,
        is_visible: true,
        is_active: true,
        features: {
            ...Object.fromEntries(FEATURES.map((f) => [f, false])),
            ...Object.fromEntries(LIMITS.map((l) => [l, 0])),
            reports: '' as string,
        } as Record<string, boolean | number | string>,
    };
}

const form = useForm(blank());

function edit(plan: AdminPlan | null) {
    editing.value = plan;
    const data = blank();

    if (plan) {
        Object.assign(data, {
            slug: plan.slug,
            name: { ...plan.name },
            description: {
                bn: plan.description?.bn ?? '',
                en: plan.description?.en ?? '',
            },
            monthly_price: plan.monthly_price,
            yearly_discount_percent: plan.yearly_discount_percent ?? '',
            yearly_price_override: plan.yearly_price_override ?? '',
            six_month_discount_percent: plan.six_month_discount_percent ?? '',
            six_month_price_override: plan.six_month_price_override ?? '',
            trial_days: plan.trial_days,
            is_popular: plan.is_popular,
            is_visible: plan.is_visible,
            is_active: plan.is_active,
        });
        FEATURES.forEach(
            (f) => (data.features[f] = plan.features[f] === 'true'),
        );
        LIMITS.forEach(
            (l) => (data.features[l] = Number(plan.features[l] ?? 0)),
        );
        data.features.reports = plan.features.reports ?? '';
    }

    form.defaults(data);
    form.reset();
    form.clearErrors();
    open.value = true;
}

function submit() {
    const opts = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    };
    form.transform((d) => ({
        ...d,
        yearly_discount_percent:
            d.yearly_discount_percent === '' ? null : d.yearly_discount_percent,
        yearly_price_override:
            d.yearly_price_override === '' ? null : d.yearly_price_override,
        six_month_discount_percent:
            d.six_month_discount_percent === ''
                ? null
                : d.six_month_discount_percent,
        six_month_price_override:
            d.six_month_price_override === ''
                ? null
                : d.six_month_price_override,
        features: { ...d.features, reports: d.features.reports || null },
    }));

    if (editing.value) {
        form.put(admin.plans.update(editing.value.id).url, opts);
    } else {
        form.post(admin.plans.store().url, opts);
    }
}

// Live preview of the 6-month and yearly prices, computed by PlanPricing on the server.
const preview = ref<{
    yearly: string;
    per_month: string;
    savings_percent: number;
    six_month: string;
    six_month_per_month: string;
    six_month_savings_percent: number;
} | null>(null);
const blankToNull = (v: number | string | null) => (v === '' ? null : v);
let timer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => [
        form.monthly_price,
        form.yearly_discount_percent,
        form.yearly_price_override,
        form.six_month_discount_percent,
        form.six_month_price_override,
    ],
    () => {
        clearTimeout(timer);
        timer = setTimeout(async () => {
            try {
                preview.value = await postJson(admin.plans.preview().url, {
                    monthly_price: form.monthly_price || 0,
                    yearly_discount_percent:
                        form.yearly_discount_percent === ''
                            ? null
                            : form.yearly_discount_percent,
                    yearly_price_override:
                        form.yearly_price_override === ''
                            ? null
                            : form.yearly_price_override,
                    six_month_discount_percent: blankToNull(
                        form.six_month_discount_percent,
                    ),
                    six_month_price_override: blankToNull(
                        form.six_month_price_override,
                    ),
                });
            } catch {
                preview.value = null;
            }
        }, 300);
    },
);

function move(index: number, delta: number) {
    const ids = props.plans.map((p) => p.id);
    const [id] = ids.splice(index, 1);
    ids.splice(index + delta, 0, id);
    router.post(admin.plans.reorder().url, { ids }, { preserveScroll: true });
}

function archive(plan: AdminPlan) {
    if (confirm(t('admin.plans.archive_confirm'))) {
        router.post(
            admin.plans.archive(plan.id).url,
            {},
            { preserveScroll: true },
        );
    }
}
</script>

<template>
    <Head :title="t('admin.nav.plans')" />
    <div class="space-y-4 p-4">
        <div class="flex items-center justify-between">
            <h1 class="text-xl font-semibold">{{ t('admin.nav.plans') }}</h1>
            <button
                type="button"
                class="rounded bg-teal-700 px-3 py-2 text-sm text-white"
                data-test="new-plan"
                @click="edit(null)"
            >
                + {{ t('admin.plans.new') }}
            </button>
        </div>

        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <tbody>
                    <tr
                        v-for="(plan, i) in plans"
                        :key="plan.id"
                        class="border-t first:border-t-0"
                        :class="plan.is_active ? '' : 'opacity-50'"
                        :data-test="'admin-plan-' + plan.slug"
                    >
                        <td class="p-2">
                            <span class="font-semibold">{{
                                plan.name.bn
                            }}</span>
                            <span class="text-slate-500">
                                / {{ plan.name.en }}</span
                            >
                            <span
                                class="block font-mono text-xs text-slate-500"
                                >{{ plan.slug }}</span
                            >
                        </td>
                        <td class="p-2 whitespace-nowrap">
                            ৳{{ localDigits(plan.monthly_price)
                            }}{{ t('plans.per_month') }}
                            <span class="block text-xs text-slate-500"
                                >{{ plan.six_month_display
                                }}{{ t('plans.per_six_months') }}</span
                            >
                            <span class="block text-xs text-slate-500"
                                >{{ plan.yearly_display
                                }}{{ t('plans.per_year') }}</span
                            >
                        </td>
                        <td class="p-2 text-xs">
                            <span
                                v-if="plan.is_popular"
                                class="mr-1 rounded bg-teal-100 px-1.5 text-teal-900"
                                >{{ t('admin.plans.popular') }}</span
                            >
                            <span
                                v-if="!plan.is_visible"
                                class="mr-1 rounded bg-slate-200 px-1.5"
                                >✕ {{ t('admin.plans.visible') }}</span
                            >
                            {{
                                t('admin.plans.shops', {
                                    n: localDigits(plan.shops),
                                })
                            }}
                        </td>
                        <td class="p-2 text-right whitespace-nowrap">
                            <button
                                type="button"
                                class="px-1"
                                :disabled="i === 0"
                                :title="t('admin.plans.up')"
                                @click="move(i, -1)"
                            >
                                ↑
                            </button>
                            <button
                                type="button"
                                class="px-1"
                                :disabled="i === plans.length - 1"
                                :title="t('admin.plans.down')"
                                @click="move(i, 1)"
                            >
                                ↓
                            </button>
                            <button
                                type="button"
                                class="ml-2 text-teal-800 underline"
                                @click="edit(plan)"
                            >
                                {{ t('common.edit') }}
                            </button>
                            <button
                                v-if="plan.is_active"
                                type="button"
                                class="ml-2 text-red-700 underline"
                                @click="archive(plan)"
                            >
                                {{ t('admin.plans.archive') }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <form
            v-if="open"
            class="space-y-4 rounded-xl border p-4"
            data-test="plan-form"
            @submit.prevent="submit"
        >
            <div class="grid items-start gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <label class="text-sm"
                    >{{ t('admin.plans.slug') }}
                    <input
                        v-model="form.slug"
                        required
                        class="h-9 w-full rounded-md border px-3 font-mono text-sm"
                    />
                    <span class="text-xs text-red-700">{{
                        form.errors.slug
                    }}</span>
                </label>
                <label class="text-sm"
                    >{{ t('admin.plans.name_bn') }}
                    <input
                        v-model="form.name.bn"
                        required
                        class="h-9 w-full rounded-md border px-3 text-sm"
                    />
                </label>
                <label class="text-sm"
                    >{{ t('admin.plans.name_en') }}
                    <input
                        v-model="form.name.en"
                        required
                        class="h-9 w-full rounded-md border px-3 text-sm"
                    />
                </label>
                <label class="text-sm sm:col-span-2 lg:col-span-3"
                    >{{ t('admin.plans.desc_bn') }}
                    <input
                        v-model="form.description.bn"
                        class="h-9 w-full rounded-md border px-3 text-sm"
                    />
                </label>
                <label class="text-sm sm:col-span-2 lg:col-span-3"
                    >{{ t('admin.plans.desc_en') }}
                    <input
                        v-model="form.description.en"
                        class="h-9 w-full rounded-md border px-3 text-sm"
                    />
                </label>
                <label class="text-sm"
                    >{{ t('admin.plans.monthly') }}
                    <input
                        v-model="form.monthly_price"
                        type="number"
                        min="0"
                        step="1"
                        required
                        class="h-9 w-full rounded-md border px-3 text-sm"
                        data-test="plan-monthly"
                    />
                    <span class="text-xs text-red-700">{{
                        form.errors.monthly_price
                    }}</span>
                </label>
                <label class="text-sm"
                    >{{ t('admin.plans.discount') }}
                    <input
                        v-model="form.yearly_discount_percent"
                        type="number"
                        min="0"
                        max="90"
                        step="0.5"
                        class="h-9 w-full rounded-md border px-3 text-sm"
                    />
                </label>
                <label class="text-sm"
                    >{{ t('admin.plans.override') }}
                    <input
                        v-model="form.yearly_price_override"
                        type="number"
                        min="0"
                        class="h-9 w-full rounded-md border px-3 text-sm"
                    />
                </label>
                <div class="hidden lg:block" />
                <label class="text-sm"
                    >{{ t('admin.plans.six_discount') }}
                    <input
                        v-model="form.six_month_discount_percent"
                        type="number"
                        min="0"
                        max="90"
                        step="0.5"
                        class="h-9 w-full rounded-md border px-3 text-sm"
                        data-test="plan-six-discount"
                    />
                    <span class="text-xs text-red-700">{{
                        form.errors.six_month_discount_percent
                    }}</span>
                </label>
                <label class="text-sm"
                    >{{ t('admin.plans.six_override') }}
                    <input
                        v-model="form.six_month_price_override"
                        type="number"
                        min="0"
                        class="h-9 w-full rounded-md border px-3 text-sm"
                        data-test="plan-six-override"
                    />
                </label>
            </div>

            <p
                v-if="preview"
                class="rounded bg-teal-50 p-2 text-sm text-teal-900"
                data-test="plan-preview"
            >
                {{
                    t('admin.plans.six_preview', {
                        price: preview.six_month,
                        per_month: preview.six_month_per_month,
                        n: localDigits(preview.six_month_savings_percent),
                    })
                }}
                <br />
                {{
                    t('admin.plans.preview', {
                        yearly: preview.yearly,
                        per_month: preview.per_month,
                        n: localDigits(preview.savings_percent),
                    })
                }}
            </p>

            <div class="flex flex-wrap gap-4 text-sm">
                <label class="flex items-center gap-2"
                    >{{ t('admin.plans.trial_days') }}
                    <input
                        v-model="form.trial_days"
                        type="number"
                        min="0"
                        max="90"
                        class="h-8 w-20 rounded-md border px-2 text-sm"
                    />
                </label>
                <label class="flex items-center gap-2"
                    ><input v-model="form.is_popular" type="checkbox" />
                    {{ t('admin.plans.popular') }}</label
                >
                <label class="flex items-center gap-2"
                    ><input v-model="form.is_visible" type="checkbox" />
                    {{ t('admin.plans.visible') }}</label
                >
                <label class="flex items-center gap-2"
                    ><input v-model="form.is_active" type="checkbox" />
                    {{ t('admin.plans.active') }}</label
                >
            </div>

            <fieldset class="space-y-2">
                <legend class="text-sm font-semibold">
                    {{ t('admin.plans.limits') }}
                </legend>
                <div class="grid items-start gap-3 sm:grid-cols-4">
                    <label v-for="l in LIMITS" :key="l" class="text-sm">
                        {{ t(`admin.plans.limit_names.${l}`) }}
                        <input
                            v-model.number="form.features[l]"
                            type="number"
                            min="-1"
                            required
                            class="h-9 w-full rounded-md border px-3 text-sm"
                        />
                    </label>
                </div>
            </fieldset>

            <fieldset class="space-y-2">
                <legend class="text-sm font-semibold">
                    {{ t('admin.plans.features') }}
                </legend>
                <div class="grid gap-2 text-sm sm:grid-cols-3">
                    <label
                        v-for="f in FEATURES"
                        :key="f"
                        class="flex items-center gap-2"
                    >
                        <input v-model="form.features[f]" type="checkbox" />
                        {{ t(`plans.features.${f}`) }}
                    </label>
                    <label class="flex items-center gap-2">
                        {{ t('admin.plans.reports') }}
                        <select
                            v-model="form.features.reports"
                            class="h-8 rounded-md border px-2 text-sm"
                        >
                            <option value="">
                                {{ t('admin.plans.reports_none') }}
                            </option>
                            <option value="basic">
                                {{ t('admin.plans.reports_basic') }}
                            </option>
                            <option value="full">
                                {{ t('admin.plans.reports_full') }}
                            </option>
                        </select>
                    </label>
                </div>
            </fieldset>

            <div class="flex gap-2">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded bg-teal-700 px-4 py-2 text-white"
                    data-test="plan-save"
                >
                    {{ t('common.save') }}
                </button>
                <button
                    type="button"
                    class="rounded border px-4 py-2"
                    @click="open = false"
                >
                    {{ t('common.cancel') }}
                </button>
            </div>
        </form>

        <section class="space-y-2">
            <h2 class="font-semibold">{{ t('admin.plans.history') }}</h2>
            <AuditList :entries="audit" />
        </section>
    </div>
</template>
