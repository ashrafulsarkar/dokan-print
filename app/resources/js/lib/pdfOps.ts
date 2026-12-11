import { imagesToPdf } from './pdfTools';

/**
 * File tools for the shop's dashboard (§7.2), all in the browser with pdf-lib / PDF.js so
 * the shared-hosting server only stores the result.
 */

export interface ToolSource {
    name: string;
    kind: 'pdf' | 'image';
    blob: Blob;
}

const pdfBlob = (bytes: Uint8Array) =>
    new Blob([bytes as Uint8Array<ArrayBuffer>], { type: 'application/pdf' });

/** Several PDFs and photos of paper → one PDF, in the given order. */
export async function mergeToPdf(sources: ToolSource[]): Promise<Blob> {
    const { PDFDocument } = await import('pdf-lib');
    const out = await PDFDocument.create();

    for (const source of sources) {
        const pdf =
            source.kind === 'pdf'
                ? source.blob
                : await imagesToPdf([source.blob]);
        const doc = await PDFDocument.load(await pdf.arrayBuffer(), {
            ignoreEncryption: false,
        });
        const pages = await out.copyPages(doc, doc.getPageIndices());
        pages.forEach((p) => out.addPage(p));
    }

    return pdfBlob(await out.save());
}

/**
 * "2, 4-6" → zero-based page indices within 1..pageCount (duplicates and out-of-range
 * pages dropped). Returns null when the text is not a page list.
 */
export function parsePageList(
    text: string,
    pageCount: number,
): number[] | null {
    const parts = text
        .replace(/[০-৯]/g, (d) => String('০১২৩৪৫৬৭৮৯'.indexOf(d)))
        .split(/[,\s]+/)
        .filter(Boolean);

    if (!parts.length) {
        return null;
    }

    const pages = new Set<number>();

    for (const part of parts) {
        const m = part.match(/^(\d+)(?:-(\d+))?$/);

        if (!m) {
            return null;
        }

        const from = Number(m[1]);
        const to = m[2] ? Number(m[2]) : from;

        for (let p = Math.min(from, to); p <= Math.max(from, to); p++) {
            if (p >= 1 && p <= pageCount) {
                pages.add(p - 1);
            }
        }
    }

    return [...pages].sort((a, b) => a - b);
}

/** Keep only the listed pages ("আলাদা করুন"), or drop them ("বাদ দিন"). */
export async function selectPages(
    source: Blob,
    pages: number[],
    mode: 'keep' | 'remove',
): Promise<{ blob: Blob; pageCount: number }> {
    const { PDFDocument } = await import('pdf-lib');
    const doc = await PDFDocument.load(await source.arrayBuffer());
    const all = doc.getPageIndices();
    const keep =
        mode === 'keep' ? pages : all.filter((i) => !pages.includes(i));

    if (!keep.length) {
        throw new Error('no pages left');
    }

    const out = await PDFDocument.create();
    (await out.copyPages(doc, keep)).forEach((p) => out.addPage(p));

    return { blob: pdfBlob(await out.save()), pageCount: keep.length };
}

/**
 * "PDF ছোট করুন" — under a KB limit for job applications: every page is redrawn as a JPEG
 * at falling resolution and quality until the file fits. Text stays readable down to
 * ~100 DPI; below that the shop is told it could not get smaller.
 */
export async function compressPdf(
    source: Blob,
    targetKb: number,
    onProgress?: (step: number, steps: number) => void,
): Promise<{ blob: Blob; pageCount: number; fits: boolean }> {
    const pdfjs = await import('pdfjs-dist');
    pdfjs.GlobalWorkerOptions.workerSrc = (
        await import('pdfjs-dist/build/pdf.worker.min.mjs?url')
    ).default;
    const { PDFDocument } = await import('pdf-lib');

    const task = pdfjs.getDocument({
        data: new Uint8Array(await source.arrayBuffer()),
    });
    const doc = await task.promise;
    const attempts: [number, number][] = [
        [150, 0.75],
        [150, 0.55],
        [120, 0.5],
        [100, 0.45],
        [100, 0.3],
        [80, 0.3],
    ];
    let best: Blob | null = null;

    try {
        for (const [index, [dpi, quality]] of attempts.entries()) {
            onProgress?.(index + 1, attempts.length);
            const out = await PDFDocument.create();

            for (let n = 1; n <= doc.numPages; n++) {
                const page = await doc.getPage(n);
                const size = page.getViewport({ scale: 1 });
                const viewport = page.getViewport({ scale: dpi / 72 });
                const canvas = document.createElement('canvas');
                canvas.width = Math.ceil(viewport.width);
                canvas.height = Math.ceil(viewport.height);
                const ctx = canvas.getContext('2d')!;
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                await page.render({ canvas, canvasContext: ctx, viewport })
                    .promise;
                const jpeg: Blob = await new Promise((resolve, reject) =>
                    canvas.toBlob(
                        (b) => (b ? resolve(b) : reject(new Error('encode'))),
                        'image/jpeg',
                        quality,
                    ),
                );
                const image = await out.embedJpg(await jpeg.arrayBuffer());
                out.addPage([size.width, size.height]).drawImage(image, {
                    x: 0,
                    y: 0,
                    width: size.width,
                    height: size.height,
                });
            }

            const blob = pdfBlob(await out.save());

            if (!best || blob.size < best.size) {
                best = blob;
            }

            if (blob.size <= targetKb * 1024) {
                return { blob, pageCount: doc.numPages, fits: true };
            }
        }

        return { blob: best!, pageCount: doc.numPages, fits: false };
    } finally {
        await task.destroy();
    }
}

export async function pdfPageCount(blob: Blob): Promise<number> {
    const { PDFDocument } = await import('pdf-lib');

    return (await PDFDocument.load(await blob.arrayBuffer())).getPageCount();
}
