<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    shallowRef,
    watch,
} from 'vue';
import { useI18n } from 'vue-i18n';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { decodable } from '@/lib/pdfTools';
import { ENGINE_VERSION, render, renderJpeg } from '@/photo-engine';
import { canvasToBlob, drawScaled } from '@/photo-engine/canvas';
import { centredCropBox, fitWithin } from '@/photo-engine/geometry';
import dashboard from '@/routes/dashboard';
import type { BoardItem, PhotoParams, PresetRules } from '@/types/dokan';

/**
 * Shop photo editor (§6.3). Works in the same coordinate model as the Photo Engine
 * (crop box in the rotated frame of the straightened image) and uses the same render
 * function, so what the shop sees here is exactly what prints.
 */
const props = defineProps<{ item: BoardItem; presets: PresetRules[] }>();
const emit = defineEmits<{ close: [] }>();
const { t } = useI18n();

type Source = CanvasImageSource & { width: number; height: number };

const preset = computed<PresetRules | undefined>(
    () =>
        props.presets.find((p) => p.id === props.item.preset_id) ??
        props.presets[0],
);
const source = shallowRef<Source | null>(null);
const mask = shallowRef<Source | null>(null);
const params = ref<PhotoParams | null>(null);
const initial = ref<PhotoParams | null>(null);
const sendStraightened = ref(false);
const loading = ref(true);
const failed = ref(false);
const saving = ref(false);
const guides = ref(true);
const canvas = ref<HTMLCanvasElement | null>(null);

const DISPLAY_W = 300;
const displayH = computed(() =>
    preset.value
        ? Math.round(
              (DISPLAY_W * preset.value.height_px) / preset.value.width_px,
          )
        : 385,
);
const backgrounds = computed(() =>
    Array.from(
        new Set([
            preset.value?.background ?? '#ffffff',
            '#ffffff',
            '#dbeafe',
            '#e5e7eb',
        ]),
    ),
);

async function loadBitmap(url: string): Promise<ImageBitmap> {
    const blob = await decodable(
        await (await fetch(url, { credentials: 'same-origin' })).blob(),
    );

    return createImageBitmap(blob, { imageOrientation: 'from-image' });
}

onMounted(async () => {
    try {
        const p = preset.value!;
        const url = props.item.urls.straightened ?? props.item.urls.original;
        const usable =
            props.item.photo_params &&
            props.item.photo_params.preset_id === p.id;

        if (!url) {
            throw new Error('no file');
        }

        let img: Source = await loadBitmap(url);

        if (!props.item.urls.straightened || !usable) {
            // Unprocessed upload: straighten (EXIF) and resize like the engine does,
            // then send that image along so the crop box refers to it.
            const size = fitWithin(img.width, img.height, 2400);
            img = drawScaled(img, size.w, size.h) as Source;
            sendStraightened.value = true;
        } else if (props.item.urls.mask) {
            mask.value = await loadBitmap(props.item.urls.mask).catch(
                () => null,
            );
        }

        source.value = img;
        params.value = usable
            ? {
                  ...props.item.photo_params!,
                  crop_box: { ...props.item.photo_params!.crop_box },
              }
            : {
                  crop_box: centredCropBox(img.width, img.height, p),
                  rotation: 0,
                  background: p.background ?? '#ffffff',
                  brightness: 0,
                  contrast: 0,
                  saturation: 0,
                  auto: false,
                  engine_version: ENGINE_VERSION,
                  preset_id: p.id,
              };
        initial.value = JSON.parse(JSON.stringify(params.value));
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
});

// --- live preview -----------------------------------------------------------------
let frame = 0;

function draw() {
    cancelAnimationFrame(frame);
    frame = requestAnimationFrame(() => {
        if (!canvas.value || !source.value || !params.value || !preset.value) {
            return;
        }

        const out = render(
            source.value,
            params.value.background ? mask.value : null,
            params.value,
            preset.value,
        );
        const ctx = canvas.value.getContext('2d')!;
        ctx.clearRect(0, 0, canvas.value.width, canvas.value.height);
        ctx.drawImage(
            out as CanvasImageSource,
            0,
            0,
            canvas.value.width,
            canvas.value.height,
        );

        if (guides.value) {
            drawGuides(
                ctx,
                canvas.value.width,
                canvas.value.height,
                preset.value,
            );
        }
    });
}

/** Head-size and eye-line guides from the preset rules. */
function drawGuides(
    ctx: CanvasRenderingContext2D,
    w: number,
    h: number,
    p: PresetRules,
) {
    const headH = h * p.head_height_ratio;
    const eyeY = h * p.eye_line_ratio;
    const top = Math.max(4, eyeY - headH * 0.47);
    ctx.save();
    ctx.strokeStyle = 'rgba(13,148,136,0.9)';
    ctx.setLineDash([6, 4]);
    ctx.lineWidth = 1.5;
    ctx.beginPath();
    ctx.ellipse(
        w / 2,
        top + headH / 2,
        headH * 0.36,
        headH / 2,
        0,
        0,
        Math.PI * 2,
    );
    ctx.moveTo(0, eyeY);
    ctx.lineTo(w, eyeY);
    ctx.moveTo(w / 2, 0);
    ctx.lineTo(w / 2, h);
    ctx.stroke();
    ctx.restore();
}

watch([params, guides, source], draw, { deep: true });

// --- interactions ----------------------------------------------------------------
let drag: { x: number; y: number } | null = null;

function onPointerDown(e: PointerEvent) {
    drag = { x: e.clientX, y: e.clientY };
    (e.target as HTMLElement).setPointerCapture(e.pointerId);
}

function onPointerMove(e: PointerEvent) {
    if (!drag || !params.value) {
        return;
    }
    const box = params.value.crop_box;
    const scale = box.w / DISPLAY_W;
    box.x -= (e.clientX - drag.x) * scale;
    box.y -= (e.clientY - drag.y) * scale;
    drag = { x: e.clientX, y: e.clientY };
}

function onPointerUp() {
    drag = null;
}

function zoom(factor: number) {
    if (!params.value || !source.value) {
        return;
    }
    const box = params.value.crop_box;
    const maxW = source.value.width * 2;
    const w = Math.min(maxW, Math.max(32, box.w / factor));
    const h = (w * box.h) / box.w;
    const cx = box.x + box.w / 2;
    const cy = box.y + box.h / 2;
    Object.assign(box, { x: cx - w / 2, y: cy - h / 2, w, h });
}

function onWheel(e: WheelEvent) {
    zoom(e.deltaY < 0 ? 1.05 : 1 / 1.05);
}

function rotate90() {
    if (params.value) {
        let r = params.value.rotation + 90;
        if (r > 180) {
            r -= 360;
        }
        params.value.rotation = r;
    }
}

function reset() {
    if (initial.value) {
        params.value = JSON.parse(JSON.stringify(initial.value));
    }
}

async function save(print: boolean) {
    if (!params.value || !source.value || !preset.value || saving.value) {
        return;
    }
    saving.value = true;

    const p: PhotoParams = {
        ...params.value,
        auto: false,
        engine_version: ENGINE_VERSION,
        preset_id: preset.value.id,
    };
    const final = await renderJpeg(
        source.value,
        p.background ? mask.value : null,
        p,
        preset.value,
    );
    const data: Record<string, File | string | boolean> = {
        final: new File([final], 'final.jpg', { type: 'image/jpeg' }),
        photo_params: JSON.stringify(p),
        print,
    };

    if (sendStraightened.value) {
        const blob = await canvasToBlob(
            source.value as OffscreenCanvas | HTMLCanvasElement,
            'image/jpeg',
            0.92,
        );
        data.straightened = new File([blob], 'straightened.jpg', {
            type: 'image/jpeg',
        });
    }

    router.post(dashboard.items.photo(props.item.id).url, data, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onFinish: () => (saving.value = false),
    });
}

function onKey(e: KeyboardEvent) {
    const tag = (e.target as HTMLElement)?.tagName;
    if (tag === 'INPUT' || tag === 'TEXTAREA') {
        return;
    }
    if (e.key === 'Enter') {
        e.preventDefault();
        void save(false);
    } else if (e.key === 'r' || e.key === 'R') {
        rotate90();
    }
}

onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);
    cancelAnimationFrame(frame);
});
</script>

<template>
    <Dialog :open="true" @update:open="(v) => !v && emit('close')">
        <DialogContent class="sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle
                    >{{ t('photo.title') }} — {{ preset?.name }}</DialogTitle
                >
            </DialogHeader>

            <p v-if="loading" class="py-10 text-center text-slate-500">
                {{ t('common.loading') }}
            </p>
            <p v-else-if="failed" class="py-10 text-center text-red-700">
                {{ t('common.error') }}
            </p>
            <div
                v-else-if="params"
                class="flex flex-col gap-6 md:flex-row"
                data-test="photo-editor"
            >
                <div class="mx-auto shrink-0">
                    <canvas
                        ref="canvas"
                        :width="DISPLAY_W"
                        :height="displayH"
                        class="cursor-move touch-none rounded border bg-[repeating-conic-gradient(#eee_0_25%,#fff_0_50%)] bg-[length:16px_16px]"
                        @pointerdown="onPointerDown"
                        @pointermove="onPointerMove"
                        @pointerup="onPointerUp"
                        @pointercancel="onPointerUp"
                        @wheel.prevent="onWheel"
                    />
                    <label
                        class="mt-2 flex items-center gap-2 text-xs text-slate-500"
                    >
                        <input v-model="guides" type="checkbox" />
                        {{ t('photo.guides') }}
                    </label>
                </div>
                <div class="flex-1 space-y-4 text-sm">
                    <div class="flex items-center gap-2">
                        <span class="w-24">{{ t('photo.zoom') }}</span>
                        <button
                            type="button"
                            class="size-8 rounded border"
                            @click="zoom(1 / 1.1)"
                        >
                            −
                        </button>
                        <button
                            type="button"
                            class="size-8 rounded border"
                            @click="zoom(1.1)"
                        >
                            +
                        </button>
                        <button
                            type="button"
                            class="ml-auto rounded border px-3 py-1"
                            @click="rotate90"
                        >
                            ↻ 90°
                        </button>
                    </div>
                    <label class="flex items-center gap-2">
                        <span class="w-24">{{ t('photo.rotate') }}</span>
                        <input
                            v-model.number="params.rotation"
                            type="range"
                            min="-180"
                            max="180"
                            step="0.5"
                            class="flex-1"
                        />
                        <span class="w-12 text-right"
                            >{{ params.rotation }}°</span
                        >
                    </label>
                    <div class="flex items-center gap-2">
                        <span class="w-24">{{ t('photo.background') }}</span>
                        <button
                            v-for="bg in backgrounds"
                            :key="bg"
                            type="button"
                            class="size-8 rounded-full border-2"
                            :class="
                                params.background === bg
                                    ? 'border-teal-700'
                                    : 'border-slate-200'
                            "
                            :style="{ background: bg }"
                            @click="params.background = bg"
                        />
                        <button
                            type="button"
                            class="rounded border px-2 py-1 text-xs"
                            :class="
                                params.background === null
                                    ? 'border-teal-700'
                                    : ''
                            "
                            @click="params.background = null"
                        >
                            {{ t('photo.original') }}
                        </button>
                    </div>
                    <label
                        v-for="key in [
                            'brightness',
                            'contrast',
                            'saturation',
                        ] as const"
                        :key="key"
                        class="flex items-center gap-2"
                    >
                        <span class="w-24">{{ t('photo.' + key) }}</span>
                        <input
                            v-model.number="params[key]"
                            type="range"
                            min="-100"
                            max="100"
                            class="flex-1"
                        />
                        <span class="w-12 text-right">{{ params[key] }}</span>
                    </label>
                    <p class="text-xs text-slate-500">{{ t('photo.keys') }}</p>
                    <div class="flex flex-wrap gap-2 pt-2">
                        <button
                            type="button"
                            class="rounded border px-3 py-2"
                            @click="reset"
                        >
                            {{ t('photo.reset') }}
                        </button>
                        <button
                            type="button"
                            class="rounded border px-3 py-2"
                            @click="emit('close')"
                        >
                            {{ t('common.cancel') }}
                        </button>
                        <button
                            type="button"
                            :disabled="saving"
                            class="rounded bg-slate-800 px-4 py-2 text-white disabled:opacity-50"
                            @click="save(false)"
                        >
                            {{ t('photo.save') }}
                        </button>
                        <button
                            type="button"
                            :disabled="saving"
                            class="rounded bg-teal-700 px-4 py-2 text-white disabled:opacity-50"
                            data-test="save-print"
                            @click="save(true)"
                        >
                            {{ t('photo.save_print') }}
                        </button>
                    </div>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
