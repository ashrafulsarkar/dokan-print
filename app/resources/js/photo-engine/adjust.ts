/**
 * Pixel adjustments shared by the auto pipeline and the shop's editor (§6.2-6, §6.3).
 * Pure functions on RGBA buffers so they behave the same in a worker, on the main
 * thread and in tests.
 */
import { clamp } from './geometry';

export interface Adjustments {
    brightness: number; // -100..100
    contrast: number; // -100..100
    saturation: number; // -100..100
}

export function applyAdjustments(
    data: Uint8ClampedArray,
    adj: Adjustments,
): void {
    if (!adj.brightness && !adj.contrast && !adj.saturation) {
        return;
    }

    const b = adj.brightness * 1.28;
    const c = 1 + adj.contrast / 100;
    const s = 1 + adj.saturation / 100;

    for (let i = 0; i < data.length; i += 4) {
        let r = data[i];
        let g = data[i + 1];
        let bl = data[i + 2];

        if (s !== 1) {
            const gray = 0.299 * r + 0.587 * g + 0.114 * bl;
            r = gray + (r - gray) * s;
            g = gray + (g - gray) * s;
            bl = gray + (bl - gray) * s;
        }

        data[i] = (r - 128) * c + 128 + b;
        data[i + 1] = (g - 128) * c + 128 + b;
        data[i + 2] = (bl - 128) * c + 128 + b;
    }
}

/** Luminance histogram (256 bins) of an RGBA buffer, optionally sampling every n-th pixel. */
export function luminanceHistogram(
    data: Uint8ClampedArray,
    step = 1,
): Uint32Array {
    const hist = new Uint32Array(256);

    for (let i = 0; i < data.length; i += 4 * step) {
        hist[
            Math.round(
                0.299 * data[i] + 0.587 * data[i + 1] + 0.114 * data[i + 2],
            )
        ]++;
    }

    return hist;
}

function percentile(hist: Uint32Array, p: number): number {
    const total = hist.reduce((a, v) => a + v, 0);
    let acc = 0;

    for (let i = 0; i < 256; i++) {
        acc += hist[i];
        if (acc >= total * p) {
            return i;
        }
    }

    return 255;
}

/**
 * Automatic brightness/contrast from the face histogram — numbers only, the image is
 * not changed here (§6.2-6). Aims for a mid-tone face with a healthy spread.
 */
export function autoLevels(hist: Uint32Array): {
    brightness: number;
    contrast: number;
} {
    const total = hist.reduce((a, v) => a + v, 0);

    if (total === 0) {
        return { brightness: 0, contrast: 0 };
    }

    let sum = 0;
    for (let i = 0; i < 256; i++) {
        sum += i * hist[i];
    }

    const mean = sum / total;
    const spread = Math.max(1, percentile(hist, 0.95) - percentile(hist, 0.05));

    const brightness = clamp(Math.round(((150 - mean) / 128) * 45), -30, 35);
    const contrast = clamp(Math.round((150 / spread - 1) * 40), -20, 30);

    return { brightness, contrast };
}
