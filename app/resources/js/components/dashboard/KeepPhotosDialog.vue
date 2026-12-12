<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { localDigits } from '@/i18n';
import dashboard from '@/routes/dashboard';
import type { BoardOrder } from '@/types/dokan';

/** "ছবি রাখুন" (§8.11): the customer agreed at the counter; keep under their mobile. */
const props = defineProps<{ order: BoardOrder; days: number }>();
const emit = defineEmits<{ close: [] }>();
const { t } = useI18n();
const phone = ref(props.order.customer_phone ?? '');
const error = ref('');
const busy = ref(false);

function submit() {
    busy.value = true;
    router.post(
        dashboard.orders.keepPhotos(props.order.id).url,
        { phone: phone.value },
        {
            preserveScroll: true,
            onError: (e) => (error.value = e.phone ?? ''),
            onSuccess: () => emit('close'),
            onFinish: () => (busy.value = false),
        },
    );
}
</script>

<template>
    <Dialog :open="true" @update:open="(v) => !v && emit('close')">
        <DialogContent class="max-w-sm">
            <DialogHeader>
                <DialogTitle>{{ t('board.keep_photos_title') }}</DialogTitle>
            </DialogHeader>
            <form
                class="space-y-3 text-sm"
                data-test="keep-photos-dialog"
                @submit.prevent="submit"
            >
                <p class="text-slate-600 dark:text-slate-300">
                    {{
                        t('board.keep_photos_consent', { n: localDigits(days) })
                    }}
                </p>
                <input
                    v-model="phone"
                    v-focus
                    required
                    inputmode="tel"
                    class="h-9 w-full rounded-md border px-3 text-sm"
                    :placeholder="t('saved.phone_placeholder')"
                    data-test="keep-photos-phone"
                />
                <p v-if="error" class="text-xs text-red-700">{{ error }}</p>
                <div class="flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-md border px-3 py-2"
                        @click="emit('close')"
                    >
                        {{ t('common.cancel') }}
                    </button>
                    <button
                        type="submit"
                        :disabled="busy || !phone.trim()"
                        class="rounded-md bg-teal-700 px-4 py-2 text-white disabled:opacity-50"
                        data-test="keep-photos-save"
                    >
                        {{ t('board.keep_photos') }}
                    </button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
