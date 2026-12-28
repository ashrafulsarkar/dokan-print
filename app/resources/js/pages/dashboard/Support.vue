<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import NewTicketForm from '@/components/support/NewTicketForm.vue';
import TicketList from '@/components/support/TicketList.vue';
import supportRoutes from '@/routes/support';
import type { TicketRow } from '@/types/dokan';

/** The shop's support tickets and the form for a new one. */
defineProps<{ tickets: TicketRow[] }>();
const { t } = useI18n();
</script>

<template>
    <Head :title="t('support.title')" />
    <div class="space-y-4 p-4">
        <h1 class="text-xl font-semibold">{{ t('support.title') }}</h1>
        <p class="text-sm text-slate-600 dark:text-slate-300">
            {{ t('support.intro') }}
        </p>
        <div class="grid items-start gap-6 lg:grid-cols-2">
            <section class="space-y-3 rounded-lg border p-4">
                <h2 class="font-semibold">{{ t('support.new') }}</h2>
                <NewTicketForm />
            </section>
            <section class="space-y-3">
                <h2 class="font-semibold">{{ t('support.mine') }}</h2>
                <TicketList
                    :tickets="tickets"
                    :url="(id) => supportRoutes.show(id).url"
                />
            </section>
        </div>
    </div>
</template>
