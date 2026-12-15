<script setup lang="ts">
import { IdCard } from '@lucide/vue';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import CardSides from '@/components/card/CardSides.vue';
import { detectCorners, loadOpenCv } from '@/lib/cardDetect';
import { isPage } from '@/lib/cardGeometry';
import type { Pt } from '@/lib/cardGeometry';
import dashboard from '@/routes/dashboard';

/**
 * Card copy at the counter: the shop photographs or scans a walk-in customer's card. The
 * corners are found with OpenCV.js (dashboard only; kept by the service worker), the page
 * straightens both sides, and the result becomes a counter order, printed at once if asked.
 */
defineProps<{ counters: { id: number; name: string }[] }>();
const { t } = useI18n();

const kinds = ['nid', 'birth', 'student', 'license', 'passport'] as const;
const kind = ref<(typeof kinds)[number]>('nid');
const copies = ref(1);
const color = ref(false);
const name = ref('');
const phone = ref('');
const counterId = ref<number | null>(null);
const printNow = ref(true);
const errors = ref<Record<string, string>>({});
const sending = ref(false);
const loadingCv = ref(false);
const editor = ref<InstanceType<typeof CardSides> | null>(null);

async function detect(
    canvas: HTMLCanvasElement,
): Promise<[Pt, Pt, Pt, Pt] | null> {
    loadingCv.value = true;

    try {
        return detectCorners(await loadOpenCv(), canvas, kind.value);
    } catch (e) {
        // No OpenCV (offline, old browser): the shop places the corners by hand.
        console.warn('[card copy]', e);

        return null;
    } finally {
        loadingCv.value = false;
    }
}

async function send() {
    if (!editor.value?.ready()) {
        errors.value = {
            front: t(isPage(kind.value) ? 'card.need_page' : 'card.need_front'),
        };

        return;
    }

    sending.value = true;
    errors.value = {};
    const { front, back } = await editor.value.files();

    router.post(
        dashboard.cardCopy.store().url,
        {
            kind: kind.value,
            front,
            back,
            copies: copies.value || 1,
            color: color.value,
            name: name.value || null,
            phone: phone.value || null,
            counter_id: counterId.value,
            print_now: printNow.value,
        },
        {
            forceFormData: true,
            onError: (e) => (errors.value = e),
            onSuccess: () => {
                editor.value?.reset();
                name.value = '';
                phone.value = '';
                copies.value = 1;
            },
            onFinish: () => (sending.value = false),
        },
    );
}
</script>

<template>
    <Head :title="t('card.tool_title')" />
    <div class="max-w-4xl space-y-5 p-4">
        <div>
            <h1 class="text-xl font-semibold">
                <IdCard
                    class="mr-1 inline size-[1.2em] align-[-0.2em] text-teal-700 dark:text-teal-300"
                    aria-hidden="true"
                />{{ t('card.tool_title') }}
            </h1>
            <p class="text-sm text-slate-600 dark:text-slate-300">
                {{ t('card.tool_intro') }}
            </p>
        </div>

        <div class="flex flex-wrap gap-2" data-test="card-kinds">
            <button
                v-for="k in kinds"
                :key="k"
                type="button"
                class="rounded-full border px-3 py-1.5 text-sm"
                :class="
                    kind === k ? 'border-teal-700 bg-teal-700 text-white' : ''
                "
                @click="kind = k"
            >
                {{ t('nid.kinds.' + k) }}
            </button>
        </div>

        <p v-if="loadingCv" class="text-sm text-slate-500">
            {{ t('card.detect_loading') }}
        </p>
        <CardSides ref="editor" :detect="detect" :kind="kind" />
        <p class="text-xs text-slate-500">
            {{
                t(
                    isPage(kind)
                        ? 'card.a4_note_page'
                        : kind === 'passport'
                          ? 'card.a4_note_passport'
                          : 'card.a4_note',
                )
            }}
        </p>

        <section class="grid gap-3 rounded-xl border p-4 sm:grid-cols-2">
            <label class="block text-sm"
                >{{ t('card.name') }}
                <input
                    v-model="name"
                    maxlength="100"
                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                />
            </label>
            <label class="block text-sm"
                >{{ t('upload.phone') }}
                <input
                    v-model="phone"
                    type="tel"
                    inputmode="tel"
                    placeholder="01XXXXXXXXX"
                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                />
                <span v-if="errors.phone" class="text-xs text-red-700">{{
                    errors.phone
                }}</span>
            </label>
            <label class="block text-sm"
                >{{ t('card.copies') }}
                <input
                    v-model.number="copies"
                    type="number"
                    min="1"
                    max="50"
                    class="mt-1 block w-24 rounded-lg border p-2 dark:bg-slate-800"
                />
            </label>
            <div class="flex flex-col justify-end gap-2 text-sm">
                <label class="flex items-center gap-2">
                    <input v-model="color" type="checkbox" class="size-4" />
                    {{ t('card.color') }}
                </label>
                <label class="flex items-center gap-2">
                    <input
                        v-model="printNow"
                        type="checkbox"
                        class="size-4"
                        data-test="card-print-now"
                    />
                    {{ t('card.print_now') }}
                </label>
            </div>
            <div
                v-if="counters.length"
                class="flex flex-wrap gap-2 sm:col-span-2"
            >
                <button
                    v-for="c in counters"
                    :key="c.id"
                    type="button"
                    class="rounded-full border px-3 py-1 text-sm"
                    :class="
                        counterId === c.id
                            ? 'border-teal-700 bg-teal-700 text-white'
                            : ''
                    "
                    @click="counterId = counterId === c.id ? null : c.id"
                >
                    {{ c.name }}
                </button>
            </div>
        </section>

        <p
            v-if="Object.keys(errors).length"
            class="text-sm text-red-700"
            data-test="card-errors"
        >
            {{ Object.values(errors)[0] }}
        </p>
        <button
            type="button"
            class="rounded-xl bg-teal-700 px-6 py-3 font-semibold text-white disabled:opacity-50"
            :disabled="sending"
            data-test="card-make"
            @click="send"
        >
            {{ sending ? t('upload.submitting') : t('card.make') }}
        </button>
    </div>
</template>
