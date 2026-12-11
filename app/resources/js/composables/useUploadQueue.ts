import { reactive, ref } from 'vue';
import {
    chunkedUpload,
    csrfToken,
    postJson,
    UploadError,
} from '@/lib/chunkedUpload';
import {
    decodable,
    imagesToPdf,
    inspectPdf,
    isImage,
    isPdf,
    isWord,
} from '@/lib/pdfTools';
import { photoEngine } from '@/photo-engine';
import type { PresetRules, Warning } from '@/photo-engine/types';

/**
 * Customer upload queue (§5.2): each file is prepared in the browser (photo engine, PDF
 * page count, pages → PDF) and sent in chunks straight away, so by the time the customer
 * taps "পাঠান" most of the work is done.
 */
export type QueueKind = 'photo' | 'document' | 'paper';

export interface QueueItem {
    id: number;
    kind: QueueKind;
    name: string;
    status: 'preparing' | 'uploading' | 'done' | 'failed';
    progress: number;
    error: string | null;
    uploadId: string | null;
    preview: string | null;
    pages: number | null;
    warnings: Warning[];
    /** Photo engine cache key (for re-rendering another size). */
    engineKey: string | null;
    /** Preset the uploaded final photo was made for. */
    presetId: number | null;
    retry: (() => void) | null;
}

export interface QueueOptions {
    uploadUrl: string;
    photoUrl: (uploadId: string) => string;
    chunkBytes: number;
    maxBytes: number;
    messages: {
        tooLarge: string;
        pdfPassword: string;
        unsupported: string;
        failed: string;
    };
}

let seq = 0;

export function useUploadQueue(o: QueueOptions) {
    const items = ref<QueueItem[]>([]);
    const engine = photoEngine();

    function add(kind: QueueKind, name: string): QueueItem {
        const item = reactive<QueueItem>({
            id: ++seq,
            kind,
            name,
            status: 'preparing',
            progress: 0,
            error: null,
            uploadId: null,
            preview: null,
            pages: null,
            warnings: [],
            engineKey: null,
            presetId: null,
            retry: null,
        });
        items.value.push(item);

        return item;
    }

    function fail(item: QueueItem, e: unknown, retry: (() => void) | null) {
        item.status = 'failed';
        item.error =
            e instanceof UploadError && e.status === 422
                ? e.message
                : o.messages.failed;
        item.retry = retry;
    }

    async function send(
        item: QueueItem,
        file: Blob,
        kind: 'photo' | 'document',
        extras: Record<string, Blob | string | number | null> = {},
    ) {
        item.status = 'uploading';
        item.error = null;
        item.retry = null;

        try {
            const res = await chunkedUpload({
                url: o.uploadUrl,
                file,
                name: item.name,
                kind,
                chunkBytes: o.chunkBytes,
                extras,
                onProgress: (f) => (item.progress = Math.round(f * 100)),
            });
            item.uploadId = res.upload_id;
            item.pages = res.page_count ?? item.pages;
            item.status = 'done';
        } catch (e) {
            fail(item, e, () => void send(item, file, kind, extras));
        }
    }

    function tooLarge(file: Blob): boolean {
        return file.size > o.maxBytes;
    }

    async function addPhotos(files: File[], preset: PresetRules | null) {
        for (const file of files) {
            const item = add('photo', file.name || 'photo.jpg');

            if (!isImage(file)) {
                fail(item, new UploadError(o.messages.unsupported, 422), null);
                continue;
            }

            if (tooLarge(file)) {
                fail(item, new UploadError(o.messages.tooLarge, 422), null);
                continue;
            }

            item.preview = URL.createObjectURL(file);
            void processPhoto(item, file, preset);
        }
    }

    async function processPhoto(
        item: QueueItem,
        file: File,
        preset: PresetRules | null,
    ) {
        const result = preset
            ? await engine.process(
                  await decodable(file).catch(() => file),
                  preset,
                  { processedOn: 'customer' },
              )
            : null;

        if (!result) {
            // Fallback: the original goes up untouched; the dashboard processes it (§6.2).
            await send(item, file, 'photo');

            return;
        }

        item.engineKey = result.key;
        item.presetId = preset!.id;
        item.warnings = result.warnings;
        swapPreview(item, result.final);

        await send(item, result.straightened, 'photo', {
            mask: result.mask,
            final: result.final,
            thumb: result.thumb,
            photo_params: JSON.stringify(result.params),
            warnings: JSON.stringify(result.warnings),
        });
    }

    /** Customer picked another size: re-crop from cached face data and replace the final. */
    async function changePreset(preset: PresetRules) {
        await Promise.all(
            items.value
                .filter((i) => i.kind === 'photo' && i.engineKey)
                .map(async (item) => {
                    if (item.presetId === preset.id) {
                        return;
                    }

                    const result = await engine.rerender(
                        item.engineKey!,
                        preset,
                        { processedOn: 'customer' },
                    );
                    if (!result) {
                        return;
                    }

                    item.warnings = result.warnings;
                    swapPreview(item, result.final);

                    // Wait for the main upload to finish before replacing its final photo.
                    while (
                        item.status === 'uploading' ||
                        item.status === 'preparing'
                    ) {
                        await new Promise((r) => setTimeout(r, 300));
                    }

                    if (!item.uploadId) {
                        return;
                    }

                    const form = new FormData();
                    form.append('final', result.final, 'final.jpg');
                    form.append('photo_params', JSON.stringify(result.params));
                    form.append('warnings', JSON.stringify(result.warnings));

                    try {
                        await postForm(o.photoUrl(item.uploadId), form);
                        item.presetId = preset.id;
                    } catch {
                        // Keep the old crop; the server ignores params for a different preset and the
                        // dashboard re-processes it.
                    }
                }),
        );
    }

    async function addDocuments(files: File[]) {
        for (const file of files) {
            const item = add('document', file.name);

            if (!(isPdf(file) || isImage(file) || isWord(file))) {
                fail(item, new UploadError(o.messages.unsupported, 422), null);
                continue;
            }

            if (tooLarge(file)) {
                fail(item, new UploadError(o.messages.tooLarge, 422), null);
                continue;
            }

            const extras: Record<string, Blob | number | null> = {};

            if (isPdf(file)) {
                const info = await inspectPdf(file);

                if (info.encrypted) {
                    fail(
                        item,
                        new UploadError(o.messages.pdfPassword, 422),
                        null,
                    );
                    continue;
                }

                item.pages = info.pageCount;
                if (info.thumb) {
                    item.preview = URL.createObjectURL(info.thumb);
                    extras.thumb = info.thumb;
                }
                if (info.pageCount) {
                    extras.page_count = info.pageCount;
                }
            } else if (isImage(file)) {
                item.preview = URL.createObjectURL(file);
                item.pages = 1;
            }

            void send(item, file, 'document', extras);
        }
    }

    /** Photos of paper pages → one A4 PDF (pdf-lib), uploaded as a document. */
    async function addPaperPages(files: File[]) {
        const images = files.filter(isImage);
        if (!images.length) {
            return;
        }

        const item = add(
            'paper',
            `scan-${new Date().toISOString().slice(0, 10)}.pdf`,
        );
        item.preview = URL.createObjectURL(images[0]);

        try {
            const pdf = await imagesToPdf(images);
            item.pages = images.length;

            if (tooLarge(pdf)) {
                fail(item, new UploadError(o.messages.tooLarge, 422), null);

                return;
            }

            await send(item, pdf, 'document', { page_count: images.length });
        } catch (e) {
            fail(item, e, null);
        }
    }

    function remove(item: QueueItem) {
        if (item.engineKey) {
            engine.forget(item.engineKey);
        }
        if (item.preview) {
            URL.revokeObjectURL(item.preview);
        }
        items.value = items.value.filter((i) => i.id !== item.id);
    }

    function clear() {
        [...items.value].forEach(remove);
    }

    return {
        items,
        addPhotos,
        addDocuments,
        addPaperPages,
        changePreset,
        remove,
        clear,
        warmUp: () => engine.warmUp(),
    };
}

function swapPreview(item: QueueItem, blob: Blob) {
    if (item.preview) {
        URL.revokeObjectURL(item.preview);
    }
    item.preview = URL.createObjectURL(blob);
}

async function postForm(url: string, form: FormData) {
    const res = await fetch(url, {
        method: 'POST',
        body: form,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': csrfToken() ?? '',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });
    if (!res.ok) {
        throw new UploadError(`HTTP ${res.status}`, res.status);
    }
}

export { postJson };
