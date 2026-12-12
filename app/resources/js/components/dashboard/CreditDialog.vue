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
// People from earlier orders who are not in the credit book yet.
const fromOrders = ref<{ name: string | null; phone: string }[]>([]);
const adding = ref(false);
const form = ref({
    name: props.order.customer_name ?? '',
    phone: props.order.customer_phone ?? '',
    organization: '',
});
const errors = ref<Record<string, string>>({});
const busy = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;

async function getJson<T>(url: string): Promise<T[]> {
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    });

    return response.ok ? await response.json() : [];
}

async function search() {
    const q = { query: { q: query.value } };
    [results.value, fromOrders.value] = await Promise.all([
        getJson<CreditCustomerRow>(dashboard.credit.search(q).url),
        getJson<{ name: string | null; phone: string }>(
            dashboard.credit.orderCustomers(q).url,
        ),
    ]);

    if (!results.value.length && !fromOrders.value.length && query.value) {
        adding.value = true;
        prefill();
    }
}

/** What was typed in the search goes into the new-customer form: digits → mobile, else name. */
function prefill() {
    const typed = query.value.trim();
    const digits = typed.replace(/[০-৯]/g, (d) =>
        String('০১২৩৪৫৬৭৮৯'.indexOf(d)),
    );

    if (/^[+\d\s-]+$/.test(digits)) {
        form.value.phone ||= digits.replace(/\D/g, '');
    } else if (typed) {
        form.value.name ||= typed;
    }
}

function addFromOrder(c: { name: string | null; phone: string }) {
    if (c.name) {
        submit({ name: c.name, phone: c.phone, organization: '' });

        return;
    }

    // No name on the order: fill the form so the shop types it.
    form.value.phone = c.phone;
    adding.value = true;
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

                <div v-if="fromOrders.length" data-test="credit-from-orders">
                    <p class="mb-1 text-xs text-slate-500">
                        {{ t('credit.from_orders') }}
                    </p>
                    <ul class="divide-y rounded border">
                        <li v-for="c in fromOrders" :key="c.phone">
                            <button
                                type="button"
                                class="flex w-full items-center gap-2 px-3 py-2 text-left hover:bg-slate-50 dark:hover:bg-slate-800"
                                :disabled="busy"
                                :data-test="'credit-order-customer-' + c.phone"
                                @click="addFromOrder(c)"
                            >
                                <span class="min-w-0 flex-1">
                                    <span class="block font-medium">{{
                                        c.name || t('credit.no_name')
                                    }}</span>
                                    <span class="text-xs text-slate-500">{{
                                        c.phone
                                    }}</span>
                                </span>
                                <span class="text-xs text-teal-700"
                                    >+ {{ t('credit.add_and_charge') }}</span
                                >
                            </button>
                        </li>
                    </ul>
                </div>

                <button
                    v-if="!adding"
                    type="button"
                    class="text-teal-700 underline"
                    @click="
                        adding = true;
                        prefill();
                    "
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
                        class="h-9 w-full rounded-md border px-3 text-sm"
                        :placeholder="t('credit.name')"
                        data-test="credit-name"
                    />
                    <input
                        v-model="form.phone"
                        required
                        inputmode="tel"
                        class="h-9 w-full rounded-md border px-3 text-sm"
                        :placeholder="t('credit.phone')"
                        data-test="credit-phone"
                    />
                    <p v-if="errors.phone" class="text-xs text-red-700">
                        {{ errors.phone }}
                    </p>
                    <input
                        v-model="form.organization"
                        class="h-9 w-full rounded-md border px-3 text-sm"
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
