import type { Box, FaceDetection, Point, PresetRules, Warning } from './types';

/** Tilt correction is limited to ±15° (§6.2-3). */
export const MAX_TILT = 15;

/**
 * BlazeFace boxes run from about the eyebrows to the chin. The whole head (crown to
 * chin, including hair) is roughly this much taller.
 */
export const HEAD_FROM_FACE_BOX = 1.45;

export function clamp(v: number, lo: number, hi: number): number {
    return Math.min(hi, Math.max(lo, v));
}

/** Angle of the eye line in degrees (positive = right side lower, i.e. head tilted clockwise). */
export function eyeLineAngle(eyes: [Point, Point]): number {
    const [a, b] = eyes[0].x <= eyes[1].x ? eyes : [eyes[1], eyes[0]];

    return (Math.atan2(b.y - a.y, b.x - a.x) * 180) / Math.PI;
}

/** Rotation to apply so the eyes are level, clamped to ±15°. */
export function levellingRotation(eyes: [Point, Point]): number {
    return round2(clamp(-eyeLineAngle(eyes), -MAX_TILT, MAX_TILT));
}

/** Rotate a point about a centre (canvas convention: y down, positive = clockwise). */
export function rotatePoint(p: Point, center: Point, degrees: number): Point {
    const t = (degrees * Math.PI) / 180;
    const dx = p.x - center.x;
    const dy = p.y - center.y;

    return {
        x: center.x + dx * Math.cos(t) - dy * Math.sin(t),
        y: center.y + dx * Math.sin(t) + dy * Math.cos(t),
    };
}

/**
 * Turning the photo by hand: `rotation` is about the photo's centre, so the crop box moves
 * along to keep what is at `pivot` (a share of the crop's width and height) in its place.
 */
export function turnCrop(
    box: Box,
    from: number,
    to: number,
    imgW: number,
    imgH: number,
    pivot: Point,
): Box {
    const p = { x: box.x + box.w * pivot.x, y: box.y + box.h * pivot.y };
    const q = rotatePoint(p, { x: imgW / 2, y: imgH / 2 }, to - from);

    return { ...box, x: box.x + q.x - p.x, y: box.y + q.y - p.y };
}

/**
 * The crop for a preset: head height and eye line at the preset's ratios (§6.2-4),
 * centred between the eyes, in the rotated image frame.
 */
export function computeCropBox(
    face: FaceDetection,
    imgW: number,
    imgH: number,
    rotation: number,
    preset: PresetRules,
): Box {
    const center = { x: imgW / 2, y: imgH / 2 };
    const eyes = face.eyes.map((e) => rotatePoint(e, center, rotation)) as [
        Point,
        Point,
    ];
    const eyeMid = {
        x: (eyes[0].x + eyes[1].x) / 2,
        y: (eyes[0].y + eyes[1].y) / 2,
    };

    // The face box height barely changes with small rotations, so use it as is.
    const headHeight = face.box.h * HEAD_FROM_FACE_BOX;
    const h = headHeight / preset.head_height_ratio;
    const w = h * (preset.width_px / preset.height_px);

    return {
        x: round2(eyeMid.x - w / 2),
        y: round2(eyeMid.y - preset.eye_line_ratio * h),
        w: round2(w),
        h: round2(h),
    };
}

/** A centred crop of the right ratio, used when no face is found (manual fix later). */
export function centredCropBox(
    imgW: number,
    imgH: number,
    preset: PresetRules,
): Box {
    const ratio = preset.width_px / preset.height_px;
    let w = imgW * 0.9;
    let h = w / ratio;

    if (h > imgH * 0.9) {
        h = imgH * 0.9;
        w = h * ratio;
    }

    return {
        x: round2((imgW - w) / 2),
        y: round2((imgH - h) / 2),
        w: round2(w),
        h: round2(h),
    };
}

/** Faces that count: confident and at least 30 % the height of the largest one. */
export function significantFaces(faces: FaceDetection[]): FaceDetection[] {
    const confident = faces.filter((f) => f.score >= 0.6);
    const largest = Math.max(0, ...confident.map((f) => f.box.h));

    return confident
        .filter((f) => f.box.h >= largest * 0.3)
        .sort((a, b) => b.box.h - a.box.h);
}

/** Fraction of the crop that lies outside the image. */
export function outsideFraction(box: Box, imgW: number, imgH: number): number {
    const ow = Math.max(0, Math.min(box.x + box.w, imgW) - Math.max(box.x, 0));
    const oh = Math.max(0, Math.min(box.y + box.h, imgH) - Math.max(box.y, 0));

    return 1 - (ow * oh) / (box.w * box.h);
}

export interface WarningInput {
    faces: FaceDetection[];
    imgW: number;
    imgH: number;
    crop: Box | null;
    rawAngle: number | null;
    blurScore: number | null;
    preset: PresetRules;
}

/** Laplacian variance below this (on a ≤256 px face crop) is treated as blurry. */
export const BLUR_THRESHOLD = 60;

/** Quality checks (§6.2-7). */
export function computeWarnings(input: WarningInput): Warning[] {
    const warnings: Warning[] = [];
    const faces = significantFaces(input.faces);

    if (faces.length === 0) {
        return ['no_face'];
    }

    if (faces.length > 1) {
        warnings.push('multi_face');
    }

    if (input.crop && input.crop.h < input.preset.height_px * 0.6) {
        warnings.push('low_res');
    }

    if (input.blurScore !== null && input.blurScore < BLUR_THRESHOLD) {
        warnings.push('blurry');
    }

    if (input.rawAngle !== null && Math.abs(input.rawAngle) > MAX_TILT) {
        warnings.push('tilted');
    }

    const f = faces[0].box;
    const touchesEdge =
        f.x <= 2 ||
        f.y <= 2 ||
        f.x + f.w >= input.imgW - 2 ||
        f.y + f.h >= input.imgH - 2;
    if (
        touchesEdge ||
        (input.crop &&
            outsideFraction(input.crop, input.imgW, input.imgH) > 0.02)
    ) {
        warnings.push('cut_off');
    }

    return warnings;
}

/** Scale (w, h) so the long side is at most `max`. */
export function fitWithin(
    w: number,
    h: number,
    max: number,
): { w: number; h: number; scale: number } {
    const scale = Math.min(1, max / Math.max(w, h));

    return { w: Math.round(w * scale), h: Math.round(h * scale), scale };
}

export function round2(v: number): number {
    return Math.round(v * 100) / 100;
}
