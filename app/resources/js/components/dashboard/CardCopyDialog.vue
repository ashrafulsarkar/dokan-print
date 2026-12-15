<script setup lang="ts">
import { IdCard } from '@lucide/vue';
import { router } from '@inertiajs/vue3';
import { computed, markRaw, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { detectCorners, loadOpenCv, warpCard } from '@/lib/cardDetect';
import { clampPoint, isPage, jpegQuality, sourceMax } from '@/lib/cardGeometry';
import type { Pt } from '@/lib/cardGeometry';
import dashboard from '@/routes/dashboard';
import type { BoardItem, BoardOrder } from '@/types/dokan';

/**
 * NID / card copy (§7.1): the card's corners are found here, in the shop's browser, with
 * OpenCV.js; the shop drags any corner that is off; the straightened sides go to the server,
 * which lays them out at 85.6 × 54 mm on an A4 page. A birth certificate is one photo that
 * fills the A4 page, so it is offered only when a single photo is chosen.
 */
const props = defineProps<{ order: BoardOrder; items: BoardItem[] }>();
const emit = defineEmits<{ close: [] }>();
const { t } = useI18n();

interface Side {
    item: BoardItem;
    source: HTMLCanvasElement | null;
    sourceUrl: string | null;
    corners: [Pt, Pt, Pt, Pt] | null;
    preview: string | null;
}

const sides = reactive<Side[]>(
    props.items.map((item) => ({
        item,
        source: null,
        sourceUrl: null,
        corners: null,
        preview: null,
    })),
);
const kind = ref('nid');
const state = ref<'loading' | 'ready' | 'saving' | 'failed'>('loading');
// eslint-disable-next-line @typescript-eslint/no-explicit-any
let cv: any = null;

const VIEW = 520;
const viewSize = (s: Side) => {
    const src = s.source!;
    const k = Math.min(1, VIEW / Math.max(src.width, src.height));

    return { w: src.width * k, h: src.height * k, k };
};

async function loadImage(url: string): Promise<HTMLCanvasElement> {
    const blob = await (
        await fetch(url, { credentials: 'same-origin' })
    ).blob();
    const bitmap = await createImageBitmap(blob, {
        imageOrientation: 'from-image',
    });
    const k = Math.min(
        1,
        sourceMax(kind.value) / Math.max(bitmap.width, bitmap.height),
    );
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * k);
    canvas.height = Math.round(bitmap.height * k);
    canvas
        .getContext('2d')!
        .drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();

    return canvas;
}

function refreshPreview(side: Side) {
    if (cv && side.source && side.corners) {
        side.preview = warpCard(
            cv,
            side.source,
            side.corners,
            kind.value,
        ).toDataURL('image/jpeg', 0.8);
    }
}

async function prepare() {
    state.value = 'loading';

    try {
        if ('serviceWorker' in navigator) {
            void navigator.serviceWorker.register('/sw.js').catch(() => {});
        }

        [cv] = await Promise.all([
            loadOpenCv(),
            ...sides.map(async (s) => {
                // Canvases stay out of Vue's proxies: OpenCV reads them directly.
                s.source = markRaw(
                    await loadImage(
                        (s.item.urls.original ?? s.item.urls.thumb)!,
                    ),
                );
                s.sourceUrl = s.source.toDataURL('image/jpeg', 0.7);
            }),
        ]);

        for (const side of sides) {
            side.corners = detectCorners(cv, side.source!, kind.value);
            refreshPreview(side);
        }

        state.value = 'ready';
    } catch (e) {
        console.warn('[card copy]', e);
        state.value = 'failed';
    }
}

onMounted(prepare);
// A page needs a sharper picture and another shape than a card: read the photo again.
watch(() => isPage(kind.value), prepare);

// Dragging a corner handle.
const drag = ref<{ side: number; corner: number } | null>(null);

function onPointerDown(e: PointerEvent, side: number, corner: number) {
    (e.target as Element).setPointerCapture(e.pointerId);
    drag.value = { side, corner };
}

function onPointerMove(e: PointerEvent, sideIndex: number) {
    if (!drag.value || drag.value.side !== sideIndex) {
        return;
    }

    const side = sides[sideIndex];
    const svg = (e.currentTarget as SVGElement).getBoundingClientRect();
    const { k } = viewSize(side);
    const p = clampPoint(
        { x: (e.clientX - svg.left) / k, y: (e.clientY - svg.top) / k },
        side.source!.width,
        side.source!.height,
    );
    side.corners![drag.value.corner] = p;
}

function onPointerUp(sideIndex: number) {
    if (drag.value?.side === sideIndex) {
        refreshPreview(sides[sideIndex]);
    }

    drag.value = null;
}

function swap() {
    sides.reverse();
}

const canSave = computed(
    () => state.value === 'ready' && sides.every((s) => s.corners),
);

async function save() {
    state.value = 'saving';

    const files = await Promise.all(
        sides.map(
            (s) =>
                new Promise<File>((resolve, reject) =>
                    warpCard(cv, s.source!, s.corners!, kind.value).toBlob(
                        (b) =>
                            b
                                ? resolve(
                                      new File([b], 'card.jpg', {
                                          type: 'image/jpeg',
                                      }),
                                  )
                                : reject(new Error('encode')),
                        'image/jpeg',
                        jpegQuality(kind.value),
                    ),
                ),
        ),
    );

    router.post(
        dashboard.orders.cardCopy(props.order.id).url,
        {
            front: files[0],
            back: files[1] ?? null,
            items: sides.map((s) => s.item.id),
            kind: kind.value,
        },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => emit('close'),
            onError: () => (state.value = 'ready'),
        },
    );
}
</script>

<template>
    <Dialog :open="true" @update:open="(v) => !v && emit('close')">
        <DialogContent
            class="max-h-[95vh] overflow-y-auto sm:max-w-5xl"
            data-test="card-dialog"
        >
            <DialogHeader>
                <DialogTitle
                    ><IdCard
                        class="mr-1 inline size-[1.2em] align-[-0.2em] text-teal-700 dark:text-teal-300"
                        aria-hidden="true"
                    />{{ t('nid.title') }}</DialogTitle
                >
            </DialogHeader>

            <p
                v-if="state === 'loading'"
                class="py-10 text-center text-sm text-slate-500"
            >
                {{ t('nid.loading') }}
            </p>
            <p
                v-else-if="state === 'failed'"
                class="rounded bg-red-50 p-3 text-sm text-red-800"
            >
                {{ t('nid.failed') }}
            </p>

            <div v-else class="space-y-3 text-sm">
                <p class="text-slate-600">
                    {{ t(isPage(kind) ? 'card.hint_page' : 'nid.hint') }}
                </p>
                <div class="grid gap-4 md:grid-cols-2">
                    <div
                        v-for="(side, si) in sides"
                        :key="side.item.id"
                        class="space-y-2"
                    >
                        <p class="font-medium">
                            {{
                                isPage(kind)
                                    ? t('card.page_single')
                                    : si === 0
                                      ? t('nid.front')
                                      : t('nid.back')
                            }}
                        </p>
                        <div
                            v-if="side.source && side.corners"
                            class="relative inline-block touch-none select-none"
                            :style="{
                                width: viewSize(side).w + 'px',
                                height: viewSize(side).h + 'px',
                            }"
                        >
                            <img
                                :src="side.sourceUrl ?? ''"
                                alt=""
                                class="absolute inset-0 size-full"
                                draggable="false"
                            />
                            <svg
                                class="absolute inset-0 size-full"
                                @pointermove="onPointerMove($event, si)"
                                @pointerup="onPointerUp(si)"
                            >
                                <polygon
                                    :points="
                                        side.corners
                                            .map(
                                                (p) =>
                                                    `${p.x * viewSize(side).k},${p.y * viewSize(side).k}`,
                                            )
                                            .join(' ')
                                    "
                                    class="fill-indigo-500/15 stroke-indigo-600"
                                    stroke-width="2"
                                />
                                <circle
                                    v-for="(p, ci) in side.corners"
                                    :key="ci"
                                    :cx="p.x * viewSize(side).k"
                                    :cy="p.y * viewSize(side).k"
                                    r="11"
                                    class="cursor-grab fill-white stroke-indigo-700"
                                    stroke-width="3"
                                    :data-test="`corner-${si}-${ci}`"
                                    @pointerdown="onPointerDown($event, si, ci)"
                                />
                            </svg>
                        </div>
                        <img
                            v-if="side.preview"
                            :src="side.preview"
                            alt=""
                            class="w-full max-w-sm rounded border"
                            :data-test="'card-preview-' + si"
                        />
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 border-t pt-3">
                    <select
                        v-model="kind"
                        class="h-9 rounded-md border px-3 text-sm"
                        data-test="card-kind"
                    >
                        <option
                            v-for="k in ['nid', 'birth', 'student', 'license']"
                            :key="k"
                            :value="k"
                            :disabled="isPage(k) && sides.length > 1"
                        >
                            {{ t('nid.kinds.' + k) }}
                            <template v-if="isPage(k) && sides.length > 1">
                                {{ t('nid.one_photo') }}
                            </template>
                        </option>
                    </select>
                    <button
                        v-if="sides.length === 2"
                        type="button"
                        class="rounded border px-3 py-1.5"
                        @click="swap"
                    >
                        ⇄ {{ t('nid.swap') }}
                    </button>
                    <span class="flex-1" />
                    <button
                        type="button"
                        class="rounded border px-3 py-1.5"
                        @click="emit('close')"
                    >
                        {{ t('common.cancel') }}
                    </button>
                    <button
                        type="button"
                        :disabled="!canSave"
                        class="rounded bg-indigo-700 px-4 py-1.5 text-white disabled:opacity-50"
                        data-test="card-save"
                        @click="save"
                    >
                        {{
                            state === 'saving' ? t('nid.saving') : t('nid.save')
                        }}
                    </button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
