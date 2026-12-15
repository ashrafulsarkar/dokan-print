/**
 * Finding the face (§6.2-3). The detector sees only 128×128 pixels and is made for selfies,
 * so in a full-length photo the face is a few pixels wide and gets missed. When the whole
 * photo gives nothing, smaller and smaller overlapping parts are searched, and every find is
 * checked again in a close-up, which also puts the eyes in the right place.
 */
import { createCanvas, ctx2d } from './canvas';
import type { AnyCanvas } from './canvas';
import { significantFaces } from './geometry';
import type { Models } from './models';
import type { Box, FaceDetection } from './types';

/** Parts are drawn at this size; the detector shrinks them itself. */
const INPUT = 256;
/** Part sides as a share of the photo's short side. */
const PARTS = [0.7, 0.45, 0.28];
/** Close-up side in face widths: the framing the detector knows best. */
const CLOSE_UP = 2.5;
/** Leaves and cloth sometimes look like a face in one part; a real face scores high twice. */
const SURE = 0.75;
/** Below this share of the photo's short side a face is looked at again in a close-up. */
const SMALL = 0.25;

/** Overlapping square parts that cover the photo. */
export function searchBoxes(w: number, h: number, share: number): Box[] {
    const side = Math.min(w, h) * share;
    const starts = (length: number) => {
        const n = Math.ceil((length - side) / (side / 2)) + 1;

        return Array.from(
            { length: n },
            (_, i) => (i * (length - side)) / Math.max(1, n - 1),
        );
    };

    return starts(h).flatMap((y) =>
        starts(w).map((x) => ({ x, y, w: side, h: side })),
    );
}

function overlap(a: Box, b: Box): number {
    const w = Math.min(a.x + a.w, b.x + b.w) - Math.max(a.x, b.x);
    const h = Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y);

    return w > 0 && h > 0 ? (w * h) / Math.min(a.w * a.h, b.w * b.h) : 0;
}

/** One face is often found in several parts: keep the surest of those that overlap. */
export function dropRepeats(faces: FaceDetection[]): FaceDetection[] {
    const kept: FaceDetection[] = [];

    for (const f of [...faces].sort((a, b) => b.score - a.score)) {
        if (kept.every((k) => overlap(k.box, f.box) < 0.4)) {
            kept.push(f);
        }
    }

    return kept;
}

/** Detect in one square part; the answer is in the photo's own pixels. */
function detectIn(image: AnyCanvas, part: Box, models: Models) {
    const canvas = createCanvas(INPUT, INPUT);
    const ctx = ctx2d(canvas);
    const k = INPUT / part.w;
    ctx.fillStyle = '#808080';
    ctx.fillRect(0, 0, INPUT, INPUT);
    ctx.imageSmoothingQuality = 'high';
    ctx.setTransform(k, 0, 0, k, -part.x * k, -part.y * k);
    ctx.drawImage(image, 0, 0);

    const point = (p: { x: number; y: number }) => ({
        x: part.x + p.x / k,
        y: part.y + p.y / k,
    });

    return models.detectFaces(canvas, INPUT, INPUT).map((f): FaceDetection => ({
        box: { ...point(f.box), w: f.box.w / k, h: f.box.h / k },
        eyes: [point(f.eyes[0]), point(f.eyes[1])],
        score: f.score,
    }));
}

/** The same face seen in a close-up, or null when it is not there any more. */
function lookAgain(
    image: AnyCanvas,
    face: FaceDetection,
    models: Models,
): FaceDetection | null {
    const { x, y, w, h } = face.box;
    const side = Math.max(w, h) * CLOSE_UP;
    const part = {
        x: x + w / 2 - side / 2,
        y: y + h / 2 - side / 2,
        w: side,
        h: side,
    };

    return (
        detectIn(image, part, models)
            .filter((f) => overlap(f.box, face.box) > 0.4)
            .sort((a, b) => b.score - a.score)[0] ?? null
    );
}

export function findFaces(image: AnyCanvas, models: Models): FaceDetection[] {
    const { width: w, height: h } = image;
    const whole = models.detectFaces(image, w, h);

    if (significantFaces(whole).length) {
        return whole.map((f) =>
            f.box.w < Math.min(w, h) * SMALL
                ? (lookAgain(image, f, models) ?? f)
                : f,
        );
    }

    for (const share of PARTS) {
        const found = dropRepeats(
            searchBoxes(w, h, share).flatMap((part) =>
                detectIn(image, part, models),
            ),
        );
        const sure = dropRepeats(
            found.flatMap((f) => lookAgain(image, f, models) ?? []),
        ).filter((f) => f.score >= SURE);

        if (sure.length) {
            return sure;
        }
    }

    return whole;
}
