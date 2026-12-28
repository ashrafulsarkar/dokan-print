<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import TicketStatusPill from '@/components/support/TicketStatusPill.vue';
import TicketThread from '@/components/support/TicketThread.vue';
import { localDigits } from '@/i18n';
import { formatDate } from '@/lib/dates';
import admin from '@/routes/admin';
import type { TicketMessage, TicketRow } from '@/types/dokan';

/** A shop's ticket for the super admin, with what helps to find the problem beside it. */
defineProps<{
    ticket: TicketRow;
    messages: TicketMessage[];
    shop: { id: number; name: string; phone: string | null };
    reporter: { name: string; email: string; phone: string | null } | null;
    page: string | null;
    browser: string | null;
    devices: {
        name: string;
        online: boolean;
        version: string | null;
        last_seen_at: string | null;
    }[];
}>();
const { t } = useI18n();
</script>

<template>
    <Head :title="ticket.subject" />
    <div class="space-y-4 p-4">
        <Link :href="admin.support()" class="text-sm underline">{{
            t('support.back')
        }}</Link>
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="min-w-0 text-xl font-semibold break-words">
                #{{ localDigits(ticket.id) }} {{ ticket.subject }}
            </h1>
            <TicketStatusPill :status="ticket.status" />
        </div>
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
            <TicketThread
                :key="ticket.id"
                admin
                :ticket="ticket"
                :messages="messages"
                :reply-url="admin.support.reply(ticket.id).url"
                :close-url="admin.support.close(ticket.id).url"
            />
            <dl
                class="space-y-3 rounded-lg border p-4 text-sm [&_dt]:text-xs [&_dt]:text-slate-500"
                data-test="ticket-details"
            >
                <div>
                    <dt>{{ t('support.shop') }}</dt>
                    <dd>
                        <Link
                            :href="admin.shops.show(shop.id)"
                            class="font-medium text-teal-800 underline dark:text-teal-300"
                            >{{ shop.name }}</Link
                        >
                        <a
                            v-if="shop.phone"
                            :href="`tel:${shop.phone}`"
                            class="block underline"
                            >{{ shop.phone }}</a
                        >
                    </dd>
                </div>
                <div v-if="reporter">
                    <dt>{{ t('support.reporter') }}</dt>
                    <dd class="break-words">
                        {{ reporter.name }}<br />{{ reporter.email }}
                        <template v-if="reporter.phone"
                            ><br />{{ reporter.phone }}</template
                        >
                    </dd>
                </div>
                <div>
                    <dt>{{ t('support.agents') }}</dt>
                    <dd v-if="!devices.length">
                        {{ t('support.no_agents') }}
                    </dd>
                    <dd v-for="(d, i) in devices" :key="i">
                        {{ d.name }} {{ d.version }} ·
                        <template v-if="d.online">{{
                            t('support.online')
                        }}</template>
                        <template v-else-if="d.last_seen_at">{{
                            t('support.last_seen', {
                                date: formatDate(d.last_seen_at, true),
                            })
                        }}</template>
                    </dd>
                </div>
                <div v-if="page">
                    <dt>{{ t('support.page') }}</dt>
                    <dd class="break-all">{{ page }}</dd>
                </div>
                <div v-if="browser">
                    <dt>{{ t('support.browser') }}</dt>
                    <dd class="text-xs break-words">{{ browser }}</dd>
                </div>
            </dl>
        </div>
    </div>
</template>
