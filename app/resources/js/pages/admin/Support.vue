<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import TicketList from '@/components/support/TicketList.vue';
import admin from '@/routes/admin';
import type { TicketRow, TicketStatus } from '@/types/dokan';

/** Support tickets of every shop; the ones waiting for an answer open first. */
defineProps<{
    tickets: TicketRow[];
    links: { prev: string | null; next: string | null };
    status: TicketStatus | 'all';
}>();
const { t } = useI18n();
</script>

<template>
    <Head :title="t('support.title')" />
    <div class="space-y-4 p-4">
        <h1 class="text-xl font-semibold">{{ t('support.title') }}</h1>
        <nav class="flex flex-wrap gap-2 text-sm">
            <Link
                v-for="s in ['open', 'answered', 'closed', 'all']"
                :key="s"
                :href="admin.support({ query: { status: s } })"
                class="rounded-full border px-3 py-1"
                :class="status === s ? 'bg-slate-800 text-white' : ''"
                >{{ t(`support.status.${s}`) }}</Link
            >
        </nav>
        <TicketList
            admin
            :tickets="tickets"
            :url="(id) => admin.support.show(id).url"
        />
        <div class="flex gap-2 text-sm">
            <Link v-if="links.prev" :href="links.prev" class="underline"
                >←</Link
            >
            <Link v-if="links.next" :href="links.next" class="underline"
                >→</Link
            >
        </div>
    </div>
</template>
