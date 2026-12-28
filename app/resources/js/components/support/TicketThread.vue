<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import InputError from '@/components/InputError.vue';
import PictureInput from '@/components/support/PictureInput.vue';
import { formatDate } from '@/lib/dates';
import type { TicketMessage, TicketRow } from '@/types/dokan';

/** The messages of a ticket and the answer box; the same for the shop and the super admin. */
const props = defineProps<{
    ticket: TicketRow;
    messages: TicketMessage[];
    replyUrl: string;
    closeUrl: string;
    admin?: boolean;
}>();
const { t } = useI18n();
const form = useForm({ body: '', image: null as File | null, close: false });
const closing = ref(false);

function send(close: boolean) {
    form.close = close;
    form.post(props.replyUrl, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

function closeTicket() {
    router.post(
        props.closeUrl,
        {},
        {
            preserveScroll: true,
            onStart: () => (closing.value = true),
            onFinish: () => (closing.value = false),
        },
    );
}
</script>

<template>
    <div class="space-y-4">
        <ol class="space-y-3">
            <li
                v-for="m in messages"
                :key="m.id"
                class="flex"
                :class="m.mine ? 'justify-end' : 'justify-start'"
            >
                <div
                    class="max-w-[85%] rounded-2xl px-4 py-2"
                    :class="
                        m.mine
                            ? 'bg-teal-50 dark:bg-teal-950'
                            : 'bg-slate-100 dark:bg-slate-800'
                    "
                    data-test="ticket-message"
                >
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        {{ m.author ?? t('support.team') }} ·
                        {{ formatDate(m.at, true) }}
                    </p>
                    <p class="mt-1 break-words whitespace-pre-wrap">
                        {{ m.body }}
                    </p>
                    <a
                        v-if="m.image_url"
                        :href="m.image_url"
                        target="_blank"
                        rel="noopener"
                        class="mt-2 block"
                    >
                        <img
                            :src="m.image_url"
                            :alt="t('support.image')"
                            class="max-h-72 rounded-lg border"
                            loading="lazy"
                        />
                    </a>
                </div>
            </li>
        </ol>

        <form
            class="space-y-3 rounded-lg border p-4"
            @submit.prevent="send(false)"
        >
            <p v-if="ticket.status === 'closed'" class="text-sm text-slate-500">
                {{ t('support.closed_note') }}
            </p>
            <div>
                <label
                    for="ticket-reply"
                    class="mb-2 block text-sm font-medium"
                    >{{ t('support.reply') }}</label
                >
                <textarea
                    id="ticket-reply"
                    v-model="form.body"
                    required
                    maxlength="5000"
                    rows="4"
                    class="w-full rounded-lg border bg-transparent px-3 py-2 text-base"
                    data-test="ticket-reply"
                />
                <InputError :message="form.errors.body" />
            </div>
            <PictureInput v-model="form.image" />
            <InputError :message="form.errors.image" />
            <div class="flex flex-wrap gap-2">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-teal-700 px-4 py-2 font-medium text-white disabled:opacity-60"
                    data-test="ticket-send"
                >
                    {{ t('support.send_reply') }}
                </button>
                <button
                    v-if="admin && form.body.trim()"
                    type="button"
                    :disabled="form.processing"
                    class="rounded-lg border px-4 py-2 disabled:opacity-60"
                    data-test="ticket-reply-close"
                    @click="send(true)"
                >
                    {{ t('support.reply_close') }}
                </button>
                <button
                    v-else-if="ticket.status !== 'closed'"
                    type="button"
                    :disabled="closing"
                    class="rounded-lg border px-4 py-2 disabled:opacity-60"
                    data-test="ticket-close"
                    @click="closeTicket"
                >
                    {{ t('support.close') }}
                </button>
            </div>
        </form>
    </div>
</template>
