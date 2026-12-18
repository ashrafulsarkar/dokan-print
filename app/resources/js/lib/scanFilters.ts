import type { Pt } from './cardGeometry';
import { orderCorners } from './cardGeometry';
import type { Pixels } from './cardWarp';

/**
 * Document scan looks (like a phone scanner app), in plain JavaScript on RGBA pixels:
 * - original: as photographed;
 * - magic: the paper's light is evened out (shadows and yellow light go), so paper turns
 *   white and the ink stays in colour;
 * - gray: plain greyscale;
 * - bw: black ink on white paper, for text.
 */
export type ScanFilter = 'original' | 'magic' | 'gray' | 'bw';

export const SCAN_FILTERS: ScanFilter[] = ['magic', 'original', 'gray', 'bw'];

const luma = (r: number, g: number, b: number) =>
    0.299 * r + 0.587 * g + 0.114 * b;

export function applyFilter(
    src: Pixels,
    filter: ScanFilter,
): Uint8ClampedArray {
    const { data, width, height } = src;
    const out = new Uint8ClampedArray(data);

    if (filter === 'original') {
        return out;
    }

    if (filter === 'gray') {
        for (let i = 0; i < data.length; i += 4) {
            const v = luma(data[i], data[i + 1], data[i + 2]);
            out[i] = out[i + 1] = out[i + 2] = v;
        }

        return out;
    }

    const bg = paperLight(src);
    const gain = filter === 'magic' ? paperBalance(src, bg) : [1, 1, 1];

    for (let p = 0, i = 0; p < width * height; p++, i += 4) {
        const light = Math.max(40, bg[p]);

        if (filter === 'bw') {
            // How dark this pixel is against its own paper: ink well below 1.
            const n = luma(data[i], data[i + 1], data[i + 2]) / light;
            const v = n >= 0.8 ? 255 : n <= 0.6 ? 0 : ((n - 0.6) / 0.2) * 255;
            out[i] = out[i + 1] = out[i + 2] = v;
        } else {
            const k = 255 / light;

            for (let c = 0; c < 3; c++) {
                // Even the light, then push the paper to white and deepen the ink.
                const v = data[i + c] * k * gain[c];
                out[i + c] = ((v - 40) * 255) / 205;
            }
        }
    }

    return out;
}

/** Per-channel gains that make the paper's own colour (a yellow lamp, say) neutral. */
function paperBalance(src: Pixels, bg: Float32Array): number[] {
    const { data } = src;
    const sum = [0, 0, 0];

    for (let p = 0, i = 0; p < bg.length; p++, i += 4) {
        // Only paper: pixels about as bright as the paper around them.
        if (luma(data[i], data[i + 1], data[i + 2]) >= bg[p] * 0.92) {
            sum[0] += data[i];
            sum[1] += data[i + 1];
            sum[2] += data[i + 2];
        }
    }

    const grey = luma(sum[0], sum[1], sum[2]);

    // A coloured sheet stays coloured: the correction is limited.
    return sum.map((v) =>
        v > 0 ? Math.min(1.35, Math.max(0.75, grey / v)) : 1,
    );
}

/**
 * The paper's brightness around each pixel: the brightest value in coarse cells (paper is
 * lighter than ink), smoothed, and spread back over the picture. Per pixel, in luma.
 */
export function paperLight(src: Pixels): Float32Array {
    const { data, width, height } = src;
    const cell = Math.max(8, Math.round(Math.max(width, height) / 40));
    const gw = Math.ceil(width / cell);
    const gh = Math.ceil(height / cell);
    let grid: Float32Array = new Float32Array(gw * gh);

    for (let y = 0; y < height; y++) {
        const gy = Math.floor(y / cell) * gw;

        for (let x = 0; x < width; x++) {
            const i = (y * width + x) * 4;
            const v = luma(data[i], data[i + 1], data[i + 2]);
            const g = gy + Math.floor(x / cell);

            if (v > grid[g]) {
                grid[g] = v;
            }
        }
    }

    // A cell full of ink has no paper in it: take its neighbours' light instead.
    for (let pass = 0; pass < 2; pass++) {
        grid = blur(grid, gw, gh);
    }

    const out = new Float32Array(width * height);

    for (let y = 0; y < height; y++) {
        const fy = Math.min(gh - 1, Math.max(0, (y + 0.5) / cell - 0.5));
        const y0 = Math.floor(fy);
        const y1 = Math.min(gh - 1, y0 + 1);
        const ty = fy - y0;

        for (let x = 0; x < width; x++) {
            const fx = Math.min(gw - 1, Math.max(0, (x + 0.5) / cell - 0.5));
            const x0 = Math.floor(fx);
            const x1 = Math.min(gw - 1, x0 + 1);
            const tx = fx - x0;
            out[y * width + x] =
                (grid[y0 * gw + x0] * (1 - tx) + grid[y0 * gw + x1] * tx) *
                    (1 - ty) +
                (grid[y1 * gw + x0] * (1 - tx) + grid[y1 * gw + x1] * tx) * ty;
        }
    }

    return out;
}

/** 3 × 3 smoothing that keeps the brighter of the cell and its neighbourhood mean. */
function blur(grid: Float32Array, w: number, h: number): Float32Array {
    const out = new Float32Array(grid.length);

    for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
            let sum = 0;
            let n = 0;

            for (let dy = -1; dy <= 1; dy++) {
                for (let dx = -1; dx <= 1; dx++) {
                    const xx = x + dx;
                    const yy = y + dy;

                    if (xx >= 0 && yy >= 0 && xx < w && yy < h) {
                        sum += grid[yy * w + xx];
                        n++;
                    }
                }
            }

            out[y * w + x] = Math.max(grid[y * w + x] * 0.9, sum / n);
        }
    }

    return out;
}

/**
 * The page's own size from its corners (the mean of opposite sides), scaled so the long
 * side is at most `maxLong` pixels. Standing up or lying down as photographed.
 */
export function pageSize(
    corners: [Pt, Pt, Pt, Pt],
    maxLong = 2000,
): { w: number; h: number } {
    const [tl, tr, br, bl] = orderCorners(corners);
    const d = (a: Pt, b: Pt) => Math.hypot(a.x - b.x, a.y - b.y);
    const w = (d(tl, tr) + d(bl, br)) / 2;
    const h = (d(tl, bl) + d(tr, br)) / 2;
    const k = Math.min(1, maxLong / Math.max(w, h, 1));

    return {
        w: Math.max(1, Math.round(w * k)),
        h: Math.max(1, Math.round(h * k)),
    };
}
