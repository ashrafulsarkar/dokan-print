<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { localDigits } from '@/i18n';
import { dashboard as home } from '@/routes';
import dashboard from '@/routes/dashboard';
import type { BoardOrder } from '@/types/dokan';

const props = defineProps<{
    orders: {
        data: BoardOrder[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
    q: string;
}>();

const { t } = useI18n();
const search = ref(props.q);

function submit() {
    router.get(
        dashboard.history().url,
        search.value ? { q: search.value } : {},
        { preserveState: true, replace: true },
    );
}

// Delivered and cancelled orders are off the board; the rest are still on it.
const closed = (order: BoardOrder) =>
    order.status === 'delivered' || order.status === 'cancelled';

function reopen(order: BoardOrder) {
    router.post(
        dashboard.orders.reopen(order.id).url,
        {},
        { preserveScroll: true },
    );
}

function reprint(order: BoardOrder) {
    router.post(
        dashboard.orders.reprint(order.id).url,
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="t('history.title')" />
    <div class="space-y-4 p-4">
        <h1 class="text-xl font-semibold">{{ t('history.title') }}</h1>
        <form class="flex max-w-md gap-2" @submit.prevent="submit">
            <input
                v-model="search"
                type="search"
                :placeholder="t('history.search')"
                class="flex-1 rounded border px-3 py-2"
            />
            <button type="submit" class="rounded bg-teal-700 px-4 text-white">
                {{ t('common.search') }}
            </button>
        </form>

        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <tbody>
                    <tr
                        v-for="o in orders.data"
                        :key="o.id"
                        class="border-b last:border-0"
                        :data-test="'history-' + o.token_no"
                    >
                        <td class="p-3 text-lg font-bold">
                            {{ localDigits(o.token_no) }}
                        </td>
                        <td class="p-3 whitespace-nowrap text-slate-500">
                            {{ new Date(o.created_at).toLocaleString() }}
                        </td>
                        <td class="p-3">
                            {{ o.customer_name }}
                            <span class="text-slate-500">{{
                                o.customer_phone
                            }}</span>
                        </td>
                        <td class="p-3">
                            {{ o.items.length }} ·
                            {{ o.items.map((i) => i.original_name).join(', ') }}
                        </td>
                        <td class="p-3 whitespace-nowrap">
                            {{ t('history.status.' + o.status) }}
                        </td>
                        <td class="p-3 font-medium whitespace-nowrap">
                            {{ o.total_display }}
                        </td>
                        <td class="p-3">
                            <div class="flex items-center justify-end gap-2">
                                <button
                                    v-if="closed(o)"
                                    type="button"
                                    class="rounded-md bg-teal-600 px-3 py-1 font-medium whitespace-nowrap text-white hover:bg-teal-700"
                                    :data-test="'reopen-' + o.token_no"
                                    @click="reopen(o)"
                                >
                                    {{ t('history.reopen') }}
                                </button>
                                <Link
                                    v-else
                                    :href="home()"
                                    class="rounded-md border border-teal-600 px-3 py-1 whitespace-nowrap text-teal-700 hover:bg-teal-50"
                                    >{{ t('history.on_board') }}</Link
                                >
                                <button
                                    v-if="o.items.some((i) => i.urls.print)"
                                    type="button"
                                    class="rounded-md border px-3 py-1 whitespace-nowrap hover:bg-slate-50"
                                    @click="reprint(o)"
                                >
                                    {{ t('board.reprint') }}
                                </button>
                                <span
                                    v-else
                                    class="text-xs whitespace-nowrap text-slate-400"
                                    >{{ t('history.files_deleted') }}</span
                                >
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!orders.data.length">
                        <td class="p-6 text-center text-slate-500">
                            {{ t('history.empty') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="flex gap-2">
            <Link
                v-if="orders.prev_page_url"
                :href="orders.prev_page_url"
                class="rounded border px-3 py-1"
                >{{ t('history.prev') }}</Link
            >
            <Link
                v-if="orders.next_page_url"
                :href="orders.next_page_url"
                class="rounded border px-3 py-1"
                >{{ t('history.next') }}</Link
            >
        </div>
    </div>
</template>
