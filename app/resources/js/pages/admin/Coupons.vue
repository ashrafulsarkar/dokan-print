<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { localDigits } from '@/i18n';
import admin from '@/routes/admin';

/** Coupons (§11.3): percent or fixed, per plan / cycle, use limit, expiry, first payment only. */
type CouponRow = {
    id: number;
    code: string;
    type: 'percent' | 'fixed';
    value: number;
    plan_ids: number[] | null;
    billing_cycles: string[] | null;
    max_uses: number | null;
    used_count: number;
    first_payment_only: boolean;
    is_active: boolean;
    expires_at: string | null;
};

const props = defineProps<{
    coupons: CouponRow[];
    plans: { id: number; slug: string; name: { bn: string; en: string } }[];
}>();
const { t, locale } = useI18n();
const editing = ref<CouponRow | null>(null);
const open = ref(false);

const blank = () => ({
    code: '',
    type: 'percent' as 'percent' | 'fixed',
    value: 10 as number | string,
    plan_ids: [] as number[],
    billing_cycles: [] as string[],
    max_uses: '' as number | string,
    first_payment_only: false,
    is_active: true,
    expires_at: '' as string,
});
const form = useForm(blank());

function edit(c: CouponRow | null) {
    editing.value = c;
    form.defaults(
        c
            ? {
                  code: c.code,
                  type: c.type,
                  value: c.value,
                  plan_ids: c.plan_ids ?? [],
                  billing_cycles: c.billing_cycles ?? [],
                  max_uses: c.max_uses ?? '',
                  first_payment_only: c.first_payment_only,
                  is_active: c.is_active,
                  expires_at: c.expires_at ?? '',
              }
            : blank(),
    );
    form.reset();
    form.clearErrors();
    open.value = true;
}

function submit() {
    form.transform((d) => ({
        ...d,
        max_uses: d.max_uses === '' ? null : d.max_uses,
        expires_at: d.expires_at || null,
    }));
    const opts = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    };

    if (editing.value) {
        form.put(admin.coupons.update(editing.value.id).url, opts);
    } else {
        form.post(admin.coupons.store().url, opts);
    }
}

function remove(c: CouponRow) {
    if (confirm(t('admin.coupons.delete_confirm'))) {
        router.delete(admin.coupons.destroy(c.id).url, {
            preserveScroll: true,
        });
    }
}

function planName(id: number) {
    const p = props.plans.find((x) => x.id === id);

    return p ? (p.name[locale.value as 'bn' | 'en'] ?? p.slug) : id;
}
</script>

<template>
    <Head :title="t('admin.nav.coupons')" />
    <div class="space-y-4 p-4">
        <div class="flex items-center justify-between">
            <h1 class="text-xl font-semibold">{{ t('admin.nav.coupons') }}</h1>
            <button
                type="button"
                class="rounded bg-teal-700 px-3 py-2 text-sm text-white"
                @click="edit(null)"
            >
                + {{ t('admin.coupons.new') }}
            </button>
        </div>

        <form
            v-if="open"
            class="grid items-start gap-3 rounded-xl border p-4 text-sm sm:grid-cols-2"
            @submit.prevent="submit"
        >
            <label
                >{{ t('admin.coupons.code') }}
                <input
                    v-model="form.code"
                    required
                    class="h-9 w-full rounded-md border px-3 font-mono text-sm uppercase"
                    data-test="coupon-code"
                />
                <span class="text-xs text-red-700">{{ form.errors.code }}</span>
            </label>
            <div class="flex gap-2">
                <label class="flex-1"
                    >{{ t('admin.coupons.type') }}
                    <select
                        v-model="form.type"
                        class="h-9 w-full rounded-md border px-3 text-sm"
                    >
                        <option value="percent">
                            {{ t('admin.coupons.percent') }}
                        </option>
                        <option value="fixed">
                            {{ t('admin.coupons.fixed') }}
                        </option>
                    </select>
                </label>
                <label class="flex-1"
                    >{{ t('admin.coupons.value') }}
                    <input
                        v-model="form.value"
                        type="number"
                        min="1"
                        required
                        class="h-9 w-full rounded-md border px-3 text-sm"
                    />
                    <span class="text-xs text-red-700">{{
                        form.errors.value
                    }}</span>
                </label>
            </div>
            <fieldset>
                <legend>{{ t('admin.coupons.plans') }}</legend>
                <label
                    v-for="p in plans"
                    :key="p.id"
                    class="mr-3 inline-flex items-center gap-1"
                >
                    <input
                        v-model="form.plan_ids"
                        type="checkbox"
                        :value="p.id"
                    />
                    {{ planName(p.id) }}
                </label>
            </fieldset>
            <fieldset>
                <legend>{{ t('admin.coupons.cycles') }}</legend>
                <label
                    v-for="c in ['monthly', 'six_months', 'yearly']"
                    :key="c"
                    class="mr-3 inline-flex items-center gap-1"
                >
                    <input
                        v-model="form.billing_cycles"
                        type="checkbox"
                        :value="c"
                    />
                    {{ t(`plans.${c}`) }}
                </label>
            </fieldset>
            <label
                >{{ t('admin.coupons.max_uses') }}
                <input
                    v-model="form.max_uses"
                    type="number"
                    min="1"
                    class="h-9 w-full rounded-md border px-3 text-sm"
                />
            </label>
            <label
                >{{ t('admin.coupons.expires') }}
                <input
                    v-model="form.expires_at"
                    type="date"
                    class="h-9 w-full rounded-md border px-3 text-sm"
                />
            </label>
            <label class="flex items-center gap-2"
                ><input v-model="form.first_payment_only" type="checkbox" />
                {{ t('admin.coupons.first_only') }}</label
            >
            <label class="flex items-center gap-2"
                ><input v-model="form.is_active" type="checkbox" />
                {{ t('admin.plans.active') }}</label
            >
            <div class="flex gap-2 sm:col-span-2">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded bg-teal-700 px-4 py-2 text-white"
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

        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <tbody>
                    <tr
                        v-for="c in coupons"
                        :key="c.id"
                        class="border-t first:border-t-0"
                        :class="c.is_active ? '' : 'opacity-50'"
                    >
                        <td class="p-2 font-mono font-semibold">
                            {{ c.code }}
                        </td>
                        <td class="p-2">
                            {{
                                c.type === 'percent'
                                    ? localDigits(c.value) + '%'
                                    : '৳' + localDigits(c.value)
                            }}
                        </td>
                        <td class="p-2 text-xs text-slate-600">
                            {{ (c.plan_ids ?? []).map(planName).join(', ') }}
                            {{
                                (c.billing_cycles ?? [])
                                    .map((x) => t(`plans.${x}`))
                                    .join(', ')
                            }}
                            <span v-if="c.first_payment_only" class="block">{{
                                t('admin.coupons.first_only')
                            }}</span>
                        </td>
                        <td class="p-2 text-xs">
                            {{
                                t('admin.coupons.used', {
                                    n: localDigits(c.used_count),
                                })
                            }}<template v-if="c.max_uses">
                                / {{ localDigits(c.max_uses) }}</template
                            >
                            <span v-if="c.expires_at" class="block"
                                >{{ t('admin.coupons.expires') }}:
                                {{ c.expires_at }}</span
                            >
                            <span
                                v-if="!c.is_active"
                                class="block text-red-700"
                                >{{ t('admin.coupons.inactive') }}</span
                            >
                        </td>
                        <td class="p-2 text-right whitespace-nowrap">
                            <button
                                type="button"
                                class="text-teal-800 underline"
                                @click="edit(c)"
                            >
                                {{ t('common.edit') }}
                            </button>
                            <button
                                type="button"
                                class="ml-2 text-red-700 underline"
                                @click="remove(c)"
                            >
                                {{ t('common.delete') }}
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!coupons.length">
                        <td class="p-6 text-center text-slate-400">—</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
