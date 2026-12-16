<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { localDigits } from '@/i18n';
import { postJson } from '@/lib/chunkedUpload';
import customer from '@/routes/customer';
import type { CustomerPaymentOptions } from '@/types/dokan';

/** Optional bKash payment on the status page (§17 ফেজ ৪); cash at the counter still works. */
const props = defineProps<{
    publicId: string;
    payment: CustomerPaymentOptions;
    paidFlash: boolean | null;
}>();
const emit = defineEmits<{ update: [payment: CustomerPaymentOptions] }>();
const { t } = useI18n();

const starting = ref(false);
const sending = ref(false);
const error = ref('');
const trxId = ref('');
const sender = ref('');

function payOnline() {
    starting.value = true;
    error.value = '';
    router.post(
        customer.pay.bkash(props.publicId).url,
        {},
        {
            onError: (errors) => {
                error.value = Object.values(errors)[0] ?? t('pay.failed');
                starting.value = false;
            },
            onFinish: () => (starting.value = false),
        },
    );
}

async function submitTrx() {
    sending.value = true;
    error.value = '';

    try {
        emit(
            'update',
            await postJson<CustomerPaymentOptions>(
                customer.pay.trx(props.publicId).url,
                { trx_id: trxId.value, sender_number: sender.value },
            ),
        );
    } catch (e) {
        error.value = e instanceof Error ? e.message : t('pay.failed');
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <div
        class="space-y-3 rounded-xl bg-pink-50 p-4 text-left text-pink-950 dark:bg-pink-950 dark:text-pink-100"
        data-test="bkash"
    >
        <p v-if="payment.paid" class="font-semibold" data-test="bkash-paid">
            {{ t('pay.paid') }}
        </p>
        <template v-else>
            <p class="font-semibold">{{ t('pay.title') }}</p>
            <p v-if="paidFlash === false" class="text-sm text-red-700">
                {{ t('pay.not_paid') }}
            </p>
            <p
                v-if="payment.received"
                class="text-sm font-semibold"
                data-test="bkash-received"
            >
                {{ t('pay.received', { amount: payment.received }) }}
            </p>
            <p class="text-sm">
                {{ t('pay.amount', { amount: payment.amount }) }} ·
                {{ t('pay.cash_ok') }}
            </p>

            <button
                v-if="payment.checkout"
                type="button"
                class="w-full rounded-xl bg-pink-600 py-3 font-semibold text-white disabled:opacity-50"
                :disabled="starting"
                data-test="bkash-online"
                @click="payOnline"
            >
                {{ starting ? t('pay.starting') : t('pay.online') }}
            </button>

            <p
                v-if="payment.pending"
                class="rounded-lg bg-white/70 p-2 text-sm dark:bg-black/20"
                data-test="bkash-pending"
            >
                {{ t('pay.pending', { trx: payment.pending.trx_id }) }}
            </p>
            <form
                v-else-if="payment.manual"
                class="space-y-2"
                @submit.prevent="submitTrx"
            >
                <p v-if="payment.checkout" class="pt-2 text-sm font-semibold">
                    {{ t('pay.manual_title') }}
                </p>
                <p v-if="payment.rejected" class="text-sm text-red-700">
                    {{ t('pay.rejected') }}
                </p>
                <p class="text-sm">
                    {{
                        t('pay.manual_steps', {
                            amount: payment.amount,
                            number: localDigits(payment.manual.number),
                            type: t('pay.type_' + payment.manual.type),
                        })
                    }}
                </p>
                <input
                    v-model="trxId"
                    required
                    autocomplete="off"
                    :placeholder="t('pay.trx')"
                    class="w-full rounded-lg border bg-white px-3 py-2 uppercase dark:bg-slate-900"
                    data-test="trx-id"
                />
                <input
                    v-model="sender"
                    required
                    inputmode="tel"
                    :placeholder="t('pay.sender')"
                    class="w-full rounded-lg border bg-white px-3 py-2 dark:bg-slate-900"
                    data-test="trx-sender"
                />
                <button
                    type="submit"
                    class="w-full rounded-xl border border-pink-600 py-2 font-semibold text-pink-700 disabled:opacity-50 dark:text-pink-200"
                    :disabled="sending"
                >
                    {{ t('pay.submit') }}
                </button>
            </form>
            <p v-if="error" class="text-sm text-red-700">{{ error }}</p>
        </template>
    </div>
</template>
