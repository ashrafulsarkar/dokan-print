<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useFeature } from '@/composables/useFeature';
import { localDigits } from '@/i18n';
import dashboard from '@/routes/dashboard';

interface SavedPhoto {
    id: number;
    preset: string | null;
    default_copies: number;
    thumb_url: string;
    saved_at: string;
    expires_at: string;
}

/** সংরক্ষিত ছবি (§8.11): mobile number → kept photos → "আবার প্রিন্ট". */
const can = useFeature();
const props = defineProps<{
    phone: string | null;
    searched: boolean;
    photos: SavedPhoto[];
    days: number;
}>();
const { t, locale } = useI18n();
const phone = ref(props.phone ?? '');
const chosen = reactive<Record<number, number>>({});
const busy = ref(false);

const date = (iso: string) =>
    new Date(iso).toLocaleDateString(locale.value === 'bn' ? 'bn-BD' : 'en-GB');

function search() {
    router.get(
        dashboard.savedPhotos().url,
        { phone: phone.value },
        { preserveState: false, replace: true },
    );
}

function toggle(p: SavedPhoto) {
    if (chosen[p.id]) {
        delete chosen[p.id];
    } else {
        chosen[p.id] = p.default_copies;
    }
}

function reprint() {
    busy.value = true;
    router.post(
        dashboard.savedPhotos.reprint().url,
        {
            photos: Object.entries(chosen).map(([id, copies]) => ({
                id: Number(id),
                copies,
            })),
        },
        { onFinish: () => (busy.value = false) },
    );
}

function remove(p: SavedPhoto) {
    if (confirm(t('saved.confirm_delete'))) {
        router.delete(dashboard.savedPhotos.destroy(p.id).url, {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <Head :title="t('saved.title')" />
    <div class="space-y-4 p-4">
        <h1 class="text-xl font-semibold">{{ t('saved.title') }}</h1>
        <p class="max-w-2xl text-sm text-slate-600">
            {{ t('saved.intro', { n: localDigits(days) }) }}
        </p>
        <form class="flex max-w-md gap-2" @submit.prevent="search">
            <input
                v-model="phone"
                v-focus
                inputmode="tel"
                required
                class="flex-1 rounded border px-3 py-2"
                :placeholder="t('saved.phone_placeholder')"
                data-test="saved-phone"
            />
            <button type="submit" class="rounded bg-teal-700 px-4 text-white">
                {{ t('common.search') }}
            </button>
        </form>

        <p v-if="searched && !photos.length" class="text-slate-500">
            {{ t('saved.none') }}
        </p>

        <div v-if="photos.length" class="flex flex-wrap gap-3">
            <div
                v-for="p in photos"
                :key="p.id"
                class="w-40 rounded-lg border p-2 text-sm"
                :class="
                    chosen[p.id] ? 'border-teal-600 ring-2 ring-teal-600' : ''
                "
                :data-test="'saved-' + p.id"
            >
                <button type="button" class="block w-full" @click="toggle(p)">
                    <img
                        :src="p.thumb_url"
                        alt=""
                        class="mx-auto h-36 object-contain"
                        loading="lazy"
                    />
                </button>
                <p class="mt-1 font-medium">{{ p.preset }}</p>
                <p class="text-xs text-slate-500">
                    {{ date(p.saved_at) }} ·
                    {{ t('saved.until', { date: date(p.expires_at) }) }}
                </p>
                <div class="mt-1 flex items-center gap-1">
                    <template v-if="chosen[p.id]">
                        <input
                            v-model.number="chosen[p.id]"
                            type="number"
                            min="1"
                            max="100"
                            class="w-14 rounded border px-1"
                        />
                        <span class="text-xs">{{ t('common.copies') }}</span>
                    </template>
                    <button
                        v-else
                        type="button"
                        class="rounded border px-2 text-xs"
                        @click="toggle(p)"
                    >
                        {{ t('saved.choose') }}
                    </button>
                    <button
                        type="button"
                        class="ml-auto text-slate-400"
                        :title="t('common.remove')"
                        @click="remove(p)"
                    >
                        ✕
                    </button>
                </div>
            </div>
        </div>

        <button
            v-if="Object.keys(chosen).length && can('saved_photos')"
            type="button"
            :disabled="busy"
            class="rounded bg-teal-700 px-5 py-2 text-white disabled:opacity-50"
            data-test="saved-reprint"
            @click="reprint"
        >
            🖨
            {{
                t('saved.reprint', {
                    n: localDigits(Object.keys(chosen).length),
                })
            }}
        </button>
    </div>
</template>
