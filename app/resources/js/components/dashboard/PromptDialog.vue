<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

/** Small text prompt with quick choices (problem message, cancel reason). */
const props = defineProps<{
    title: string;
    presets?: string[];
    initial?: string;
}>();
const emit = defineEmits<{ close: []; submit: [value: string] }>();
const { t } = useI18n();
const value = ref(props.initial ?? '');
</script>

<template>
    <Dialog :open="true" @update:open="(v) => !v && emit('close')">
        <DialogContent class="max-w-md">
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
            </DialogHeader>
            <div class="space-y-3 text-sm">
                <div v-if="presets?.length" class="flex flex-wrap gap-2">
                    <button
                        v-for="p in presets"
                        :key="p"
                        type="button"
                        class="rounded-full border px-3 py-1"
                        @click="value = p"
                    >
                        {{ p }}
                    </button>
                </div>
                <textarea
                    v-model="value"
                    v-focus
                    rows="3"
                    maxlength="500"
                    class="w-full rounded border p-2"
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
                        type="button"
                        :disabled="!value.trim()"
                        class="rounded bg-teal-700 px-4 py-2 text-white disabled:opacity-50"
                        @click="emit('submit', value.trim())"
                    >
                        {{ t('board.send') }}
                    </button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
