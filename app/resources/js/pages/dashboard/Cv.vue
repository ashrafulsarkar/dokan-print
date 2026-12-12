<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import CvForm from '@/components/cv/CvForm.vue';
import type { CvData } from '@/lib/cv';
import { cvFormData, emptyCv } from '@/lib/cv';
import dashboard from '@/routes/dashboard';

/** CV builder at the counter (Phase 5): the finished CV becomes a counter order. */
defineProps<{ counters: { id: number; name: string }[] }>();
const { t, locale } = useI18n();

const cv = ref<CvData>(emptyCv(locale.value === 'en' ? 'en' : 'bn'));
const photo = ref<File | null>(null);
const copies = ref(1);
const phone = ref('');
const counterId = ref<number | null>(null);
const errors = ref<Record<string, string>>({});
const sending = ref(false);
const form = ref<InstanceType<typeof CvForm> | null>(null);

function send() {
    if (!form.value) {
        return;
    }

    router.post(
        dashboard.cv.store().url,
        cvFormData(form.value.trimmed(), photo.value, {
            copies: copies.value,
            phone: phone.value,
            counter_id: counterId.value,
        }),
        {
            onStart: () => (sending.value = true),
            onFinish: () => (sending.value = false),
            onError: (e) => (errors.value = e),
        },
    );
}
</script>

<template>
    <Head :title="t('cv.page_title')" />
    <div class="max-w-2xl space-y-4 p-4">
        <h1 class="text-xl font-semibold">{{ t('cv.page_title') }}</h1>
        <CvForm
            ref="form"
            v-model="cv"
            v-model:photo="photo"
            :preview-url="dashboard.cv.preview().url"
            :errors="errors"
        />
        <section class="flex flex-wrap items-end gap-3 rounded-lg border p-3">
            <label class="text-sm"
                >{{ t('cv.copies') }}
                <input
                    v-model.number="copies"
                    type="number"
                    min="1"
                    max="50"
                    class="mt-1 block w-24 rounded border p-2"
                />
            </label>
            <label class="text-sm"
                >{{ t('upload.phone') }}
                <input
                    v-model="phone"
                    type="tel"
                    class="mt-1 block rounded border p-2"
                />
            </label>
            <label v-if="counters.length" class="text-sm"
                >{{ t('counters.move') }}
                <select
                    v-model="counterId"
                    class="mt-1 block rounded border p-2"
                >
                    <option :value="null">{{ t('counters.any') }}</option>
                    <option v-for="c in counters" :key="c.id" :value="c.id">
                        {{ c.name }}
                    </option>
                </select>
            </label>
        </section>
        <p v-if="Object.keys(errors).length" class="text-sm text-red-700">
            {{ Object.values(errors)[0] }}
        </p>
        <button
            type="button"
            class="rounded bg-teal-700 px-5 py-2 text-white disabled:opacity-50"
            :disabled="sending || !cv.name.trim()"
            data-test="cv-send"
            @click="send"
        >
            {{ t('cv.send_counter') }}
        </button>
    </div>
</template>
