<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import StatusPill from '@/components/admin/StatusPill.vue';
import { localDigits } from '@/i18n';
import { formatDate } from '@/lib/dates';
import admin from '@/routes/admin';
import type { AdminShopRow } from '@/types/dokan';

/** All shops (§11.4) with search and filters by state and plan. */
const props = defineProps<{
    shops: AdminShopRow[];
    links: { prev: string | null; next: string | null };
    filters: { q: string; status: string; plan: number | null };
    plans: { id: number; slug: string; name: { bn: string; en: string } }[];
}>();
const { t, locale } = useI18n();
const filters = reactive({
    q: props.filters.q,
    status: props.filters.status,
    plan: props.filters.plan ?? '',
});

function apply() {
    router.get(
        admin.shops().url,
        Object.fromEntries(
            Object.entries(filters).filter(([, v]) => v !== '' && v !== null),
        ),
        { preserveState: true, replace: true },
    );
}
</script>

<template>
    <Head :title="t('admin.nav.shops')" />
    <div class="space-y-4 p-4">
        <h1 class="text-xl font-semibold">{{ t('admin.nav.shops') }}</h1>
        <form class="flex flex-wrap gap-2" @submit.prevent="apply">
            <input
                v-model="filters.q"
                type="search"
                :placeholder="t('admin.shops.search')"
                class="min-w-0 flex-1 rounded border px-3 py-2"
                data-test="shop-search"
            />
            <select
                v-model="filters.status"
                class="h-9 rounded-md border px-3 text-sm"
                @change="apply"
            >
                <option value="">{{ t('admin.shops.all_status') }}</option>
                <option
                    v-for="s in [
                        'trialing',
                        'active',
                        'grace',
                        'expired',
                        'suspended',
                    ]"
                    :key="s"
                    :value="s"
                >
                    {{ t(`billing.status.${s}`) }}
                </option>
            </select>
            <select
                v-model="filters.plan"
                class="h-9 rounded-md border px-3 text-sm"
                @change="apply"
            >
                <option value="">{{ t('admin.shops.all_plans') }}</option>
                <option v-for="p in plans" :key="p.id" :value="p.id">
                    {{ p.name[locale as 'bn' | 'en'] ?? p.slug }}
                </option>
            </select>
            <button type="submit" class="rounded bg-slate-800 px-4 text-white">
                {{ t('common.search') }}
            </button>
        </form>

        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-left dark:bg-slate-800">
                    <tr>
                        <th class="p-2">{{ t('admin.payments.shop') }}</th>
                        <th class="p-2">{{ t('admin.shops.owner') }}</th>
                        <th class="p-2">{{ t('billing.plan') }}</th>
                        <th class="p-2 text-right">
                            {{ t('admin.shops.orders_month') }}
                        </th>
                        <th class="p-2">{{ t('admin.shops.agent') }}</th>
                        <th class="p-2">{{ t('admin.shops.joined') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="s in shops"
                        :key="s.id"
                        class="border-t"
                        :data-test="'admin-shop-' + s.id"
                    >
                        <td class="p-2">
                            <Link
                                :href="admin.shops.show(s.id)"
                                class="font-medium text-teal-800 underline"
                                >{{ s.name }}</Link
                            >
                            <span class="block text-xs text-slate-500">{{
                                s.phone
                            }}</span>
                        </td>
                        <td class="p-2">
                            {{ s.owner?.name }}
                            <span class="block text-xs text-slate-500">{{
                                s.owner?.email
                            }}</span>
                        </td>
                        <td class="p-2">
                            {{ s.plan }} <StatusPill :status="s.status" />
                            <span
                                v-if="s.ends_at"
                                class="block text-xs text-slate-500"
                                >{{ formatDate(s.ends_at) }}</span
                            >
                        </td>
                        <td class="p-2 text-right">
                            {{ localDigits(s.orders_month) }}
                        </td>
                        <td class="p-2">
                            <span
                                :class="
                                    s.agent_online
                                        ? 'text-teal-700'
                                        : 'text-slate-400'
                                "
                                >●
                                {{
                                    t(
                                        s.agent_online
                                            ? 'admin.shops.online'
                                            : 'admin.shops.offline',
                                    )
                                }}</span
                            >
                        </td>
                        <td class="p-2 text-xs whitespace-nowrap">
                            {{ formatDate(s.created_at) }}
                        </td>
                    </tr>
                    <tr v-if="!shops.length">
                        <td colspan="6" class="p-6 text-center text-slate-400">
                            {{ t('admin.shops.empty') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="flex gap-2">
            <Link
                v-if="links.prev"
                :href="links.prev"
                class="rounded border px-3 py-1"
                >{{ t('admin.shops.prev') }}</Link
            >
            <Link
                v-if="links.next"
                :href="links.next"
                class="rounded border px-3 py-1"
                >{{ t('admin.shops.next') }}</Link
            >
        </div>
    </div>
</template>
