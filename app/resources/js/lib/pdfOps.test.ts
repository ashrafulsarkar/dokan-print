import { PDFDocument } from 'pdf-lib';
import { describe, expect, it } from 'vitest';
import { mergeToPdf, parsePageList, selectPages } from './pdfOps';

async function pdf(pages: number): Promise<Blob> {
    const doc = await PDFDocument.create();
    for (let i = 0; i < pages; i++) {
        doc.addPage([100 + i, 100]);
    }

    return new Blob([(await doc.save()) as Uint8Array<ArrayBuffer>], {
        type: 'application/pdf',
    });
}

const widths = async (blob: Blob) =>
    (await PDFDocument.load(await blob.arrayBuffer()))
        .getPages()
        .map((p) => p.getWidth());

describe('file tools (§7.2)', () => {
    it('parses page lists, with Bangla digits and ranges', () => {
        expect(parsePageList('2, 4-6', 10)).toEqual([1, 3, 4, 5]);
        expect(parsePageList('৩-১', 10)).toEqual([0, 1, 2]);
        expect(parsePageList('9-12', 10)).toEqual([8, 9]);
        expect(parsePageList('1;3', 10)).toBeNull();
        expect(parsePageList('', 10)).toBeNull();
    });

    it('merges PDFs in order', async () => {
        const merged = await mergeToPdf([
            { name: 'a.pdf', kind: 'pdf', blob: await pdf(2) },
            { name: 'b.pdf', kind: 'pdf', blob: await pdf(1) },
        ]);

        expect(await widths(merged)).toEqual([100, 101, 100]);
    });

    it('keeps or removes chosen pages', async () => {
        const source = await pdf(5);
        const kept = await selectPages(source, [1, 3], 'keep');
        const removed = await selectPages(source, [1, 3], 'remove');

        expect(kept.pageCount).toBe(2);
        expect(await widths(kept.blob)).toEqual([101, 103]);
        expect(await widths(removed.blob)).toEqual([100, 102, 104]);
        await expect(
            selectPages(source, [0, 1, 2, 3, 4], 'remove'),
        ).rejects.toThrow();
    });
});
