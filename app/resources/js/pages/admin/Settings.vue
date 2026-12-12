<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import admin from '@/routes/admin';

/** System settings (§11.6): pricing defaults, trial and grace, payment numbers, referrals. */
const props = defineProps<{
    settings: Record<string, string | number | boolean | null>;
}>();
const { t } = useI18n();
const form = useForm({ ...props.settings });

const groups: { title: string; fields: { key: string; type: string }[] }[] = [
    {
        title: 'pricing',
        fields: [
            { key: 'default_yearly_discount_percent', type: 'number' },
            { key: 'default_six_month_discount_percent', type: 'number' },
            { key: 'price_rounding', type: 'rounding' },
            { key: 'currency', type: 'readonly' },
        ],
    },
    {
        title: 'subscription',
        fields: [
            { key: 'trial_days', type: 'number' },
            { key: 'grace_days', type: 'number' },
        ],
    },
    {
        title: 'payments',
        fields: [
            { key: 'manual_bkash_number', type: 'tel' },
            { key: 'manual_nagad_number', type: 'tel' },
        ],
    },
    {
        title: 'referral',
        fields: [
            { key: 'referral_enabled', type: 'checkbox' },
            { key: 'referral_reward_days_referrer', type: 'number' },
            { key: 'referral_reward_days_referred', type: 'number' },
            { key: 'referral_max_per_shop', type: 'number' },
        ],
    },
    {
        title: 'contact',
        fields: [
            { key: 'legal_name', type: 'text' },
            { key: 'contact_phone', type: 'tel' },
            { key: 'contact_whatsapp', type: 'tel' },
            { key: 'contact_email', type: 'text' },
            { key: 'contact_facebook', type: 'text' },
            { key: 'contact_address', type: 'textarea' },
            { key: 'contact_hours', type: 'text' },
        ],
    },
    {
        title: 'system',
        fields: [
            { key: 'file_retention_hours', type: 'number' },
            { key: 'latest_agent_version', type: 'text' },
            { key: 'announcement', type: 'textarea' },
        ],
    },
];
</script>

<template>
    <Head :title="t('admin.nav.settings')" />
    <form
        class="space-y-5 p-4"
        @submit.prevent="
            form.put(admin.settings.update().url, { preserveScroll: true })
        "
    >
        <h1 class="text-xl font-semibold">{{ t('admin.nav.settings') }}</h1>
        <fieldset
            v-for="g in groups"
            :key="g.title"
            class="space-y-3 rounded-xl border p-4"
        >
            <legend class="px-1 font-semibold">
                {{ t(`admin.settings.${g.title}`) }}
            </legend>
            <div v-for="f in g.fields" :key="f.key" class="text-sm">
                <label
                    v-if="f.type === 'checkbox'"
                    class="flex items-center gap-2"
                >
                    <input v-model="form[f.key]" type="checkbox" />
                    {{ t(`admin.settings.${f.key}`) }}
                </label>
                <label v-else class="block space-y-1">
                    <span>{{ t(`admin.settings.${f.key}`) }}</span>
                    <select
                        v-if="f.type === 'rounding'"
                        v-model="form[f.key]"
                        class="h-9 w-full rounded-md border px-3 text-sm"
                    >
                        <option
                            v-for="r in ['nearest_10', 'nearest_1', 'none']"
                            :key="r"
                            :value="r"
                        >
                            {{ t(`admin.settings.rounding.${r}`) }}
                        </option>
                    </select>
                    <textarea
                        v-else-if="f.type === 'textarea'"
                        v-model="form[f.key] as string"
                        rows="2"
                        class="w-full rounded-md border px-3 py-2 text-sm"
                    />
                    <input
                        v-else
                        v-model="form[f.key]"
                        :type="f.type === 'number' ? 'number' : 'text'"
                        :inputmode="f.type === 'tel' ? 'tel' : undefined"
                        :readonly="f.type === 'readonly'"
                        step="any"
                        class="h-9 w-full rounded-md border px-3 text-sm read-only:bg-slate-100"
                        :data-test="'setting-' + f.key"
                    />
                    <span
                        v-if="form.errors[f.key]"
                        class="text-xs text-red-700"
                        >{{ form.errors[f.key] }}</span
                    >
                </label>
            </div>
        </fieldset>
        <button
            type="submit"
            :disabled="form.processing"
            class="rounded bg-teal-700 px-5 py-2 text-white"
            data-test="settings-save"
        >
            {{ t('common.save') }}
        </button>
    </form>
</template>
