<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { localDigits } from '@/i18n';
import { photoEngine } from '@/photo-engine';
import type { Progress } from '@/photo-engine';

/**
 * The first time a shop's PC opens the board it downloads the background-removal model
 * (~114 MB). Photos wait for it, so the shop sees how far it is.
 */
const { t } = useI18n();
const progress = ref<Progress | null>(null);
let stop: (() => void) | null = null;

onMounted(() => {
    stop = photoEngine().onDownload((p) => (progress.value = p));
});
onBeforeUnmount(() => stop?.());

const percent = computed(() => {
    const p = progress.value;

    return p?.total ? Math.floor((p.loaded / p.total) * 100) : null;
});
const done = computed(() => percent.value === 100);
const mb = (bytes: number) => localDigits(Math.round(bytes / 1_000_000));
</script>

<template>
    <div
        v-if="progress"
        class="space-y-1.5 rounded-lg bg-sky-50 p-3 text-sm text-sky-900 dark:bg-sky-950/40 dark:text-sky-100"
        data-test="photo-model-progress"
    >
        <div class="flex flex-wrap items-baseline justify-between gap-x-3">
            <span class="font-semibold">{{
                done ? t('photo.model_preparing') : t('photo.model_downloading')
            }}</span>
            <span v-if="percent !== null && !done" class="tabular-nums">
                {{ localDigits(percent) }}%
                <span class="text-xs opacity-75"
                    >({{ mb(progress.loaded) }} /
                    {{ mb(progress.total) }} MB)</span
                >
            </span>
            <span v-else-if="!done" class="tabular-nums"
                >{{ mb(progress.loaded) }} MB</span
            >
        </div>
        <div
            class="h-2 overflow-hidden rounded-full bg-sky-200 dark:bg-sky-900"
            role="progressbar"
            aria-valuemin="0"
            aria-valuemax="100"
            :aria-valuenow="percent ?? undefined"
            :aria-label="t('photo.model_downloading')"
        >
            <div
                class="h-full rounded-full bg-teal-600 transition-[width] duration-200"
                :class="{ 'animate-pulse': percent === null || done }"
                :style="{ width: (percent ?? 100) + '%' }"
            />
        </div>
        <p class="text-xs opacity-80">{{ t('photo.model_once') }}</p>
    </div>
</template>
