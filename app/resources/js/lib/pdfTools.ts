/**
 * Document helpers that run in the customer's browser (§5.2 step 2, §3 table):
 * - PDF.js: page count, first-page thumbnail, password detection.
 * - pdf-lib: photos of paper pages → one A4 PDF (one photo per page).
 */

export interface PdfInfo {
    pageCount: number | null;
    thumb: Blob | null;
    encrypted: boolean;
}

export async function inspectPdf(file: Blob): Promise<PdfInfo> {
    try {
        const pdfjs = await import('pdfjs-dist');
        const workerUrl = (
            await import('pdfjs-dist/build/pdf.worker.min.mjs?url')
        ).default;
        pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;

        const task = pdfjs.getDocument({
            data: new Uint8Array(await file.arrayBuffer()),
        });
        const doc = await task.promise;
        const thumb = await renderFirstPage(doc).catch(() => null);
        const pageCount = doc.numPages;
        await task.destroy();

        return { pageCount, thumb, encrypted: false };
    } catch (e) {
        const name = (e as { name?: string })?.name;

        if (name === 'PasswordException') {
            return { pageCount: null, thumb: null, encrypted: true };
        }

        // Unreadable here — the server will check it again.
        return { pageCount: null, thumb: null, encrypted: false };
    }
}

async function renderFirstPage(doc: {
    getPage(n: number): Promise<any>;
}): Promise<Blob | null> {
    const page = await doc.getPage(1);
    const viewport = page.getViewport({ scale: 1 });
    const scale = 240 / Math.max(viewport.width, viewport.height);
    const vp = page.getViewport({ scale });
    const canvas = document.createElement('canvas');
    canvas.width = Math.ceil(vp.width);
    canvas.height = Math.ceil(vp.height);
    await page.render({
        canvas,
        canvasContext: canvas.getContext('2d')!,
        viewport: vp,
    }).promise;

    return new Promise((resolve) =>
        canvas.toBlob((b) => resolve(b), 'image/jpeg', 0.8),
    );
}

/** Photos of paper pages → A4 PDF, each photo fitted on its own page. */
export async function imagesToPdf(files: Blob[]): Promise<Blob> {
    const { PDFDocument } = await import('pdf-lib');
    const pdf = await PDFDocument.create();
    const A4: [number, number] = [595.28, 841.89];
    const margin = 22;

    for (const file of files) {
        const jpeg = await toJpegBytes(file);
        const image = await pdf.embedJpg(jpeg);
        const landscape = image.width > image.height;
        const [pw, ph] = landscape ? [A4[1], A4[0]] : A4;
        const page = pdf.addPage([pw, ph]);
        const scale = Math.min(
            (pw - 2 * margin) / image.width,
            (ph - 2 * margin) / image.height,
        );
        const w = image.width * scale;
        const h = image.height * scale;
        page.drawImage(image, {
            x: (pw - w) / 2,
            y: (ph - h) / 2,
            width: w,
            height: h,
        });
    }

    return new Blob([(await pdf.save()) as Uint8Array<ArrayBuffer>], {
        type: 'application/pdf',
    });
}

/** Re-encode any browser-readable image (with EXIF rotation) as a ≤2400 px JPEG. */
export async function toJpegBytes(
    file: Blob,
    maxSide = 2400,
): Promise<Uint8Array> {
    const bitmap = await createImageBitmap(await decodable(file), {
        imageOrientation: 'from-image',
    });
    const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    const ctx = canvas.getContext('2d')!;
    // JPEG has no transparency: without this a see-through PNG turns black.
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();
    const blob: Blob = await new Promise((resolve, reject) =>
        canvas.toBlob(
            (b) => (b ? resolve(b) : reject(new Error('encode'))),
            'image/jpeg',
            0.9,
        ),
    );

    return new Uint8Array(await blob.arrayBuffer());
}

/** HEIC → JPEG only when the browser cannot open HEIC itself (§3: heic2any). */
export async function decodable(file: Blob): Promise<Blob> {
    const isHeic =
        /heic|heif/i.test(file.type) ||
        (file instanceof File && /\.(heic|heif)$/i.test(file.name));

    if (!isHeic) {
        return file;
    }

    try {
        const probe = await createImageBitmap(file);
        probe.close();

        return file;
    } catch {
        const heic2any = (await import('heic2any')).default;
        const out = await heic2any({
            blob: file,
            toType: 'image/jpeg',
            quality: 0.92,
        });

        return Array.isArray(out) ? out[0] : out;
    }
}

export function isImage(file: File): boolean {
    return (
        file.type.startsWith('image/') ||
        /\.(jpe?g|png|webp|heic|heif)$/i.test(file.name)
    );
}

export function isPdf(file: File): boolean {
    return file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
}

export function isWord(file: File): boolean {
    return (
        /\.(docx?|DOCX?)$/.test(file.name) ||
        /msword|wordprocessingml/.test(file.type)
    );
}
