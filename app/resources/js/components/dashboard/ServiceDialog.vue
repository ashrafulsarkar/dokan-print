<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import dashboard from '@/routes/dashboard';
import type { BoardItem, BoardOrder, ShopServiceOption } from '@/types/dokan';

/**
 * Add a manual service to an order, or edit one on the work list (§7.3). Services with
 * "আলোচনা সাপেক্ষে" pricing need the price typed here.
 */
const props = defineProps<{
    order?: BoardOrder;
    service?: ShopServiceOption;
    item?: BoardItem;
}>();
const emit = defineEmits<{ close: [] }>();
const { t } = useI18n();

const quantity = ref(props.item?.copies ?? 1);
const price = ref<string>(
    props.item
        ? String(props.item.unit_price / 100)
        : props.service?.price !== null && props.service?.price !== undefined
          ? String(props.service.price)
          : '',
);
const note = ref(props.item?.note ?? '');
const busy = ref(false);
const title = computed(
    () => props.item?.original_name ?? props.service?.name ?? '',
);
const needsPrice = computed(
    () => !props.item && (props.service?.price ?? null) === null,
);

function save() {
    busy.value = true;
    const options = {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onFinish: () => (busy.value = false),
    };

    if (props.item) {
        router.put(
            dashboard.items.service(props.item.id).url,
            {
                quantity: quantity.value,
                price: Number(price.value || 0),
                note: note.value || null,
            },
            options,
        );
    } else if (props.order && props.service) {
        router.post(
            dashboard.orders.services(props.order.id).url,
            {
                shop_service_id: props.service.id,
                quantity: quantity.value,
                price: price.value === '' ? null : Number(price.value),
                note: note.value || null,
            },
            options,
        );
    }
}
</script>

<template>
    <Dialog :open="true" @update:open="(v) => !v && emit('close')">
        <DialogContent class="max-w-sm">
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
            </DialogHeader>
            <form
                class="space-y-3 text-sm"
                data-test="service-dialog"
                @submit.prevent="save"
            >
                <p
                    v-if="service?.requires_file"
                    class="rounded bg-sky-50 p-2 text-sky-900"
                >
                    📎 {{ t('services.requires_file_hint') }}
                </p>
                <label class="flex items-center gap-2">
                    <span class="w-24">{{ t('services.quantity') }}</span>
                    <input
                        v-model.number="quantity"
                        type="number"
                        min="1"
                        max="1000"
                        class="h-8 w-24 rounded-md border px-2 text-sm"
                    />
                </label>
                <label class="flex items-center gap-2">
                    <span class="w-24">{{ t('services.unit_price') }} ৳</span>
                    <input
                        v-model="price"
                        v-focus
                        type="number"
                        min="0"
                        step="0.5"
                        :required="needsPrice || !!item"
                        class="h-8 w-24 rounded-md border px-2 text-sm"
                        data-test="service-price"
                    />
                    <span v-if="needsPrice" class="text-xs text-amber-700">{{
                        t('services.negotiable')
                    }}</span>
                </label>
                <textarea
                    v-model="note"
                    rows="2"
                    maxlength="500"
                    class="w-full rounded border p-2"
                    :placeholder="t('services.note_placeholder')"
                />
                <div class="flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded border px-3 py-2"
                        @click="emit('close')"
                    >
                        {{ t('common.cancel') }}
                    </button>
                    <button
                        type="submit"
                        :disabled="busy"
                        class="rounded bg-teal-700 px-4 py-2 text-white disabled:opacity-50"
                        data-test="service-save"
                    >
                        {{ item ? t('common.save') : '+ ' + t('services.add') }}
                    </button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
