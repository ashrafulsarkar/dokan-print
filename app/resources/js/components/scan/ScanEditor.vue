<script setup lang="ts">
import {
    ArrowLeft,
    ArrowRight,
    Crop,
    Loader2,
    Maximize,
    Plus,
    RotateCw,
    ScanSearch,
    SendHorizontal,
    Sparkles,
    Trash2,
    X,
} from "@lucide/vue";
import {
    computed,
    markRaw,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    shallowRef,
    triggerRef,
} from "vue";
import { useI18n } from "vue-i18n";
import { localDigits } from "@/i18n";
import type { Pt } from "@/lib/cardGeometry";
import { clampPoint } from "@/lib/cardGeometry";
import { warpCanvas } from "@/lib/cardWarp";
import { findPage } from "@/lib/pageFind";
import type { ScanFilter } from "@/lib/scanFilters";
import { applyFilter, pageSize, SCAN_FILTERS } from "@/lib/scanFilters";

/**
 * A phone scanner for paper (like CamScanner): each photo gets its four corners (found by
 * itself, then dragged if needed), a look (magic colour, original, grey, black and white)
 * and a turn; pages can be added, moved and removed. "Make PDF" hands back one straightened
 * JPEG per page, in order. All of it runs in the browser.
 */
const props = defineProps<{ files: File[] }>();
const emit = defineEmits<{ done: [files: File[]]; cancel: [] }>();
const { t } = useI18n();

interface Page {
    id: number;
    /** The photo at up to 2400 px, for the final pages. */
    source: HTMLCanvasElement;
    /** A smaller copy, for the quick previews while editing. */
    view: HTMLCanvasElement;
    url: string;
    corners: [Pt, Pt, Pt, Pt];
    turn: number;
    filter: ScanFilter;
    preview: string;
}

const pages = shallowRef<Page[]>([]);
const current = ref(0);
const view = ref<"crop" | "look">("look");
const loading = ref(0);
const making = ref(false);
const failed = ref(false);
let nextId = 1;

const page = computed<Page | undefined>(() => pages.value[current.value]);
const changed = () => triggerRef(pages);

onMounted(() => void addFiles(props.files));

async function toCanvas(file: File): Promise<HTMLCanvasElement> {
    const bitmap = await createImageBitmap(file, {
        imageOrientation: "from-image",
    });
    const k = Math.min(1, 2400 / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement("canvas");
    canvas.width = Math.round(bitmap.width * k);
    canvas.height = Math.round(bitmap.height * k);
    canvas
        .getContext("2d", { willReadFrequently: true })!
        .drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();

    return canvas;
}

/** The whole picture, a little inside the edges so the handles can be grabbed. */
function wholePicture(c: HTMLCanvasElement): [Pt, Pt, Pt, Pt] {
    const m = Math.round(Math.min(c.width, c.height) * 0.02);

    return [
        { x: m, y: m },
        { x: c.width - m, y: m },
        { x: c.width - m, y: c.height - m },
        { x: m, y: c.height - m },
    ];
}

/** A copy of `c` at most `max` px long (the browser does the averaging). */
function shrunk(c: HTMLCanvasElement, max: number): HTMLCanvasElement {
    const k = Math.min(1, max / Math.max(c.width, c.height));

    if (k === 1) {
        return c;
    }

    const out = document.createElement("canvas");
    out.width = Math.max(1, Math.round(c.width * k));
    out.height = Math.max(1, Math.round(c.height * k));
    const g = out.getContext("2d", { willReadFrequently: true })!;
    g.imageSmoothingQuality = "high";
    g.drawImage(c, 0, 0, out.width, out.height);

    return out;
}

/** The page's corners, looked for in a small copy and scaled back to `c`. */
function detect(c: HTMLCanvasElement): [Pt, Pt, Pt, Pt] | null {
    const small = shrunk(c, 400);
    const ctx = small.getContext("2d", { willReadFrequently: true });
    const found = ctx
        ? findPage(ctx.getImageData(0, 0, small.width, small.height))
        : null;
    const k = c.width / small.width;

    return found
        ? (found.map((p) => ({ x: p.x * k, y: p.y * k })) as [Pt, Pt, Pt, Pt])
        : null;
}

/** JPEG encoding off the main thread (toBlob), as an object URL. */
function jpegUrl(c: HTMLCanvasElement, quality: number): Promise<string> {
    return new Promise((resolve, reject) =>
        c.toBlob(
            (b) =>
                b
                    ? resolve(URL.createObjectURL(b))
                    : reject(new Error("encode")),
            "image/jpeg",
            quality,
        ),
    );
}

function forget(url: string) {
    if (url.startsWith("blob:")) {
        URL.revokeObjectURL(url);
    }
}

/** Let the browser paint (the spinner) before a heavy step. */
const breathe = () =>
    new Promise<void>((r) => requestAnimationFrame(() => setTimeout(r, 0)));

async function addFiles(files: File[]) {
    failed.value = false;

    for (const file of files) {
        loading.value++;

        try {
            await breathe();
            const source = markRaw(await toCanvas(file));
            const view = markRaw(shrunk(source, 1400));
            const corners = detect(source) ?? wholePicture(source);
            const p: Page = {
                id: nextId++,
                source,
                view,
                url: await jpegUrl(view, 0.7),
                corners,
                turn: 0,
                filter: "magic",
                preview: "",
            };
            p.preview = await jpegUrl(render(p, 900), 0.8);
            pages.value = [...pages.value, p];
            current.value = pages.value.length - 1;
        } catch (e) {
            console.warn("[scan]", e);
            failed.value = true;
        } finally {
            loading.value--;
        }
    }
}

/**
 * The page cut out, straightened, given its look and turn. Previews come from the small
 * copy; the final pages (`full`) from the whole photo.
 */
function render(p: Page, maxLong: number, full = false): HTMLCanvasElement {
    const from = full ? p.source : p.view;
    const k = from.width / p.source.width;
    const corners = p.corners.map((c) => ({ x: c.x * k, y: c.y * k })) as [
        Pt,
        Pt,
        Pt,
        Pt,
    ];
    const size = pageSize(corners, maxLong);
    const flat = warpCanvas(from, corners, size.w, size.h);
    const ctx = flat.getContext("2d", { willReadFrequently: true })!;

    if (p.filter !== "original") {
        const img = ctx.getImageData(0, 0, size.w, size.h);
        img.data.set(applyFilter(img, p.filter));
        ctx.putImageData(img, 0, 0);
    }

    if (p.turn % 4 === 0) {
        return flat;
    }

    const turned = document.createElement("canvas");
    const sideways = p.turn % 2 === 1;
    turned.width = sideways ? size.h : size.w;
    turned.height = sideways ? size.w : size.h;
    const g = turned.getContext("2d")!;
    g.translate(turned.width / 2, turned.height / 2);
    g.rotate((p.turn * Math.PI) / 2);
    g.drawImage(flat, -size.w / 2, -size.h / 2);

    return turned;
}

/** Newest preview asked for, per page: an older one finishing late is dropped. */
const asked = new Map<number, number>();

async function refresh(p: Page) {
    const n = (asked.get(p.id) ?? 0) + 1;
    asked.set(p.id, n);
    const url = await jpegUrl(render(p, 900), 0.8);

    if (asked.get(p.id) !== n) {
        forget(url);

        return;
    }

    forget(p.preview);
    p.preview = url;
    changed();
}

function setFilter(f: ScanFilter) {
    if (page.value) {
        page.value.filter = f;
        void refresh(page.value);
    }
}

function filterAll() {
    const f = page.value?.filter;

    if (f) {
        pages.value.forEach((p) => {
            if (p.filter !== f) {
                p.filter = f;
                void refresh(p);
            }
        });
    }
}

function turn() {
    if (page.value) {
        page.value.turn = (page.value.turn + 1) % 4;
        void refresh(page.value);
    }
}

function remove() {
    const gone = pages.value[current.value];

    if (gone) {
        forget(gone.url);
        forget(gone.preview);
    }

    pages.value = pages.value.filter((_, i) => i !== current.value);
    current.value = Math.min(current.value, pages.value.length - 1);
    current.value = Math.max(0, current.value);
}

function move(by: -1 | 1) {
    const i = current.value;
    const j = i + by;

    if (j < 0 || j >= pages.value.length) {
        return;
    }

    const list = [...pages.value];
    [list[i], list[j]] = [list[j], list[i]];
    pages.value = list;
    current.value = j;
}

function setCorners(c: [Pt, Pt, Pt, Pt]) {
    if (page.value) {
        page.value.corners = c;
        void refresh(page.value);
    }
}

function onAdd(e: Event) {
    const input = e.target as HTMLInputElement;
    const files = Array.from(input.files ?? []).filter((f) =>
        f.type.startsWith("image/"),
    );
    input.value = "";
    void addFiles(files);
}

async function make() {
    making.value = true;
    await nextTick();

    try {
        const out: File[] = [];

        for (const [i, p] of pages.value.entries()) {
            await breathe();
            const canvas = render(p, 2000, true);
            const blob = await new Promise<Blob>((resolve, reject) =>
                canvas.toBlob(
                    (b) => (b ? resolve(b) : reject(new Error("encode"))),
                    "image/jpeg",
                    p.filter === "bw" ? 0.8 : 0.85,
                ),
            );
            out.push(
                new File([blob], `page-${i + 1}.jpg`, { type: "image/jpeg" }),
            );
        }

        emit("done", out);
    } catch (e) {
        console.warn("[scan]", e);
        failed.value = true;
    } finally {
        making.value = false;
    }
}

// --- Corner dragging (mouse or finger) -------------------------------------------------
// The photo is fitted into the space between the bars, whatever the phone's height.
const area = ref<HTMLElement | null>(null);
const areaSize = ref({ w: 0, h: 0 });
const dragging = ref<number | null>(null);
const observer = new ResizeObserver((entries) => {
    const r = entries[0]?.contentRect;
    areaSize.value = { w: r?.width ?? 0, h: r?.height ?? 0 };
});

onMounted(() => area.value && observer.observe(area.value));
onBeforeUnmount(() => {
    observer.disconnect();
    pages.value.forEach((p) => {
        forget(p.url);
        forget(p.preview);
    });
});

const boxWidth = computed(() => {
    const p = page.value;

    if (!p) {
        return 0;
    }

    const aspect = p.source.width / p.source.height;

    return Math.min(areaSize.value.w, areaSize.value.h * aspect);
});

const scale = computed(() =>
    page.value && boxWidth.value ? boxWidth.value / page.value.source.width : 0,
);

function onDown(e: PointerEvent, corner: number) {
    (e.target as Element).setPointerCapture(e.pointerId);
    dragging.value = corner;
}

function onMove(e: PointerEvent) {
    const p = page.value;

    if (dragging.value === null || !p || !scale.value) {
        return;
    }

    const rect = (e.currentTarget as SVGElement).getBoundingClientRect();
    p.corners[dragging.value] = clampPoint(
        {
            x: (e.clientX - rect.left) / scale.value,
            y: (e.clientY - rect.top) / scale.value,
        },
        p.source.width,
        p.source.height,
    );
    changed();
}

function onUp() {
    if (dragging.value !== null && page.value) {
        void refresh(page.value);
    }

    dragging.value = null;
}

/** The magnifier: the picture around the dragged corner, bigger, above the finger. */
const loupe = computed(() => {
    const p = page.value;

    if (dragging.value === null || !p || !scale.value) {
        return null;
    }

    const c = p.corners[dragging.value];
    const zoom = 2.5;
    const size = 110;

    return {
        left: c.x * scale.value - size / 2,
        // Above the finger; below it near the top edge, where above would be off screen.
        top:
            c.y * scale.value - size - 40 < -20
                ? c.y * scale.value + 40
                : c.y * scale.value - size - 40,
        size,
        bg: `url(${p.url}) ${-(c.x * scale.value * zoom - size / 2)}px ${-(c.y * scale.value * zoom - size / 2)}px / ${boxWidth.value * zoom}px auto no-repeat`,
    };
});
</script>

<template>
    <div
        class="fixed inset-0 z-50 flex flex-col bg-slate-950 text-white"
        role="dialog"
        aria-modal="true"
        data-test="scan-editor"
    >
        <header class="flex items-center gap-2 border-b border-white/10 p-2">
            <button
                type="button"
                class="flex size-10 items-center justify-center rounded-full hover:bg-white/10"
                :aria-label="t('scan.cancel')"
                data-test="scan-cancel"
                @click="emit('cancel')"
            >
                <X class="size-5" />
            </button>
            <p class="flex-1 text-sm font-semibold">
                {{ t("scan.title") }}
                <span v-if="pages.length" class="font-normal text-white/60">
                    ·
                    {{
                        t("scan.page_of", {
                            n: localDigits(current + 1),
                            total: localDigits(pages.length),
                        })
                    }}
                </span>
            </p>
            <button
                type="button"
                class="flex items-center gap-1.5 rounded-lg bg-teal-500 px-4 py-2 text-sm font-semibold text-slate-950 disabled:opacity-50"
                :disabled="!pages.length || making || loading > 0"
                data-test="scan-done"
                @click="make"
            >
                <Loader2 v-if="making" class="size-4 animate-spin" />
                <SendHorizontal v-else class="size-4" />
                {{ t("scan.done", { n: localDigits(pages.length) }) }}
            </button>
        </header>

        <!-- The page being edited -->
        <main
            ref="area"
            class="relative flex min-h-0 flex-1 items-center justify-center p-3"
        >
            <div
                v-if="!page"
                class="flex flex-col items-center gap-2 text-white/70"
            >
                <Loader2 v-if="loading" class="size-8 animate-spin" />
                <p>{{ loading ? t("scan.loading") : t("scan.empty") }}</p>
            </div>

            <template v-else-if="view === 'crop'">
                <div
                    class="relative shrink-0 touch-none select-none"
                    :style="{
                        width: `${boxWidth}px`,
                        height: `${boxWidth * (page.source.height / page.source.width)}px`,
                    }"
                >
                    <img
                        :src="page.url"
                        alt=""
                        class="absolute inset-0 size-full"
                        draggable="false"
                    />
                    <svg
                        v-if="scale"
                        class="absolute inset-0 size-full overflow-visible"
                        @pointermove="onMove"
                        @pointerup="onUp"
                        @pointercancel="onUp"
                    >
                        <polygon
                            :points="
                                page.corners
                                    .map((p) => `${p.x * scale},${p.y * scale}`)
                                    .join(' ')
                            "
                            class="fill-teal-400/20 stroke-teal-300"
                            stroke-width="2"
                        />
                        <circle
                            v-for="(p, ci) in page.corners"
                            :key="ci"
                            :cx="p.x * scale"
                            :cy="p.y * scale"
                            r="16"
                            class="cursor-grab fill-white/80 stroke-teal-500"
                            stroke-width="3"
                            :data-test="`scan-corner-${ci}`"
                            @pointerdown="onDown($event, ci)"
                        />
                    </svg>
                    <div
                        v-if="loupe"
                        class="pointer-events-none absolute overflow-hidden rounded-full border-2 border-teal-300 shadow-lg"
                        :style="{
                            left: `${loupe.left}px`,
                            top: `${loupe.top}px`,
                            width: `${loupe.size}px`,
                            height: `${loupe.size}px`,
                            background: loupe.bg,
                        }"
                    >
                        <span
                            class="absolute top-1/2 left-1/2 size-2 -translate-1/2 rounded-full bg-teal-300"
                        />
                    </div>
                </div>
            </template>

            <img
                v-else
                :src="page.preview"
                alt=""
                class="max-h-full max-w-full bg-white shadow-lg"
                data-test="scan-result"
            />
        </main>

        <!-- Tools for this page -->
        <section v-if="page" class="space-y-2 border-t border-white/10 p-2">
            <div class="flex items-center gap-1 overflow-x-auto text-xs">
                <button
                    type="button"
                    class="flex items-center gap-1 rounded-full px-3 py-2"
                    :class="
                        view === 'crop'
                            ? 'bg-white text-slate-900'
                            : 'bg-white/10'
                    "
                    data-test="scan-tab-crop"
                    @click="view = 'crop'"
                >
                    <Crop class="size-4" /> {{ t("scan.corners") }}
                </button>
                <button
                    type="button"
                    class="flex items-center gap-1 rounded-full px-3 py-2"
                    :class="
                        view === 'look'
                            ? 'bg-white text-slate-900'
                            : 'bg-white/10'
                    "
                    data-test="scan-tab-look"
                    @click="view = 'look'"
                >
                    <Sparkles class="size-4" /> {{ t("scan.result") }}
                </button>
                <span class="mx-1 h-6 w-px bg-white/20" />
                <button
                    type="button"
                    class="flex items-center gap-1 rounded-full bg-white/10 px-3 py-2"
                    data-test="scan-rotate"
                    @click="turn"
                >
                    <RotateCw class="size-4" /> {{ t("scan.rotate") }}
                </button>
                <button
                    type="button"
                    class="flex items-center gap-1 rounded-full bg-white/10 px-3 py-2 text-red-300"
                    data-test="scan-delete"
                    @click="remove"
                >
                    <Trash2 class="size-4" /> {{ t("scan.delete") }}
                </button>
            </div>

            <div
                v-if="view === 'crop'"
                class="flex flex-wrap items-center gap-2 text-xs"
            >
                <span class="text-white/60">{{ t("scan.crop_hint") }}</span>
                <button
                    type="button"
                    class="flex items-center gap-1 rounded-full bg-white/10 px-3 py-2"
                    data-test="scan-auto"
                    @click="
                        setCorners(
                            detect(page.source) ?? wholePicture(page.source),
                        )
                    "
                >
                    <ScanSearch class="size-4" /> {{ t("scan.auto") }}
                </button>
                <button
                    type="button"
                    class="flex items-center gap-1 rounded-full bg-white/10 px-3 py-2"
                    data-test="scan-whole"
                    @click="setCorners(wholePicture(page.source))"
                >
                    <Maximize class="size-4" /> {{ t("scan.whole") }}
                </button>
            </div>

            <div v-else class="flex items-center gap-2 overflow-x-auto">
                <button
                    v-for="f in SCAN_FILTERS"
                    :key="f"
                    type="button"
                    class="shrink-0 rounded-lg border-2 px-3 py-2 text-xs font-semibold"
                    :class="
                        page.filter === f
                            ? 'border-teal-400 bg-teal-400/20'
                            : 'border-white/15'
                    "
                    :data-test="`scan-filter-${f}`"
                    @click="setFilter(f)"
                >
                    {{ t("scan.filters." + f) }}
                </button>
                <button
                    v-if="pages.length > 1"
                    type="button"
                    class="shrink-0 px-2 text-xs text-teal-300 underline"
                    data-test="scan-filter-all"
                    @click="filterAll"
                >
                    {{ t("scan.filter_all") }}
                </button>
            </div>
        </section>

        <!-- All pages -->
        <footer
            class="flex items-center gap-2 overflow-x-auto border-t border-white/10 p-2"
        >
            <button
                v-if="pages.length > 1"
                type="button"
                class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white/10 disabled:opacity-30"
                :disabled="current === 0"
                :aria-label="t('scan.move_left')"
                data-test="scan-move-left"
                @click="move(-1)"
            >
                <ArrowLeft class="size-4" />
            </button>
            <button
                v-for="(p, i) in pages"
                :key="p.id"
                type="button"
                class="relative h-16 shrink-0 overflow-hidden rounded border-2 bg-white"
                :class="
                    i === current
                        ? 'border-teal-400'
                        : 'border-transparent opacity-70'
                "
                :data-test="`scan-thumb-${i}`"
                @click="current = i"
            >
                <img :src="p.preview" alt="" class="h-full w-auto" />
                <span
                    class="absolute right-0 bottom-0 rounded-tl bg-slate-900/80 px-1 text-[10px]"
                    >{{ i + 1 }}</span
                >
            </button>
            <label
                class="flex h-16 w-12 shrink-0 cursor-pointer flex-col items-center justify-center rounded border-2 border-dashed border-white/30 text-[10px] text-white/80"
            >
                <Loader2 v-if="loading" class="size-5 animate-spin" />
                <Plus v-else class="size-5" />
                {{ t("scan.add") }}
                <input
                    type="file"
                    accept="image/*"
                    multiple
                    class="sr-only"
                    data-test="scan-add"
                    @change="onAdd"
                />
            </label>
            <button
                v-if="pages.length > 1"
                type="button"
                class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white/10 disabled:opacity-30"
                :disabled="current === pages.length - 1"
                :aria-label="t('scan.move_right')"
                data-test="scan-move-right"
                @click="move(1)"
            >
                <ArrowRight class="size-4" />
            </button>
        </footer>
        <p v-if="failed" class="bg-red-900 p-2 text-center text-sm">
            {{ t("scan.failed") }}
        </p>
    </div>
</template>
