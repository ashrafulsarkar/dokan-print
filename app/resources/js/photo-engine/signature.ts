import { clamp, round2 } from './geometry';
import type { Box } from './types';

/**
 * Signature presets (Teletalk স্বাক্ষর, 300×80 px): no face, so instead of face detection
 * the engine finds the ink on the paper and crops around it with a little margin, at the
 * preset's aspect ratio. Pure functions, unit-tested.
 */

/** Otsu's threshold on a 256-bin grey histogram. */
export function otsuThreshold(hist: ArrayLike<number>): number {
    let total = 0;
    let sum = 0;

    for (let i = 0; i < 256; i++) {
        total += hist[i];
        sum += i * hist[i];
    }

    let sumB = 0;
    let wB = 0;
    let best = 0;
    let threshold = 127;

    for (let t = 0; t < 256; t++) {
        wB += hist[t];

        if (wB === 0) {
            continue;
        }

        const wF = total - wB;

        if (wF === 0) {
            break;
        }

        sumB += t * hist[t];
        const mB = sumB / wB;
        const mF = (sum - sumB) / wF;
        const between = wB * wF * (mB - mF) ** 2;

        if (between > best) {
            best = between;
            threshold = t;
        }
    }

    return threshold;
}

/**
 * Bounding box of the ink (pixels at or below the threshold) in a grey image, ignoring a
 * thin border where shadows and paper edges usually are. Null when there is no clear ink.
 */
export function inkBounds(
    gray: ArrayLike<number>,
    w: number,
    h: number,
): Box | null {
    const hist = new Uint32Array(256);

    for (let i = 0; i < w * h; i++) {
        hist[Math.max(0, Math.min(255, Math.round(gray[i])))]++;
    }

    const threshold = Math.min(otsuThreshold(hist), 200);
    const border = Math.round(Math.min(w, h) * 0.03);
    // Rows/columns need a few ink pixels to count, so dust and noise are skipped.
    const minRun = Math.max(2, Math.round(Math.min(w, h) * 0.004));
    const cols = new Uint32Array(w);
    const rows = new Uint32Array(h);
    let ink = 0;

    for (let y = border; y < h - border; y++) {
        for (let x = border; x < w - border; x++) {
            if (gray[y * w + x] <= threshold) {
                cols[x]++;
                rows[y]++;
                ink++;
            }
        }
    }

    const area = (w - 2 * border) * (h - 2 * border);

    // Nearly nothing, or nearly everything, dark: not a signature on paper.
    if (ink < area * 0.001 || ink > area * 0.5) {
        return null;
    }

    const first = (a: Uint32Array) => a.findIndex((v) => v >= minRun);
    const last = (a: Uint32Array) => {
        for (let i = a.length - 1; i >= 0; i--) {
            if (a[i] >= minRun) {
                return i;
            }
        }

        return -1;
    };

    const x0 = first(cols);
    const x1 = last(cols);
    const y0 = first(rows);
    const y1 = last(rows);

    if (x0 < 0 || y0 < 0 || x1 <= x0 || y1 <= y0) {
        return null;
    }

    return { x: x0, y: y0, w: x1 - x0 + 1, h: y1 - y0 + 1 };
}

/** Crop box around the ink: 12% margin, the preset's aspect ratio, inside the image. */
export function signatureCrop(
    ink: Box | null,
    imgW: number,
    imgH: number,
    aspect: number,
): Box {
    const base = ink ?? { x: 0, y: imgH * 0.25, w: imgW, h: imgH * 0.5 };
    let w = base.w * 1.24;
    let h = base.h * 1.24;

    if (w / h > aspect) {
        h = w / aspect;
    } else {
        w = h * aspect;
    }

    // Never larger than the picture (keep the ratio).
    const fit = Math.min(1, imgW / w, imgH / h);
    w *= fit;
    h *= fit;

    const cx = base.x + base.w / 2;
    const cy = base.y + base.h / 2;

    return {
        x: round2(clamp(cx - w / 2, 0, imgW - w)),
        y: round2(clamp(cy - h / 2, 0, imgH - h)),
        w: round2(w),
        h: round2(h),
    };
}
