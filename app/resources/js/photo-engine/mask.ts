/**
 * Background-removal edges (§6.2-6). The selfie segmenter answers at low resolution, so
 * its mask is soft and does not follow the hair or shoulders. Two fixes:
 *
 * - refineMask: a fast guided filter (He et al.) snaps the mask to the photo's own edges.
 *   It is solved on a ≤768 px copy and applied at full size, so it stays quick on phones.
 * - decontaminate: an edge pixel is part hair, part old wall. Before the new colour goes
 *   in, the old wall colour is taken out, so no light halo is left around the hair.
 */

/** Mean over a (2r+1)² box, edges clamped. Separable running sums: O(w·h) for any r. */
export function boxMean(
    src: Float32Array,
    w: number,
    h: number,
    r: number,
): Float32Array {
    const tmp = new Float32Array(w * h);
    const out = new Float32Array(w * h);

    for (let y = 0; y < h; y++) {
        const row = y * w;
        let sum = 0;

        for (let x = -r; x <= r; x++) {
            sum += src[row + Math.min(w - 1, Math.max(0, x))];
        }

        for (let x = 0; x < w; x++) {
            tmp[row + x] = sum / (2 * r + 1);
            sum +=
                src[row + Math.min(w - 1, x + r + 1)] -
                src[row + Math.max(0, x - r)];
        }
    }

    for (let x = 0; x < w; x++) {
        let sum = 0;

        for (let y = -r; y <= r; y++) {
            sum += tmp[Math.min(h - 1, Math.max(0, y)) * w + x];
        }

        for (let y = 0; y < h; y++) {
            out[y * w + x] = sum / (2 * r + 1);
            sum +=
                tmp[Math.min(h - 1, y + r + 1) * w + x] -
                tmp[Math.max(0, y - r) * w + x];
        }
    }

    return out;
}

/** Bilinear sample of a w×h grid at (x, y) in grid pixels. */
function sample(
    grid: Float32Array,
    w: number,
    h: number,
    x: number,
    y: number,
): number {
    const cx = Math.min(w - 1, Math.max(0, x));
    const cy = Math.min(h - 1, Math.max(0, y));
    const x0 = Math.floor(cx);
    const y0 = Math.floor(cy);
    const x1 = Math.min(w - 1, x0 + 1);
    const y1 = Math.min(h - 1, y0 + 1);
    const fx = cx - x0;
    const fy = cy - y0;
    const top = grid[y0 * w + x0] * (1 - fx) + grid[y0 * w + x1] * fx;
    const bottom = grid[y1 * w + x0] * (1 - fx) + grid[y1 * w + x1] * fx;

    return top * (1 - fy) + bottom * fy;
}

/** Resample a w×h grid to tw×th (pixel centres aligned). */
export function resample(
    grid: Float32Array,
    w: number,
    h: number,
    tw: number,
    th: number,
): Float32Array {
    const out = new Float32Array(tw * th);
    const sx = w / tw;
    const sy = h / th;

    for (let y = 0; y < th; y++) {
        const gy = (y + 0.5) * sy - 0.5;

        for (let x = 0; x < tw; x++) {
            out[y * tw + x] = sample(grid, w, h, (x + 0.5) * sx - 0.5, gy);
        }
    }

    return out;
}

/** Luma 0..1 of RGBA pixels. */
export function luma(rgba: Uint8ClampedArray): Float32Array {
    const out = new Float32Array(rgba.length / 4);

    for (let i = 0; i < out.length; i++) {
        out[i] =
            (0.299 * rgba[i * 4] +
                0.587 * rgba[i * 4 + 1] +
                0.114 * rgba[i * 4 + 2]) /
            255;
    }

    return out;
}

/**
 * Person alpha 0..1 at full size: the segmenter's confidence, guided by the photo's own
 * edges. Where the segmenter is sure (body, far background) its answer is kept.
 */
export function refineMask(
    confidence: Float32Array,
    rgba: Uint8ClampedArray,
    w: number,
    h: number,
    workSide = 768,
): Float32Array {
    const k = Math.min(1, workSide / Math.max(w, h));
    const sw = Math.max(1, Math.round(w * k));
    const sh = Math.max(1, Math.round(h * k));
    const guide = luma(rgba);
    const I = resample(guide, w, h, sw, sh);
    const p = resample(confidence, w, h, sw, sh);

    // Radius ≈ 1% of the photo: wide enough to cross the soft segmenter edge.
    const r = Math.max(2, Math.round(Math.max(sw, sh) / 100));
    const eps = 4e-4;
    const n = sw * sh;
    const Ip = new Float32Array(n);
    const II = new Float32Array(n);

    for (let i = 0; i < n; i++) {
        Ip[i] = I[i] * p[i];
        II[i] = I[i] * I[i];
    }

    const meanI = boxMean(I, sw, sh, r);
    const meanP = boxMean(p, sw, sh, r);
    const corrIp = boxMean(Ip, sw, sh, r);
    const varI = boxMean(II, sw, sh, r);
    const a = new Float32Array(n);
    const b = new Float32Array(n);

    for (let i = 0; i < n; i++) {
        const v = varI[i] - meanI[i] * meanI[i];
        a[i] = (corrIp[i] - meanI[i] * meanP[i]) / (v + eps);
        b[i] = meanP[i] - a[i] * meanI[i];
    }

    const meanA = boxMean(a, sw, sh, r);
    const meanB = boxMean(b, sw, sh, r);
    const out = new Float32Array(w * h);
    const sx = sw / w;
    const sy = sh / h;

    for (let y = 0; y < h; y++) {
        const gy = (y + 0.5) * sy - 0.5;

        for (let x = 0; x < w; x++) {
            const i = y * w + x;
            const c = confidence[i];

            if (c <= 0.03) {
                out[i] = 0;
                continue;
            }

            // Sure body: trust the segmenter.
            if (c >= 0.97) {
                out[i] = 1;
                continue;
            }

            const gx = (x + 0.5) * sx - 0.5;
            const q =
                sample(meanA, sw, sh, gx, gy) * guide[i] +
                sample(meanB, sw, sh, gx, gy);
            // Firm up the body, keep a short soft ramp for hair.
            out[i] = Math.min(1, Math.max(0, (q - 0.2) / 0.6));
        }
    }

    return out;
}

/**
 * Put a new background behind the person without a halo. `rgba` is the photo (already
 * cropped and adjusted), `alpha` 0..255 per pixel (R channel of the mask, RGBA layout).
 * The old background colour near each pixel is estimated from nearby background pixels
 * and removed from the edge pixels before the new colour is mixed in.
 */
export function composite(
    rgba: Uint8ClampedArray,
    alpha: Uint8ClampedArray,
    w: number,
    h: number,
    background: [number, number, number],
): void {
    const n = w * h;
    const weight = new Float32Array(n);
    const wr = new Float32Array(n);
    const wg = new Float32Array(n);
    const wb = new Float32Array(n);

    for (let i = 0; i < n; i++) {
        const bgShare = 1 - alpha[i * 4] / 255;
        // Mostly-background pixels tell what the old wall looked like.
        const wgt = bgShare * bgShare;
        weight[i] = wgt;
        wr[i] = rgba[i * 4] * wgt;
        wg[i] = rgba[i * 4 + 1] * wgt;
        wb[i] = rgba[i * 4 + 2] * wgt;
    }

    const r = Math.max(3, Math.round(Math.max(w, h) / 30));
    const mW = boxMean(weight, w, h, r);
    const mR = boxMean(wr, w, h, r);
    const mG = boxMean(wg, w, h, r);
    const mB = boxMean(wb, w, h, r);
    const [nr, ng, nb] = background;

    for (let i = 0; i < n; i++) {
        const a = alpha[i * 4] / 255;
        const j = i * 4;

        if (a >= 0.995) {
            continue;
        }

        if (a <= 0.005) {
            rgba[j] = nr;
            rgba[j + 1] = ng;
            rgba[j + 2] = nb;
            continue;
        }

        let fr = rgba[j];
        let fg = rgba[j + 1];
        let fb = rgba[j + 2];

        if (mW[i] > 1e-3) {
            // Observed = a·person + (1−a)·oldWall  →  person = wall + (observed − wall)/a.
            // a is floored so a nearly-clear pixel does not blow up its noise.
            const ar = Math.max(a, 0.35);
            const br = mR[i] / mW[i];
            const bg = mG[i] / mW[i];
            const bb = mB[i] / mW[i];
            fr = Math.min(255, Math.max(0, br + (fr - br) / ar));
            fg = Math.min(255, Math.max(0, bg + (fg - bg) / ar));
            fb = Math.min(255, Math.max(0, bb + (fb - bb) / ar));
        }

        rgba[j] = fr * a + nr * (1 - a);
        rgba[j + 1] = fg * a + ng * (1 - a);
        rgba[j + 2] = fb * a + nb * (1 - a);
    }
}
