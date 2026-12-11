<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import dashboard from '@/routes/dashboard';
import type { BoardItem } from '@/types/dokan';

const props = defineProps<{ item: BoardItem; papers: string[] }>();
const emit = defineEmits<{ close: [] }>();
const { t } = useI18n();

const form = useForm({
    copies: props.item.copies,
    color: props.item.color,
    paper: props.item.paper,
    duplex: props.item.duplex,
    page_range: props.item.page_range ?? '',
    orientation: props.item.orientation,
});

function submit() {
    form.put(dashboard.items.document(props.item.id).url, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
}
</script>

<template>
    <Dialog :open="true" @update:open="(v) => !v && emit('close')">
        <DialogContent class="max-w-md">
            <DialogHeader>
                <DialogTitle>{{ t('document.title') }}</DialogTitle>
            </DialogHeader>
            <form
                class="space-y-3 text-sm"
                data-test="document-form"
                @submit.prevent="submit"
            >
                <p class="truncate text-slate-500">{{ item.original_name }}</p>
                <label class="flex items-center justify-between"
                    >{{ t('common.copies') }}
                    <input
                        v-model.number="form.copies"
                        type="number"
                        min="1"
                        max="500"
                        class="w-24 rounded border p-1.5"
                    />
                </label>
                <label class="flex items-center justify-between"
                    >{{ t('common.color') }}
                    <input
                        v-model="form.color"
                        type="checkbox"
                        class="size-4"
                    />
                </label>
                <label class="flex items-center justify-between"
                    >{{ t('document.duplex') }}
                    <input
                        v-model="form.duplex"
                        type="checkbox"
                        class="size-4"
                    />
                </label>
                <label class="flex items-center justify-between"
                    >{{ t('document.paper') }}
                    <select
                        v-model="form.paper"
                        class="w-32 rounded border p-1.5"
                    >
                        <option v-for="p in papers" :key="p" :value="p">
                            {{ p }}
                        </option>
                    </select>
                </label>
                <label class="flex items-center justify-between gap-3"
                    >{{ t('document.range') }}
                    <input
                        v-model="form.page_range"
                        type="text"
                        :placeholder="t('document.range_all')"
                        class="w-32 rounded border p-1.5"
                    />
                </label>
                <p v-if="form.errors.page_range" class="text-xs text-red-700">
                    {{ form.errors.page_range }}
                </p>
                <label class="flex items-center justify-between"
                    >{{ t('document.orientation') }}
                    <select
                        v-model="form.orientation"
                        class="w-32 rounded border p-1.5"
                    >
                        <option
                            v-for="o in ['auto', 'portrait', 'landscape']"
                            :key="o"
                            :value="o"
                        >
                            {{ t('document.' + o) }}
                        </option>
                    </select>
                </label>
                <div class="flex justify-end gap-2 pt-2">
                    <button
                        type="button"
                        class="rounded border px-3 py-2"
                        @click="emit('close')"
                    >
                        {{ t('common.cancel') }}
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded bg-teal-700 px-4 py-2 text-white"
                    >
                        {{ t('common.save') }}
                    </button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
