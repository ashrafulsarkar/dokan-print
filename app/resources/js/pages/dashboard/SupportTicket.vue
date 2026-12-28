<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import TicketStatusPill from '@/components/support/TicketStatusPill.vue';
import TicketThread from '@/components/support/TicketThread.vue';
import { localDigits } from '@/i18n';
import { support } from '@/routes';
import supportRoutes from '@/routes/support';
import type { TicketMessage, TicketRow } from '@/types/dokan';

defineProps<{ ticket: TicketRow; messages: TicketMessage[] }>();
const { t } = useI18n();
</script>

<template>
    <Head :title="ticket.subject" />
    <div class="max-w-3xl space-y-4 p-4">
        <Link :href="support()" class="text-sm underline">{{
            t('support.back')
        }}</Link>
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="min-w-0 text-xl font-semibold break-words">
                #{{ localDigits(ticket.id) }} {{ ticket.subject }}
            </h1>
            <TicketStatusPill :status="ticket.status" />
        </div>
        <TicketThread
            :key="ticket.id"
            :ticket="ticket"
            :messages="messages"
            :reply-url="supportRoutes.reply(ticket.id).url"
            :close-url="supportRoutes.close(ticket.id).url"
        />
    </div>
</template>
