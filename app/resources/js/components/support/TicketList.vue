<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import TicketStatusPill from '@/components/support/TicketStatusPill.vue';
import { localDigits } from '@/i18n';
import { formatDate } from '@/lib/dates';
import type { TicketRow } from '@/types/dokan';

/** Tickets of one shop, or of every shop for the super admin. */
defineProps<{
    tickets: TicketRow[];
    admin?: boolean;
    url: (id: number) => string;
}>();
const { t } = useI18n();
</script>

<template>
    <ul class="divide-y rounded-lg border">
        <li v-for="ticket in tickets" :key="ticket.id">
            <Link
                :href="url(ticket.id)"
                class="flex items-center gap-3 p-3 hover:bg-slate-50 dark:hover:bg-slate-800"
                :data-test="'ticket-' + ticket.id"
            >
                <span class="min-w-0 flex-1">
                    <span
                        class="block truncate"
                        :class="
                            (admin ? ticket.status === 'open' : ticket.unread)
                                ? 'font-semibold'
                                : ''
                        "
                        >{{ ticket.subject }}</span
                    >
                    <span class="block text-xs text-slate-500">
                        #{{ localDigits(ticket.id) }}
                        <template v-if="ticket.shop">
                            · {{ ticket.shop }}</template
                        >
                        · {{ t(`support.categories.${ticket.category}`) }} ·
                        {{ formatDate(ticket.last_message_at, true) }}
                    </span>
                </span>
                <span
                    v-if="!admin && ticket.unread"
                    class="rounded-full bg-red-600 px-2 py-0.5 text-xs whitespace-nowrap text-white"
                    data-test="ticket-new-answer"
                    >{{ t('support.new_answer') }}</span
                >
                <TicketStatusPill v-else :status="ticket.status" />
            </Link>
        </li>
        <li
            v-if="!tickets.length"
            class="p-6 text-center text-sm text-slate-500"
        >
            {{ t('support.empty') }}
        </li>
    </ul>
</template>
