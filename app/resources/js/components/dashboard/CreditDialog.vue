<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { localDigits } from '@/i18n';
import dashboard from '@/routes/dashboard';
import type { BoardOrder, CreditCustomerRow } from '@/types/dokan';

/** "বাকিতে" (§8.10): find the customer by mobile number or name, or add them here. */
const props = defineProps<{ order: BoardOrder }>();
const emit = defineEmits<{ close: [] }>();
const { t } = useI18n();

const query = ref(props.order.customer_phone ?? '');
const results = ref<CreditCustomerRow[]>([]);
const adding = ref(false);
const form = ref({
    name: props.order.customer_name ?? '',
    phone: props.order.customer_phone ?? '',
    organization: '',
});
const errors = ref<Record<string, string>>({});
const busy = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;

async function search() {
    const url = dashboard.credit.search({ query: { q: query.value } }).url;
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    });
    results.value = response.ok ? await response.json() : [];
    adding.value = adding.value || (!results.value.length && !!query.value);
}

watch(query, () => {
    clearTimeout(timer);
    timer = setTimeout(search, 250);
});
onMounted(search);

function submit(data: Record<string, unknown>) {
    busy.value = true;
    router.post(dashboard.orders.credit(props.order.id).url, data as never, {
        preserveScroll: true,
        onError: (e) => (errors.value = e),
        onSuccess: () => emit('close'),
        onFinish: () => (busy.value = false),
    });
}
</script>

<template>
    <Dialog :open="true" @update:open="(v) => !v && emit('close')">
        <DialogContent class="max-w-md">
            <DialogHeader>
                <DialogTitle
                    >{{ t('credit.put_on_credit') }} —
                    {{ t('credit.token', { n: localDigits(order.token_no) }) }}
                    · {{ order.total_display }}</DialogTitle
                >
            </DialogHeader>

            <div class="space-y-3 text-sm" data-test="credit-dialog">
                <input
                    v-model="query"
                    v-focus
                    type="search"
                    class="w-full rounded border px-3 py-2"
                    :placeholder="t('credit.search_placeholder')"
                    data-test="credit-search"
                />
                <ul v-if="results.length" class="divide-y rounded border">
                    <li v-for="c in results" :key="c.id">
                        <button
                            type="button"
                            class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-slate-50 dark:hover:bg-slate-800"
                            :disabled="busy"
                            :data-test="'credit-pick-' + c.id"
                            @click="submit({ credit_customer_id: c.id })"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium">{{
                                    c.name
                                }}</span>
                                <span class="text-xs text-slate-500"
                                    >{{ c.phone
                                    }}<span v-if="c.organization">
                                        · {{ c.organization }}</span
                                    ></span
                                >
                            </span>
                            <span
                                class="text-xs"
                                :class="
                                    c.over_limit
                                        ? 'text-red-700'
                                        : 'text-slate-600'
                                "
                                >{{ t('credit.due') }}
                                {{ c.balance_display }}</span
                            >
                        </button>
                    </li>
                </ul>

                <button
                    v-if="!adding"
                    type="button"
                    class="text-teal-700 underline"
                    @click="adding = true"
                >
                    + {{ t('credit.new_customer') }}
                </button>
                <form
                    v-else
                    class="space-y-2 rounded border p-3"
                    @submit.prevent="submit(form)"
                >
                    <p class="font-medium">{{ t('credit.new_customer') }}</p>
                    <input
                        v-model="form.name"
                        required
                        class="w-full rounded border px-2 py-1.5"
                        :placeholder="t('credit.name')"
                        data-test="credit-name"
                    />
                    <input
                        v-model="form.phone"
                        required
                        inputmode="tel"
                        class="w-full rounded border px-2 py-1.5"
                        :placeholder="t('credit.phone')"
                        data-test="credit-phone"
                    />
                    <p v-if="errors.phone" class="text-xs text-red-700">
                        {{ errors.phone }}
                    </p>
                    <input
                        v-model="form.organization"
                        class="w-full rounded border px-2 py-1.5"
                        :placeholder="t('credit.organization')"
                    />
                    <button
                        type="submit"
                        :disabled="busy"
                        class="w-full rounded bg-teal-700 py-2 text-white disabled:opacity-50"
                        data-test="credit-save"
                    >
                        {{ t('credit.add_and_charge') }}
                    </button>
                </form>
            </div>
        </DialogContent>
    </Dialog>
</template>
