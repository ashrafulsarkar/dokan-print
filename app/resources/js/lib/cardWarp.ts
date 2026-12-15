import type { Pt } from './cardGeometry';
import { CARD_PX, orderCorners, orientCorners } from './cardGeometry';

/**
 * Card straightening without OpenCV, for the customer's phone (OpenCV is ~11 MB). The
 * customer places the four corners; a perspective transform maps the card rectangle back
 * onto the photo and each output pixel is sampled (bilinear) from it. ~650 k pixels at
 * 300 DPI: well under a second on a phone.
 */

export type Matrix3 = [
    number,
    number,
    number,
    number,
    number,
    number,
    number,
    number,
    number,
];

/** Solve A·x = b (n×n, Gaussian elimination with partial pivoting). */
function solve(a: number[][], b: number[]): number[] {
    const n = b.length;
    const m = a.map((row, i) => [...row, b[i]]);

    for (let col = 0; col < n; col++) {
        let pivot = col;

        for (let r = col + 1; r < n; r++) {
            if (Math.abs(m[r][col]) > Math.abs(m[pivot][col])) {
                pivot = r;
            }
        }

        if (Math.abs(m[pivot][col]) < 1e-12) {
            throw new Error('Corners do not make a quadrilateral');
        }

        [m[col], m[pivot]] = [m[pivot], m[col]];

        for (let r = 0; r < n; r++) {
            if (r !== col) {
                const f = m[r][col] / m[col][col];

                for (let c = col; c <= n; c++) {
                    m[r][c] -= f * m[col][c];
                }
            }
        }
    }

    return m.map((row, i) => row[n] / row[i]);
}

/** The perspective transform taking each `from` point to the matching `to` point. */
export function homography(from: Pt[], to: Pt[]): Matrix3 {
    const a: number[][] = [];
    const b: number[] = [];

    for (let i = 0; i < 4; i++) {
        const { x, y } = from[i];
        const { x: u, y: v } = to[i];
        a.push([x, y, 1, 0, 0, 0, -u * x, -u * y]);
        b.push(u);
        a.push([0, 0, 0, x, y, 1, -v * x, -v * y]);
        b.push(v);
    }

    const h = solve(a, b);

    return [h[0], h[1], h[2], h[3], h[4], h[5], h[6], h[7], 1];
}

export function project(h: Matrix3, p: Pt): Pt {
    const w = h[6] * p.x + h[7] * p.y + h[8];

    return {
        x: (h[0] * p.x + h[1] * p.y + h[2]) / w,
        y: (h[3] * p.x + h[4] * p.y + h[5]) / w,
    };
}

export interface Pixels {
    data: Uint8ClampedArray;
    width: number;
    height: number;
}

/**
 * The card cut out of `src` and straightened to `outW × outH` (RGBA). Corners are in
 * `src` pixels, any order of a convex quadrilateral; a card photographed standing up comes
 * out landscape, a page photographed lying down comes out upright.
 */
export function warpPixels(
    src: Pixels,
    corners: [Pt, Pt, Pt, Pt],
    outW = CARD_PX.w,
    outH = CARD_PX.h,
): Uint8ClampedArray {
    const [tl, tr, br, bl] = orientCorners(orderCorners(corners), outH > outW);
    const h = homography(
        [
            { x: 0, y: 0 },
            { x: outW - 1, y: 0 },
            { x: outW - 1, y: outH - 1 },
            { x: 0, y: outH - 1 },
        ],
        [tl, tr, br, bl],
    );
    const out = new Uint8ClampedArray(outW * outH * 4);
    const { data, width, height } = src;

    for (let y = 0; y < outH; y++) {
        for (let x = 0; x < outW; x++) {
            const w = h[6] * x + h[7] * y + h[8];
            const sx = Math.min(
                width - 1,
                Math.max(0, (h[0] * x + h[1] * y + h[2]) / w),
            );
            const sy = Math.min(
                height - 1,
                Math.max(0, (h[3] * x + h[4] * y + h[5]) / w),
            );
            const x0 = Math.floor(sx);
            const y0 = Math.floor(sy);
            const x1 = Math.min(width - 1, x0 + 1);
            const y1 = Math.min(height - 1, y0 + 1);
            const fx = sx - x0;
            const fy = sy - y0;
            const o = (y * outW + x) * 4;

            for (let c = 0; c < 3; c++) {
                const a = data[(y0 * width + x0) * 4 + c];
                const b = data[(y0 * width + x1) * 4 + c];
                const d = data[(y1 * width + x0) * 4 + c];
                const e = data[(y1 * width + x1) * 4 + c];
                out[o + c] =
                    (a * (1 - fx) + b * fx) * (1 - fy) +
                    (d * (1 - fx) + e * fx) * fy;
            }

            out[o + 3] = 255;
        }
    }

    return out;
}

/** The straightened card as a canvas, ready for toBlob('image/jpeg'). */
export function warpCanvas(
    source: HTMLCanvasElement,
    corners: [Pt, Pt, Pt, Pt],
    outW = CARD_PX.w,
    outH = CARD_PX.h,
): HTMLCanvasElement {
    const img = source
        .getContext('2d', { willReadFrequently: true })!
        .getImageData(0, 0, source.width, source.height);
    const pixels = warpPixels(img, corners, outW, outH);
    const canvas = document.createElement('canvas');
    canvas.width = outW;
    canvas.height = outH;
    const ctx = canvas.getContext('2d')!;
    const out = ctx.createImageData(outW, outH);
    out.data.set(pixels);
    ctx.putImageData(out, 0, 0);

    return canvas;
}
