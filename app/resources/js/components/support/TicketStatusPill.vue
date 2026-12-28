<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import type { TicketStatus } from '@/types/dokan';

defineProps<{ status: TicketStatus }>();
const { t } = useI18n();
const colors: Record<TicketStatus, string> = {
    open: 'bg-amber-100 text-amber-900',
    answered: 'bg-sky-100 text-sky-900',
    closed: 'bg-teal-100 text-teal-900',
};
</script>

<template>
    <span
        class="rounded-full px-2 py-0.5 text-xs whitespace-nowrap"
        :class="colors[status]"
        data-test="ticket-status"
        >{{ t(`support.status.${status}`) }}</span
    >
</template>
