import { reactive, ref } from 'vue';
import { chunkedUpload, postJson, UploadError } from '@/lib/chunkedUpload';
import {
    imagesToPdf,
    inspectPdf,
    isImage,
    isPdf,
    isWord,
} from '@/lib/pdfTools';

/**
 * Customer upload queue (§5.2): each file is sent in chunks straight away, so by the time
 * the customer taps "পাঠান" most of the work is done. Documents are prepared here (PDF page
 * count, pages → PDF); photos go up untouched and the shop's PC processes them (§6.2).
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
    retry: (() => void) | null;
}

export interface QueueOptions {
    uploadUrl: string;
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

    function addPhotos(files: File[]) {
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
            void send(item, file, 'photo');
        }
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
        remove,
        clear,
    };
}

export { postJson };
