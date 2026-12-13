<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { localDigits } from '@/i18n';
import {
    compressPdf,
    mergeToPdf,
    parsePageList,
    pdfPageCount,
    selectPages,
} from '@/lib/pdfOps';
import type { ToolSource } from '@/lib/pdfOps';
import dashboard from '@/routes/dashboard';
import type { BoardItem, BoardOrder } from '@/types/dokan';

/**
 * ফাইল টুল (§7.2): photos → one PDF, join PDFs, remove / keep pages, make a PDF smaller.
 * Everything runs here in the browser; the result is added to the order (replacing its
 * sources unless "keep originals" is ticked) and can be downloaded.
 */
const props = defineProps<{ order: BoardOrder; items: BoardItem[] }>();
const emit = defineEmits<{ close: [] }>();
const { t } = useI18n();

type Tool = 'merge' | 'pages' | 'compress';

const list = ref<BoardItem[]>([...props.items]);
const isImage = (i: BoardItem) => (i.mime ?? '').startsWith('image/');
const single = computed(() =>
    list.value.length === 1 && !isImage(list.value[0]) ? list.value[0] : null,
);
const tools = computed<Tool[]>(() =>
    single.value ? ['pages', 'compress'] : ['merge'],
);
const tool = ref<Tool>(tools.value[0]);
const pageText = ref('');
const pageMode = ref<'remove' | 'keep'>('remove');
const targetKb = ref(300);
const keepSources = ref(false);
const busy = ref(false);
const progress = ref('');
const error = ref('');
const result = ref<{
    blob: Blob;
    name: string;
    pages: number;
    fits?: boolean;
} | null>(null);
const resultUrl = computed(() =>
    result.value ? URL.createObjectURL(result.value.blob) : null,
);
onBeforeUnmount(() => resultUrl.value && URL.revokeObjectURL(resultUrl.value));

const baseName = (i: BoardItem) =>
    (i.original_name ?? 'file').replace(/\.[^.]+$/, '');
const kb = (bytes: number) => localDigits(Math.round(bytes / 1024));

function move(index: number, by: number) {
    const next = [...list.value];
    const [it] = next.splice(index, 1);
    next.splice(index + by, 0, it);
    list.value = next;
}

async function source(item: BoardItem): Promise<ToolSource> {
    const url = isImage(item) ? item.urls.original : item.urls.print;
    const blob = await (
        await fetch(url!, { credentials: 'same-origin' })
    ).blob();

    return {
        name: item.original_name ?? 'file',
        kind: isImage(item) ? 'image' : 'pdf',
        blob,
    };
}

async function run() {
    busy.value = true;
    error.value = '';
    result.value = null;

    try {
        if (tool.value === 'merge') {
            const blob = await mergeToPdf(
                await Promise.all(list.value.map(source)),
            );
            result.value = {
                blob,
                name:
                    list.value.length === 1
                        ? baseName(list.value[0]) + '.pdf'
                        : t('tools.merged_name', {
                              n: localDigits(props.order.token_no),
                          }) + '.pdf',
                pages: await pdfPageCount(blob),
            };
        } else if (tool.value === 'pages') {
            const item = single.value!;
            const pages = parsePageList(
                pageText.value,
                item.page_count ?? 9999,
            );

            if (!pages?.length) {
                error.value = t('tools.bad_pages');

                return;
            }

            const out = await selectPages(
                (await source(item)).blob,
                pages,
                pageMode.value,
            );
            result.value = {
                blob: out.blob,
                name: `${baseName(item)}-${pageMode.value === 'keep' ? pageText.value.replace(/\s+/g, '') : 'edited'}.pdf`,
                pages: out.pageCount,
            };
        } else {
            const item = single.value!;
            const out = await compressPdf(
                (await source(item)).blob,
                targetKb.value,
                (step, steps) =>
                    (progress.value = `${localDigits(step)}/${localDigits(steps)}`),
            );
            result.value = {
                blob: out.blob,
                name: `${baseName(item)}-${targetKb.value}kb.pdf`,
                pages: out.pageCount,
                fits: out.fits,
            };
        }
    } catch (e) {
        console.warn('[file tools]', e);
        error.value = t('tools.failed');
    } finally {
        busy.value = false;
        progress.value = '';
    }
}

function addToOrder() {
    if (!result.value) {
        return;
    }

    busy.value = true;
    router.post(
        dashboard.orders.toolResult(props.order.id).url,
        {
            file: new File([result.value.blob], result.value.name, {
                type: 'application/pdf',
            }),
            name: result.value.name,
            items: list.value.map((i) => i.id),
            page_count: result.value.pages,
            keep_sources: keepSources.value,
        },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => emit('close'),
            onError: (e) => (error.value = Object.values(e)[0] ?? ''),
            onFinish: () => (busy.value = false),
        },
    );
}
</script>

<template>
    <Dialog :open="true" @update:open="(v) => !v && emit('close')">
        <DialogContent class="max-w-lg">
            <DialogHeader>
                <DialogTitle>🧰 {{ t('tools.title') }}</DialogTitle>
            </DialogHeader>

            <div class="space-y-3 text-sm" data-test="tools-dialog">
                <div v-if="tools.length > 1" class="flex gap-1">
                    <button
                        v-for="tl in tools"
                        :key="tl"
                        type="button"
                        class="rounded-full border px-3 py-1"
                        :class="
                            tool === tl
                                ? 'border-teal-700 bg-teal-700 text-white'
                                : ''
                        "
                        :data-test="'tool-' + tl"
                        @click="((tool = tl), (result = null))"
                    >
                        {{ t('tools.' + tl) }}
                    </button>
                </div>

                <!-- Merge: order of files -->
                <ol v-if="tool === 'merge'" class="space-y-1">
                    <li
                        v-for="(item, i) in list"
                        :key="item.id"
                        class="flex items-center gap-2 rounded border px-2 py-1"
                    >
                        <span>{{ isImage(item) ? '🖼' : '📄' }}</span>
                        <span class="min-w-0 flex-1 truncate">{{
                            item.original_name
                        }}</span>
                        <button
                            type="button"
                            :disabled="i === 0"
                            class="px-1 disabled:opacity-30"
                            @click="move(i, -1)"
                        >
                            ↑
                        </button>
                        <button
                            type="button"
                            :disabled="i === list.length - 1"
                            class="px-1 disabled:opacity-30"
                            @click="move(i, 1)"
                        >
                            ↓
                        </button>
                    </li>
                </ol>

                <!-- Pages -->
                <div v-else-if="tool === 'pages'" class="space-y-2">
                    <p class="text-slate-600">
                        {{ single?.original_name }} ·
                        {{ localDigits(single?.page_count ?? 0) }}
                        {{ t('common.pages') }}
                    </p>
                    <div class="flex gap-3">
                        <label class="flex items-center gap-1"
                            ><input
                                v-model="pageMode"
                                type="radio"
                                value="remove"
                            />
                            {{ t('tools.remove_pages') }}</label
                        >
                        <label class="flex items-center gap-1"
                            ><input
                                v-model="pageMode"
                                type="radio"
                                value="keep"
                            />
                            {{ t('tools.keep_pages') }}</label
                        >
                    </div>
                    <input
                        v-model="pageText"
                        class="h-9 w-full rounded-md border px-3 text-sm"
                        :placeholder="t('tools.pages_placeholder')"
                        data-test="tool-pages-input"
                    />
                </div>

                <!-- Compress -->
                <div v-else class="space-y-2">
                    <p class="text-slate-600">
                        {{ single?.original_name }}
                    </p>
                    <label class="flex items-center gap-2">
                        {{ t('tools.target_kb') }}
                        <input
                            v-model.number="targetKb"
                            type="number"
                            min="30"
                            max="10000"
                            class="h-8 w-24 rounded-md border px-2 text-sm"
                            data-test="tool-kb"
                        />
                        KB
                    </label>
                    <p class="text-xs text-slate-500">
                        {{ t('tools.compress_hint') }}
                    </p>
                </div>

                <button
                    type="button"
                    :disabled="busy"
                    class="w-full rounded bg-slate-800 py-2 text-white disabled:opacity-50"
                    data-test="tool-run"
                    @click="run"
                >
                    {{
                        busy
                            ? t('tools.working') + ' ' + progress
                            : t('tools.run')
                    }}
                </button>

                <p v-if="error" class="rounded bg-red-50 p-2 text-red-800">
                    {{ error }}
                </p>

                <div
                    v-if="result"
                    class="space-y-2 rounded border bg-slate-50 p-3 dark:bg-slate-800"
                    data-test="tool-result"
                >
                    <p>
                        ✅ {{ result.name }} · {{ localDigits(result.pages) }}
                        {{ t('common.pages') }} · {{ kb(result.blob.size) }} KB
                    </p>
                    <p v-if="result.fits === false" class="text-amber-800">
                        ⚠ {{ t('tools.not_small_enough') }}
                    </p>
                    <label class="flex items-center gap-2">
                        <input v-model="keepSources" type="checkbox" />
                        {{ t('tools.keep_sources') }}
                    </label>
                    <div class="flex gap-2">
                        <a
                            :href="resultUrl!"
                            :download="result.name"
                            class="rounded border px-3 py-2"
                            >⬇ {{ t('board.download') }}</a
                        >
                        <button
                            type="button"
                            :disabled="busy"
                            class="flex-1 rounded bg-teal-700 py-2 text-white disabled:opacity-50"
                            data-test="tool-add"
                            @click="addToOrder"
                        >
                            {{ t('tools.add_to_order') }}
                        </button>
                    </div>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
