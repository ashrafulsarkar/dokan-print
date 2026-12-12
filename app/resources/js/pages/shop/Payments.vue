<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { billing } from '@/routes';
import shopRoutes from '@/routes/shop';

/** Customer bKash settings (§17 ফেজ ৪): a number for TrxID payments and/or merchant checkout. */
const props = defineProps<{
    allowed: boolean;
    bkash: {
        number: string | null;
        number_type: 'personal' | 'agent' | 'merchant';
        sandbox: boolean;
        has_checkout: boolean;
        app_key_hint: string | null;
    };
}>();
const { t } = useI18n();

const form = useForm({
    number: props.bkash.number ?? '',
    number_type: props.bkash.number_type,
    app_key: '',
    app_secret: '',
    username: '',
    password: '',
    sandbox: props.bkash.sandbox,
    clear_checkout: false,
});

function save() {
    form.put(shopRoutes.payments.update().url, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('app_key', 'app_secret', 'username', 'password');
            form.clear_checkout = false;
        },
    });
}

const secretFields = ['app_key', 'app_secret', 'username', 'password'] as const;
</script>

<template>
    <Head :title="t('payments.title')" />
    <div class="max-w-xl space-y-4 p-4">
        <div>
            <h1 class="text-xl font-semibold">{{ t('payments.title') }}</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                {{ t('payments.intro') }}
            </p>
        </div>

        <p
            v-if="!allowed"
            class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900"
        >
            {{ t('payments.locked') }}
            <Link :href="billing()" class="underline">{{
                t('nav.billing')
            }}</Link>
        </p>

        <form v-else class="space-y-6" @submit.prevent="save">
            <section class="space-y-2 rounded-lg border p-4">
                <label class="block text-sm font-medium" for="bkash-number">{{
                    t('payments.number')
                }}</label>
                <input
                    id="bkash-number"
                    v-model="form.number"
                    inputmode="tel"
                    placeholder="01XXXXXXXXX"
                    class="w-full rounded border px-3 py-2"
                />
                <p v-if="form.errors.number" class="text-sm text-red-700">
                    {{ form.errors.number }}
                </p>
                <p class="text-xs text-slate-500">
                    {{ t('payments.number_hint') }}
                </p>
                <label class="block text-sm font-medium" for="bkash-type">{{
                    t('payments.number_type')
                }}</label>
                <select
                    id="bkash-type"
                    v-model="form.number_type"
                    class="w-full rounded border px-3 py-2"
                >
                    <option
                        v-for="type in ['personal', 'agent', 'merchant']"
                        :key="type"
                        :value="type"
                    >
                        {{ t('payments.type_' + type) }}
                    </option>
                </select>
            </section>

            <section class="space-y-2 rounded-lg border p-4">
                <h2 class="font-semibold">{{ t('payments.checkout') }}</h2>
                <p class="text-xs text-slate-500">
                    {{ t('payments.checkout_hint') }}
                </p>
                <p
                    v-if="bkash.has_checkout"
                    class="text-sm text-teal-800"
                    data-test="checkout-on"
                >
                    {{
                        t('payments.checkout_on', {
                            hint: bkash.app_key_hint ?? '',
                        })
                    }}
                </p>
                <div v-for="field in secretFields" :key="field">
                    <label class="block text-sm" :for="'bk-' + field">{{
                        t('payments.' + field)
                    }}</label>
                    <input
                        :id="'bk-' + field"
                        v-model="form[field]"
                        :type="
                            field === 'app_secret' || field === 'password'
                                ? 'password'
                                : 'text'
                        "
                        autocomplete="off"
                        :placeholder="
                            bkash.has_checkout ? t('payments.keep_blank') : ''
                        "
                        class="w-full rounded border px-3 py-2"
                    />
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.sandbox" type="checkbox" />
                    {{ t('payments.sandbox') }}
                </label>
                <label
                    v-if="bkash.has_checkout"
                    class="flex items-center gap-2 text-sm text-red-700"
                >
                    <input v-model="form.clear_checkout" type="checkbox" />
                    {{ t('payments.clear') }}
                </label>
            </section>

            <button
                type="submit"
                class="rounded bg-teal-700 px-4 py-2 text-white disabled:opacity-60"
                :disabled="form.processing"
            >
                {{ t('payments.save') }}
            </button>
        </form>
    </div>
</template>
