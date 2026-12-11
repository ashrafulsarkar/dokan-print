/** Canvas helpers that work in a Web Worker (OffscreenCanvas) and on the main thread. */

export type AnyCanvas = OffscreenCanvas | HTMLCanvasElement;
export type Ctx2D =
    | OffscreenCanvasRenderingContext2D
    | CanvasRenderingContext2D;

export function createCanvas(w: number, h: number): AnyCanvas {
    if (typeof OffscreenCanvas !== 'undefined') {
        return new OffscreenCanvas(
            Math.max(1, Math.round(w)),
            Math.max(1, Math.round(h)),
        );
    }

    const c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(w));
    c.height = Math.max(1, Math.round(h));

    return c;
}

export function ctx2d(
    canvas: AnyCanvas,
    opts?: CanvasRenderingContext2DSettings,
): Ctx2D {
    const ctx = canvas.getContext('2d', opts) as Ctx2D | null;

    if (!ctx) {
        throw new Error('2D canvas not available');
    }

    return ctx;
}

export async function canvasToBlob(
    canvas: AnyCanvas,
    type: string,
    quality?: number,
): Promise<Blob> {
    if ('convertToBlob' in canvas) {
        return canvas.convertToBlob({ type, quality });
    }

    return new Promise((resolve, reject) =>
        (canvas as HTMLCanvasElement).toBlob(
            (b) => (b ? resolve(b) : reject(new Error('toBlob failed'))),
            type,
            quality,
        ),
    );
}

/**
 * JPEG, optionally under a KB limit (e.g. Teletalk ≤100 KB). Binary search on quality;
 * the server only checks the size (§6.2).
 */
export async function encodeJpeg(
    canvas: AnyCanvas,
    maxKb?: number | null,
    quality = 0.92,
): Promise<Blob> {
    const first = await canvasToBlob(canvas, 'image/jpeg', quality);

    if (!maxKb || first.size <= maxKb * 1024) {
        return first;
    }

    let lo = 0.3;
    let hi = quality;
    let best: Blob | null = null;

    for (let i = 0; i < 7; i++) {
        const q = (lo + hi) / 2;
        const blob = await canvasToBlob(canvas, 'image/jpeg', q);

        if (blob.size <= maxKb * 1024) {
            best = blob;
            lo = q;
        } else {
            hi = q;
        }
    }

    return best ?? canvasToBlob(canvas, 'image/jpeg', 0.3);
}

/** Read a photo with EXIF orientation applied (§6.2-1). */
export async function decodeImage(file: Blob): Promise<ImageBitmap> {
    return createImageBitmap(file, { imageOrientation: 'from-image' });
}

export function drawScaled(
    source: CanvasImageSource,
    w: number,
    h: number,
): AnyCanvas {
    const canvas = createCanvas(w, h);
    const ctx = ctx2d(canvas);
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(source, 0, 0, w, h);

    return canvas;
}
