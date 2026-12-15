/**
 * Person confidence for the whole photo (§6.2-5). The selfie segmenter sees only 256×256
 * pixels, so on a tall phone photo the head gets very few of them and a window grille or a
 * door behind it leaks into the mask. The head and shoulders are therefore segmented again
 * in close-ups around the face, and the averaged close-ups replace the coarse answer there.
 */
import { createCanvas, ctx2d } from './canvas';
import type { AnyCanvas } from './canvas';
import { resample, sample } from './mask';
import type { Models } from './models';
import type { Box } from './types';

/** The segmenter's own input size. */
const INPUT = 256;
/** Close-up sides, in face-box widths. Different framings make different mistakes. */
const CLOSE_UPS = [2.2, 2.6, 3.2];
/** Share of a close-up's side over which it fades into the rest. */
const FEATHER = 0.08;

export interface CloseUp {
    box: Box;
    /** size×size confidence 0..1, stretched over `box`. */
    grid: Float32Array;
    size: number;
}

/** Square boxes around the face, a little lower than centred so the shoulders are in. */
export function closeUpBoxes(face: Box): Box[] {
    const cx = face.x + face.w / 2;
    const cy = face.y + face.h / 2;

    return CLOSE_UPS.map((k) => {
        const side = Math.max(face.w, face.h) * k;

        return { x: cx - side / 2, y: cy - side * 0.48, w: side, h: side };
    });
}

/** Average the close-ups and fade them into the whole-photo confidence (changed in place). */
export function blendCloseUps(
    confidence: Float32Array,
    w: number,
    h: number,
    closeUps: CloseUp[],
): void {
    if (!closeUps.length) {
        return;
    }

    const sum = new Float32Array(w * h);
    const weight = new Float32Array(w * h);
    const cover = new Float32Array(w * h);

    for (const { box, grid, size } of closeUps) {
        const x0 = Math.max(0, Math.ceil(box.x));
        const y0 = Math.max(0, Math.ceil(box.y));
        const x1 = Math.min(w, Math.floor(box.x + box.w));
        const y1 = Math.min(h, Math.floor(box.y + box.h));
        const fade = box.w * FEATHER;
        // A side outside the photo has nothing to fade into.
        const left = box.x > 0;
        const top = box.y > 0;
        const right = box.x + box.w < w;
        const bottom = box.y + box.h < h;

        for (let y = y0; y < y1; y++) {
            const gy = ((y + 0.5 - box.y) / box.h) * size - 0.5;
            const dy = Math.min(
                top ? y + 0.5 - box.y : fade,
                bottom ? box.y + box.h - y - 0.5 : fade,
            );

            for (let x = x0; x < x1; x++) {
                const d = Math.min(
                    dy,
                    left ? x + 0.5 - box.x : fade,
                    right ? box.x + box.w - x - 0.5 : fade,
                );
                const wgt = Math.min(1, Math.max(0, d / fade));
                const i = y * w + x;
                const gx = ((x + 0.5 - box.x) / box.w) * size - 0.5;
                sum[i] += wgt * sample(grid, size, size, gx, gy);
                weight[i] += wgt;
                cover[i] = Math.max(cover[i], wgt);
            }
        }
    }

    for (let i = 0; i < confidence.length; i++) {
        if (weight[i] > 0) {
            confidence[i] += cover[i] * (sum[i] / weight[i] - confidence[i]);
        }
    }
}

/** Segment one part of the photo at the model's own size (grey where it leaves the photo). */
function segmentBox(
    image: AnyCanvas,
    box: Box,
    models: Models,
): Float32Array | null {
    const canvas = createCanvas(INPUT, INPUT);
    const ctx = ctx2d(canvas);
    const kx = INPUT / box.w;
    const ky = INPUT / box.h;
    ctx.fillStyle = '#808080';
    ctx.fillRect(0, 0, INPUT, INPUT);
    ctx.imageSmoothingQuality = 'high';
    ctx.setTransform(kx, 0, 0, ky, -box.x * kx, -box.y * ky);
    ctx.drawImage(image, 0, 0);

    return models.segment(canvas);
}

/** Confidence 0..1 per pixel of `image`; null when the segmenter gives no answer. */
export function segmentPerson(
    image: AnyCanvas,
    face: Box | null,
    models: Models,
): Float32Array | null {
    const { width: w, height: h } = image;
    const whole = segmentBox(image, { x: 0, y: 0, w, h }, models);

    if (!whole) {
        return null;
    }

    const confidence = resample(whole, INPUT, INPUT, w, h);
    const closeUps: CloseUp[] = [];

    for (const box of face ? closeUpBoxes(face) : []) {
        const grid = segmentBox(image, box, models);

        if (grid) {
            closeUps.push({ box, grid, size: INPUT });
        }
    }

    blendCloseUps(confidence, w, h, closeUps);

    return confidence;
}
