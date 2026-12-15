import { autoLevels, luminanceHistogram } from './adjust';
import { laplacianVariance, toGray } from './blur';
import {
    canvasToBlob,
    createCanvas,
    ctx2d,
    decodeImage,
    drawScaled,
    encodeJpeg,
} from './canvas';
import type { AnyCanvas } from './canvas';
import {
    centredCropBox,
    clamp,
    computeCropBox,
    computeWarnings,
    eyeLineAngle,
    fitWithin,
    levellingRotation,
    significantFaces,
} from './geometry';
import { findFaces } from './faces';
import { dropForeign, refineMask, resample } from './mask';
import { MATTE_SIZE, matteBox } from './matting';
import type { Matting } from './matting';
import type { Models } from './models';
import { render } from './render';
import { blendCloseUps, segmentPerson } from './segment';
import { inkBounds, signatureCrop } from './signature';
import type {
    Analysis,
    Box,
    EngineResult,
    PhotoParams,
    PresetRules,
} from './types';
import { ENGINE_VERSION } from './types';

export const MAX_SIDE = 2400;

export interface ProcessOptions {
    processedOn?: 'customer' | 'dashboard' | 'agent';
    /** Override the preset's default background ('original' keeps it). */
    background?: string | null;
    maxSide?: number;
}

/** Working state kept so a size change can be re-rendered without detecting again. */
export interface Prepared {
    image: AnyCanvas;
    mask: AnyCanvas | null;
    analysis: Analysis;
}

/** Steps 1–6 of §6.2: read, straighten (EXIF), resize, find the face, mask, measure. */
export async function prepare(
    file: Blob,
    models: Models,
    maxSide = MAX_SIDE,
    matting: Matting | null = null,
): Promise<Prepared> {
    const bitmap = await decodeImage(file);
    const size = fitWithin(bitmap.width, bitmap.height, maxSide);
    const image = drawScaled(bitmap, size.w, size.h);
    bitmap.close?.();

    const faces = findFaces(image, models);
    const main = significantFaces(faces)[0] ?? null;
    const mask = await personMask(image, main?.box ?? null, models, matting);
    let blurScore: number | null = null;
    let levels = { brightness: 0, contrast: 0 };

    if (main) {
        const region = faceRegion(image, main.box);
        blurScore = laplacianVariance(
            toGray(region.data),
            region.width,
            region.height,
        );
        levels = autoLevels(luminanceHistogram(region.data, 2));
    }

    // Ink on paper, for signature presets (cheap: measured on a ≤512 px copy).
    const page = pageRegion(image);
    const pageLevels = autoLevels(luminanceHistogram(page.data, 2));
    const inkSmall = inkBounds(toGray(page.data), page.width, page.height);
    const k = size.w / page.width;

    return {
        image,
        mask,
        analysis: {
            width: size.w,
            height: size.h,
            faces,
            blurScore,
            autoBrightness: levels.brightness,
            autoContrast: levels.contrast,
            inkBox: inkSmall
                ? {
                      x: inkSmall.x * k,
                      y: inkSmall.y * k,
                      w: inkSmall.w * k,
                      h: inkSmall.h * k,
                  }
                : null,
            pageBrightness: pageLevels.brightness,
            pageContrast: pageLevels.contrast,
        },
    };
}

/** Steps 4, 7, 8: crop for a preset, warnings, and the automatic parameters. */
export function autoParams(
    analysis: Analysis,
    preset: PresetRules,
    options: ProcessOptions = {},
): { params: PhotoParams; warnings: ReturnType<typeof computeWarnings> } {
    if (preset.subject === 'signature') {
        return {
            params: {
                crop_box: signatureCrop(
                    analysis.inkBox ?? null,
                    analysis.width,
                    analysis.height,
                    preset.width_px / preset.height_px,
                ),
                rotation: 0,
                // No person to cut out: the paper itself is made white by the levels.
                background: null,
                brightness: analysis.pageBrightness ?? 0,
                contrast: Math.max(20, analysis.pageContrast ?? 0),
                saturation: -100,
                auto: true,
                engine_version: ENGINE_VERSION,
                preset_id: preset.id,
                processed_on: options.processedOn ?? 'customer',
            },
            warnings: [],
        };
    }

    const main = significantFaces(analysis.faces)[0] ?? null;
    const rawAngle = main ? eyeLineAngle(main.eyes) : null;
    const rotation = main ? levellingRotation(main.eyes) : 0;
    const crop: Box = main
        ? computeCropBox(
              main,
              analysis.width,
              analysis.height,
              rotation,
              preset,
          )
        : centredCropBox(analysis.width, analysis.height, preset);

    const background =
        options.background === 'original'
            ? null
            : (options.background ?? preset.background ?? '#ffffff');

    return {
        params: {
            crop_box: crop,
            rotation,
            background,
            brightness: analysis.autoBrightness,
            contrast: analysis.autoContrast,
            saturation: 0,
            auto: true,
            engine_version: ENGINE_VERSION,
            preset_id: preset.id,
            processed_on: options.processedOn ?? 'customer',
        },
        warnings: computeWarnings({
            faces: analysis.faces,
            imgW: analysis.width,
            imgH: analysis.height,
            crop: main ? crop : null,
            rawAngle,
            blurScore: analysis.blurScore,
            preset,
        }),
    };
}

/** The whole automatic pipeline for one photo (§6.2). */
export async function processPhoto(
    file: Blob,
    preset: PresetRules,
    models: Models,
    options: ProcessOptions = {},
    matting: Matting | null = null,
): Promise<EngineResult & { prepared: Prepared }> {
    const prepared = await prepare(
        file,
        models,
        options.maxSide,
        // A signature has no person to cut out.
        preset.subject === 'signature' ? null : matting,
    );
    const { params, warnings } = autoParams(prepared.analysis, preset, options);

    // Without a mask a colour background is impossible; keep the original then.
    if (!prepared.mask) {
        params.background = null;
    }

    return {
        ...(await outputs(prepared, preset, params)),
        warnings,
        analysis: prepared.analysis,
        prepared,
    };
}

/** Render final + thumbnail (+ straightened/mask files) for given params. */
export async function outputs(
    prepared: Prepared,
    preset: PresetRules,
    params: PhotoParams,
): Promise<{
    straightened: Blob;
    mask: Blob | null;
    final: Blob;
    thumb: Blob;
    params: PhotoParams;
}> {
    const finalCanvas = render(prepared.image, prepared.mask, params, preset);
    const final = await encodeJpeg(finalCanvas, preset.max_kb);
    const thumbSize = fitWithin(finalCanvas.width, finalCanvas.height, 240);
    const thumb = await canvasToBlob(
        drawScaled(finalCanvas, thumbSize.w, thumbSize.h),
        'image/jpeg',
        0.8,
    );

    return {
        straightened: await canvasToBlob(prepared.image, 'image/jpeg', 0.92),
        mask: prepared.mask
            ? await canvasToBlob(prepared.mask, 'image/png')
            : null,
        final,
        thumb,
        params,
    };
}

/**
 * White-on-black mask of the person, same size as the image. The precise model cuts out
 * the head and shoulders when there is one; the segmenter does the rest of the photo, and
 * all of it on a computer without the model.
 */
async function personMask(
    image: AnyCanvas,
    face: Box | null,
    models: Models,
    matting: Matting | null,
): Promise<AnyCanvas | null> {
    const { width: w, height: h } = image;

    if (matting) {
        try {
            const box = matteBox(face, w, h);
            const grid = await matting.matte(image, box);
            const rest = segmentPerson(image, null, models);
            const alpha = rest
                ? refinedAlpha(rest, image, null)
                : new Float32Array(w * h);
            blendCloseUps(alpha, w, h, [
                {
                    box,
                    grid: cleanMatte(grid, image, box, face),
                    size: MATTE_SIZE,
                },
            ]);

            return maskCanvas(alpha, w, h);
        } catch (e) {
            console.warn(
                '[photo-engine] precise model failed, using the small one:',
                (e as Error).message,
            );
        }
    }

    const confidence = segmentPerson(image, face, models);

    return confidence
        ? maskCanvas(refinedAlpha(confidence, image, face), w, h)
        : null;
}

/** The precise cut-out without scraps of the old background around the head. */
function cleanMatte(
    grid: Float32Array,
    image: AnyCanvas,
    box: Box,
    face: Box | null,
): Float32Array {
    if (!face) {
        return grid;
    }

    // Compared at no more than 512 px: plenty to tell hair from flowers.
    const { w, h } = fitWithin(box.w, box.h, 512);
    const part = createCanvas(w, h);
    const ctx = ctx2d(part, { willReadFrequently: true });
    ctx.drawImage(image, box.x, box.y, box.w, box.h, 0, 0, w, h);
    const small = resample(grid, MATTE_SIZE, MATTE_SIZE, w, h);
    const clean = dropForeign(
        small,
        ctx.getImageData(0, 0, w, h).data,
        w,
        h,
        (face.w / box.w) * w * 0.2,
    );
    // How much was kept, applied to the full-size cut-out so its fine hair stays sharp.
    const kept = resample(
        clean.map((v, i) => (small[i] > 0.02 ? v / small[i] : 1)),
        w,
        h,
        MATTE_SIZE,
        MATTE_SIZE,
    );

    return grid.map((v, i) => v * kept[i]);
}

/** Segmenter confidence with its edges snapped to the photo's own lines (mask.ts). */
function refinedAlpha(
    confidence: Float32Array,
    image: AnyCanvas,
    face: Box | null,
): Float32Array {
    const w = image.width;
    const h = image.height;
    const pixels = ctx2d(image, { willReadFrequently: true }).getImageData(
        0,
        0,
        w,
        h,
    ).data;
    // Around a face the segmenter worked on close-ups, so its edge is off by only a few
    // percent of the face: refine finer and nearer.
    return face
        ? refineMask(confidence, pixels, w, h, 1024, face.w / 60)
        : refineMask(confidence, pixels, w, h);
}

function maskCanvas(alpha: Float32Array, w: number, h: number): AnyCanvas {
    const canvas = createCanvas(w, h);
    const ctx = ctx2d(canvas);
    const img = ctx.createImageData(w, h);

    for (let i = 0; i < w * h; i++) {
        const v = Math.round(alpha[i] * 255);
        img.data[i * 4] = v;
        img.data[i * 4 + 1] = v;
        img.data[i * 4 + 2] = v;
        img.data[i * 4 + 3] = 255;
    }

    ctx.putImageData(img, 0, 0);

    return canvas;
}

/** The whole picture scaled to ≤512 px, for ink and page-level measurements. */
function pageRegion(image: AnyCanvas): ImageData {
    const size = fitWithin(image.width, image.height, 512);
    const canvas = createCanvas(size.w, size.h);
    const ctx = ctx2d(canvas, { willReadFrequently: true });
    ctx.drawImage(image, 0, 0, size.w, size.h);

    return ctx.getImageData(0, 0, size.w, size.h);
}

/** Face region scaled to ≤256 px, for blur and brightness measurements. */
function faceRegion(image: AnyCanvas, box: Box): ImageData {
    const x = clamp(box.x, 0, image.width - 1);
    const y = clamp(box.y, 0, image.height - 1);
    const w = clamp(box.w, 1, image.width - x);
    const h = clamp(box.h, 1, image.height - y);
    const size = fitWithin(w, h, 256);
    const canvas = createCanvas(size.w, size.h);
    const ctx = ctx2d(canvas, { willReadFrequently: true });
    ctx.drawImage(image, x, y, w, h, 0, 0, size.w, size.h);

    return ctx.getImageData(0, 0, size.w, size.h);
}
