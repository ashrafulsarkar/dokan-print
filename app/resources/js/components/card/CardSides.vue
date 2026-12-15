<script setup lang="ts">
import { computed, markRaw, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Pt } from '@/lib/cardGeometry';
import { clampPoint, docPx, fallbackCorners } from '@/lib/cardGeometry';
import { warpCanvas } from '@/lib/cardWarp';

/**
 * Front and back of an ID card: take or pick a photo, place the four corners, see the
 * straightened card. The straightening is plain JavaScript (no OpenCV), so it also runs on
 * customers' phones; the shop's page can pass `detect` to find the corners by itself.
 */
const props = defineProps<{
    detect?: (canvas: HTMLCanvasElement) => Promise<[Pt, Pt, Pt, Pt] | null>;
    /** nid, birth, student, license or passport: sets the output size and labels. */
    kind?: string;
}>();
const { t } = useI18n();
const passport = computed(() => props.kind === 'passport');
const out = computed(() => docPx(props.kind ?? 'nid'));

interface Side {
    source: HTMLCanvasElement | null;
    url: string | null;
    corners: [Pt, Pt, Pt, Pt] | null;
    preview: string | null;
    busy: boolean;
    error: boolean;
}

const blank = (): Side => ({
    source: null,
    url: null,
    corners: null,
    preview: null,
    busy: false,
    error: false,
});
const sides = reactive<[Side, Side]>([blank(), blank()]);
const boxes = ref<(HTMLElement | null)[]>([null, null]);
const widths = reactive([0, 0]);
let observer: ResizeObserver | null = null;

function observe(el: Element | null, i: number) {
    boxes.value[i] = el as HTMLElement | null;

    if (!el) {
        return;
    }

    observer ??= new ResizeObserver((entries) => {
        for (const e of entries) {
            const idx = boxes.value.indexOf(e.target as HTMLElement);

            if (idx >= 0) {
                widths[idx] = e.contentRect.width;
            }
        }
    });
    observer.observe(el);
}

onBeforeUnmount(() => observer?.disconnect());

/** Display scale: the photo fills the box width. */
const scale = (i: number) =>
    sides[i].source && widths[i] ? widths[i] / sides[i].source!.width : 0;

async function toCanvas(file: File): Promise<HTMLCanvasElement> {
    const bitmap = await createImageBitmap(file, {
        imageOrientation: 'from-image',
    });
    const k = Math.min(1, 2000 / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * k);
    canvas.height = Math.round(bitmap.height * k);
    canvas
        .getContext('2d', { willReadFrequently: true })!
        .drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();

    return canvas;
}

function refreshPreview(i: number) {
    const s = sides[i];

    if (s.source && s.corners) {
        // A small preview while editing; the full 300 DPI image is made when sending.
        const w = 428;
        const h = Math.round((w * out.value.h) / out.value.w);
        s.preview = warpCanvas(s.source, s.corners, w, h).toDataURL(
            'image/jpeg',
            0.8,
        );
    }
}

async function pick(i: number, e: Event) {
    const input = e.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (!file) {
        return;
    }

    const s = sides[i];
    s.busy = true;
    s.error = false;

    try {
        // Canvases stay out of Vue's proxies.
        s.source = markRaw(await toCanvas(file));
        s.url = s.source.toDataURL('image/jpeg', 0.7);
        s.corners =
            (props.detect
                ? await props.detect(s.source).catch(() => null)
                : null) ??
            fallbackCorners(
                s.source.width,
                s.source.height,
                out.value.w / out.value.h,
            );
        refreshPreview(i);
    } catch (err) {
        console.warn('[card]', err);
        Object.assign(s, blank(), { error: true });
    } finally {
        s.busy = false;
    }
}

function clear(i: number) {
    Object.assign(sides[i], blank());
}

function swap() {
    const [a, b] = [{ ...sides[0] }, { ...sides[1] }];
    Object.assign(sides[0], b);
    Object.assign(sides[1], a);
}

// Dragging a corner handle (mouse or finger).
const drag = ref<{ side: number; corner: number } | null>(null);

function onDown(e: PointerEvent, side: number, corner: number) {
    (e.target as Element).setPointerCapture(e.pointerId);
    drag.value = { side, corner };
}

function onMove(e: PointerEvent, i: number) {
    if (!drag.value || drag.value.side !== i) {
        return;
    }

    const s = sides[i];
    const box = (e.currentTarget as SVGElement).getBoundingClientRect();
    const k = scale(i);
    s.corners![drag.value.corner] = clampPoint(
        { x: (e.clientX - box.left) / k, y: (e.clientY - box.top) / k },
        s.source!.width,
        s.source!.height,
    );
}

function onUp(i: number) {
    if (drag.value?.side === i) {
        refreshPreview(i);
    }

    drag.value = null;
}

function toFile(i: number): Promise<File | null> {
    const s = sides[i];

    if (!s.source || !s.corners) {
        return Promise.resolve(null);
    }

    return new Promise((resolve, reject) =>
        warpCanvas(s.source!, s.corners!, out.value.w, out.value.h).toBlob(
            (b) =>
                b
                    ? resolve(
                          new File([b], `card-${i}.jpg`, {
                              type: 'image/jpeg',
                          }),
                      )
                    : reject(new Error('encode')),
            'image/jpeg',
            0.92,
        ),
    );
}

/** The straightened sides at 300 DPI, front first (the back may be missing). */
async function files(): Promise<{ front: File | null; back: File | null }> {
    const [front, back] = await Promise.all([toFile(0), toFile(1)]);

    return { front, back };
}

// A different kind changes the size: redo the previews.
watch(out, () => {
    refreshPreview(0);
    refreshPreview(1);
});

function reset() {
    clear(0);
    clear(1);
}

const ready = () => !!sides[0].corners;

defineExpose({ files, reset, ready, sides });
</script>

<template>
    <div class="space-y-4">
        <div class="grid gap-4 md:grid-cols-2">
            <section
                v-for="(side, i) in sides"
                :key="i"
                class="space-y-2 rounded-xl border bg-white p-3 dark:bg-slate-900"
                :data-test="'card-side-' + i"
            >
                <div class="flex items-center justify-between gap-2">
                    <h3 class="font-semibold">
                        {{
                            passport
                                ? t(
                                      i === 0
                                          ? 'card.page_main'
                                          : 'card.page_other',
                                  )
                                : t(i === 0 ? 'card.front' : 'card.back')
                        }}
                        <span
                            v-if="i === 1"
                            class="text-xs font-normal text-slate-500"
                            >{{ t('card.back_optional') }}</span
                        >
                    </h3>
                    <button
                        v-if="side.source"
                        type="button"
                        class="text-sm text-slate-500 underline"
                        @click="clear(i)"
                    >
                        {{ t('card.remove') }}
                    </button>
                </div>

                <label
                    v-if="!side.source"
                    class="flex cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border-2 border-dashed border-teal-300 bg-teal-50/50 px-3 py-8 text-center text-teal-800 dark:border-teal-800 dark:bg-teal-950/30 dark:text-teal-200"
                >
                    <span class="text-3xl" aria-hidden="true">🪪</span>
                    <span class="font-semibold">{{
                        side.busy ? t('card.loading') : t('card.take')
                    }}</span>
                    <span class="text-xs text-slate-500">{{
                        t('card.take_hint')
                    }}</span>
                    <input
                        type="file"
                        accept="image/*"
                        capture="environment"
                        class="sr-only"
                        :data-test="'card-file-' + i"
                        @change="pick(i, $event)"
                    />
                </label>
                <p v-if="side.error" class="text-sm text-red-700">
                    {{ t('card.failed') }}
                </p>

                <template v-if="side.source && side.corners">
                    <p class="text-xs text-slate-500">{{ t('card.hint') }}</p>
                    <div
                        :ref="(el) => observe(el as Element | null, i)"
                        class="relative w-full touch-none select-none"
                        :style="{
                            aspectRatio: `${side.source.width} / ${side.source.height}`,
                        }"
                    >
                        <img
                            :src="side.url ?? ''"
                            alt=""
                            class="absolute inset-0 size-full rounded"
                            draggable="false"
                        />
                        <svg
                            v-if="scale(i)"
                            class="absolute inset-0 size-full overflow-visible"
                            @pointermove="onMove($event, i)"
                            @pointerup="onUp(i)"
                            @pointercancel="onUp(i)"
                        >
                            <polygon
                                :points="
                                    side.corners
                                        .map(
                                            (p) =>
                                                `${p.x * scale(i)},${p.y * scale(i)}`,
                                        )
                                        .join(' ')
                                "
                                class="fill-teal-500/15 stroke-teal-600"
                                stroke-width="2"
                            />
                            <circle
                                v-for="(p, ci) in side.corners"
                                :key="ci"
                                :cx="p.x * scale(i)"
                                :cy="p.y * scale(i)"
                                r="14"
                                class="cursor-grab fill-white/90 stroke-teal-700"
                                stroke-width="3"
                                :data-test="`corner-${i}-${ci}`"
                                @pointerdown="onDown($event, i, ci)"
                            />
                        </svg>
                    </div>
                    <div>
                        <p class="mb-1 text-xs font-medium text-slate-500">
                            {{ t('card.preview') }}
                        </p>
                        <img
                            v-if="side.preview"
                            :src="side.preview"
                            alt=""
                            class="w-full max-w-xs rounded border shadow-sm"
                            :data-test="'card-preview-' + i"
                        />
                    </div>
                </template>
            </section>
        </div>
        <button
            v-if="sides[0].source && sides[1].source"
            type="button"
            class="rounded-lg border px-3 py-1.5 text-sm"
            @click="swap"
        >
            ⇄ {{ t('nid.swap') }}
        </button>
    </div>
</template>
