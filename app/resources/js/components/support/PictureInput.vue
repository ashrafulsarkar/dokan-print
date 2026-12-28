<script setup lang="ts">
import { ImagePlus, X } from '@lucide/vue';
import { onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

/**
 * A picture or screenshot for a ticket. Phone photos are bigger than the server takes in one
 * request, so it is made smaller here first (HEIC becomes JPEG too).
 */
const file = defineModel<File | null>({ required: true });
const { t } = useI18n();
const preview = ref<string | null>(null);
const busy = ref(false);
const failed = ref(false);

function clearPreview() {
    if (preview.value) {
        URL.revokeObjectURL(preview.value);
    }

    preview.value = null;
}

watch(file, (value) => {
    clearPreview();

    if (value) {
        preview.value = URL.createObjectURL(value);
    }
});
onBeforeUnmount(clearPreview);

async function pick(event: Event) {
    const input = event.target as HTMLInputElement;
    const picked = input.files?.[0];
    input.value = '';

    if (!picked) {
        return;
    }

    busy.value = true;
    failed.value = false;

    try {
        const { toJpegBytes } = await import('@/lib/pdfTools');
        const bytes = await toJpegBytes(picked, 2000);
        file.value = new File(
            [bytes as Uint8Array<ArrayBuffer>],
            'picture.jpg',
            { type: 'image/jpeg' },
        );
    } catch {
        failed.value = true;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div>
        <div v-if="preview" class="relative inline-block">
            <img
                :src="preview"
                alt=""
                class="max-h-32 rounded-lg border"
                data-test="support-preview"
            />
            <button
                type="button"
                class="absolute -top-2 -right-2 rounded-full bg-slate-900 p-1.5 text-white"
                :aria-label="t('support.remove_image')"
                @click="file = null"
            >
                <X class="size-4" />
            </button>
        </div>
        <label
            v-else
            class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-dashed px-3 py-2 text-sm focus-within:ring-2 focus-within:ring-teal-600"
            :class="busy ? 'opacity-60' : ''"
        >
            <ImagePlus class="size-4" />
            {{ t('support.image') }}
            <input
                type="file"
                accept="image/*"
                class="sr-only"
                :disabled="busy"
                data-test="support-image"
                @change="pick"
            />
        </label>
        <p v-if="failed" class="mt-1 text-sm text-red-700">
            {{ t('support.image_failed') }}
        </p>
        <p v-else class="mt-1 text-xs text-slate-500">
            {{ t('support.privacy') }}
        </p>
    </div>
</template>
