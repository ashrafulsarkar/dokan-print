import { applyAdjustments } from './adjust';
import { createCanvas, ctx2d, encodeJpeg } from './canvas';
import type { AnyCanvas } from './canvas';
import type { PhotoParams, PresetRules } from './types';

/**
 * The single render function (§6.2-8): straightened image + mask + background colour +
 * crop + rotation + brightness → the preset's pixel size. The shop's editor calls the
 * same function, so preview and print are identical.
 */
export function render(
    source: CanvasImageSource & { width: number; height: number },
    mask: (CanvasImageSource & { width: number; height: number }) | null,
    params: PhotoParams,
    preset: PresetRules,
): AnyCanvas {
    const W = preset.width_px;
    const H = preset.height_px;
    const { crop_box: box } = params;

    const transform = (
        ctx: OffscreenCanvasRenderingContext2D | CanvasRenderingContext2D,
    ) => {
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.scale(W / box.w, H / box.h);
        ctx.translate(-box.x, -box.y);
        ctx.translate(source.width / 2, source.height / 2);
        ctx.rotate((params.rotation * Math.PI) / 180);
        ctx.translate(
            -(source.width as number) / 2,
            -(source.height as number) / 2,
        );
    };

    // 1. The person (whole photo) with adjustments.
    const person = createCanvas(W, H);
    const pctx = ctx2d(person, { willReadFrequently: true });
    pctx.fillStyle = params.background ?? '#ffffff';
    pctx.fillRect(0, 0, W, H);
    pctx.imageSmoothingQuality = 'high';
    transform(pctx);
    pctx.drawImage(source, 0, 0);
    pctx.setTransform(1, 0, 0, 1, 0, 0);

    const img = pctx.getImageData(0, 0, W, H);
    applyAdjustments(img.data, params);

    // 2. Background colour through the mask, if asked for.
    if (params.background && mask) {
        const m = createCanvas(W, H);
        const mctx = ctx2d(m, { willReadFrequently: true });
        mctx.fillStyle = '#000';
        mctx.fillRect(0, 0, W, H);
        mctx.imageSmoothingQuality = 'high';
        transform(mctx);
        mctx.drawImage(mask, 0, 0);
        const alpha = mctx.getImageData(0, 0, W, H).data;
        const [br, bg, bb] = hexToRgb(params.background);

        for (let i = 0; i < img.data.length; i += 4) {
            const a = alpha[i] / 255;
            img.data[i] = img.data[i] * a + br * (1 - a);
            img.data[i + 1] = img.data[i + 1] * a + bg * (1 - a);
            img.data[i + 2] = img.data[i + 2] * a + bb * (1 - a);
        }
    }

    pctx.putImageData(img, 0, 0);

    return person;
}

export async function renderJpeg(
    source: Parameters<typeof render>[0],
    mask: Parameters<typeof render>[1],
    params: PhotoParams,
    preset: PresetRules,
): Promise<Blob> {
    return encodeJpeg(render(source, mask, params, preset), preset.max_kb);
}

export function hexToRgb(hex: string): [number, number, number] {
    const v = parseInt(hex.replace('#', ''), 16);

    return [(v >> 16) & 255, (v >> 8) & 255, v & 255];
}
