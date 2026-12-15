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
export function sample(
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
 * The person's real outline lies where the segmenter is about half sure. Its long faint
 * tail (a grille bar or door frame touching the head) is background; what it calls likely
 * is body. Only the part in between is left for the photo's edges to decide.
 */
const CLEAR = 0.3;
const SOLID = 0.9;

function firm(confidence: number): number {
    return Math.min(1, Math.max(0, (confidence - 0.5) / 0.3));
}

/**
 * Settle the unsure band by colour: each pixel there is compared with sure-person and
 * sure-background pixels around it, and its mask value moves towards the closer side. A
 * colour found on both sides (black hair against a dark bar) changes nothing.
 * `reach` is how far to look, in pixels of this w×h grid; `rgb` is 0..255, 3 per pixel.
 */
export function colourVote(
    confidence: Float32Array,
    mask: Float32Array,
    rgb: Float32Array,
    w: number,
    h: number,
    reach: number,
): Float32Array {
    const out = new Float32Array(mask);
    // A sunflower pattern covers the disc evenly with few samples.
    const offsets = Array.from({ length: 72 }, (_, i) => {
        const d = reach * Math.sqrt((i + 0.5) / 72);
        const a = i * 2.39996;

        return [Math.round(d * Math.cos(a)), Math.round(d * Math.sin(a))];
    });

    for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
            const i = y * w + x;

            if (confidence[i] <= CLEAR || confidence[i] >= SOLID) {
                continue;
            }

            // The two closest colours on each side: one alone could be noise.
            let p1 = Infinity;
            let p2 = Infinity;
            let b1 = Infinity;
            let b2 = Infinity;

            for (const [dx, dy] of offsets) {
                const sx = x + dx;
                const sy = y + dy;

                if (sx < 0 || sy < 0 || sx >= w || sy >= h) {
                    continue;
                }

                const j = sy * w + sx;
                const c = confidence[j];

                if (c > 0.1 && c < 0.95) {
                    continue;
                }

                const dist = Math.hypot(
                    rgb[i * 3] - rgb[j * 3],
                    rgb[i * 3 + 1] - rgb[j * 3 + 1],
                    rgb[i * 3 + 2] - rgb[j * 3 + 2],
                );

                if (c >= 0.95) {
                    if (dist < p1) {
                        p2 = p1;
                        p1 = dist;
                    } else if (dist < p2) {
                        p2 = dist;
                    }
                } else if (dist < b1) {
                    b2 = b1;
                    b1 = dist;
                } else if (dist < b2) {
                    b2 = dist;
                }
            }

            if (p2 === Infinity || b2 === Infinity) {
                continue;
            }

            // −1 (background) … 1 (person). The constant keeps small differences quiet.
            const toPerson = p1 + p2;
            const toBackground = b1 + b2;
            const vote =
                (toBackground - toPerson) / (toBackground + toPerson + 16);
            // Colour may add only what the segmenter finds likelier than not, and take
            // away only what it is not fairly sure of (a grey collar on a grey wall).
            const c = confidence[i];
            const trust =
                vote > 0
                    ? Math.min(1, Math.max(0, (c - 0.5) / 0.2))
                    : Math.min(1, Math.max(0, (0.75 - c) / 0.2));
            out[i] = Math.min(1, Math.max(0, mask[i] + vote * trust * 1.2));
        }
    }

    return out;
}

/**
 * Take out bits of the old background that the precise model half kept (a flower touching
 * the hair). Only the unsure edge is looked at, and a pixel goes only when its colour is
 * unlike every sure-person colour near it and clearly closer to the background there, so
 * hair, skin and a pale collar on a pale wall stay as the model cut them.
 * `rgba` is the w×h photo part, `reach` how far to compare, in its pixels.
 */
export function dropForeign(
    alpha: Float32Array,
    rgba: Uint8ClampedArray,
    w: number,
    h: number,
    reach: number,
): Float32Array {
    const out = new Float32Array(alpha);
    const offsets = Array.from({ length: 96 }, (_, i) => {
        const d = reach * Math.sqrt((i + 0.5) / 96);
        const a = i * 2.39996;

        return [Math.round(d * Math.cos(a)), Math.round(d * Math.sin(a))];
    });

    for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
            const i = y * w + x;

            if (alpha[i] <= 0.02 || alpha[i] >= 0.97) {
                continue;
            }

            let person = Infinity;
            let wall = Infinity;

            for (const [dx, dy] of offsets) {
                const sx = x + dx;
                const sy = y + dy;

                if (sx < 0 || sy < 0 || sx >= w || sy >= h) {
                    continue;
                }

                const j = sy * w + sx;

                if (alpha[j] > 0.05 && alpha[j] < 0.97) {
                    continue;
                }

                const dist = Math.hypot(
                    rgba[i * 4] - rgba[j * 4],
                    rgba[i * 4 + 1] - rgba[j * 4 + 1],
                    rgba[i * 4 + 2] - rgba[j * 4 + 2],
                );

                if (alpha[j] >= 0.97) {
                    person = Math.min(person, dist);
                } else {
                    wall = Math.min(wall, dist);
                }
            }

            if (wall === Infinity) {
                continue;
            }

            // No sure person within reach at all: a loose scrap.
            const unlike = Math.min(1, Math.max(0, (person - 25) / 30));
            const closer = Math.min(1, Math.max(0, 1.5 - (2 * wall) / person));
            out[i] = alpha[i] * (1 - unlike * closer);
        }
    }

    return out;
}

/** Darkest (sign 1) or lightest (sign −1) value in a (2r+1)-wide run, rows then columns. */
function extreme(
    src: Float32Array,
    w: number,
    h: number,
    r: number,
    sign: 1 | -1,
): Float32Array {
    const pass = (
        from: Float32Array,
        along: number,
        w1: number,
        h1: number,
    ) => {
        const across = along === 1 ? w : 1;
        const to = new Float32Array(from.length);

        for (let y = 0; y < h1; y++) {
            for (let x = 0; x < w1; x++) {
                const i = y * across + x * along;
                const end = Math.min(w1 - 1, x + r);
                let v = from[i] * sign;

                for (let q = Math.max(0, x - r); q <= end; q++) {
                    v = Math.min(v, from[y * across + q * along] * sign);
                }

                to[i] = v * sign;
            }
        }

        return to;
    };

    return pass(pass(src, 1, w, h), w, h, w);
}

/** Morphological opening: drops spikes up to 2r wide (bar ends) and keeps the outline. */
export function dropSpikes(
    mask: Float32Array,
    w: number,
    h: number,
    r: number,
): Float32Array {
    return extreme(extreme(mask, w, h, r, 1), w, h, r, -1);
}

/** RGB 0..255 of RGBA pixels, picked at sw×sh. */
function smallRgb(
    rgba: Uint8ClampedArray,
    w: number,
    h: number,
    sw: number,
    sh: number,
): Float32Array {
    const out = new Float32Array(sw * sh * 3);

    for (let y = 0; y < sh; y++) {
        const py = Math.min(h - 1, Math.floor(((y + 0.5) * h) / sh));

        for (let x = 0; x < sw; x++) {
            const px = Math.min(w - 1, Math.floor(((x + 0.5) * w) / sw));
            const from = (py * w + px) * 4;
            const to = (y * sw + x) * 3;
            out[to] = rgba[from];
            out[to + 1] = rgba[from + 1];
            out[to + 2] = rgba[from + 2];
        }
    }

    return out;
}

/**
 * Person alpha 0..1 at full size: the segmenter's confidence, guided by the photo's own
 * edges. Where the segmenter is sure (body, far background) its answer is kept.
 * `radius` (photo pixels) is how far the mask may be off: as small as the segmenter
 * allows, because a wide one also follows lines in the old background.
 */
export function refineMask(
    confidence: Float32Array,
    rgba: Uint8ClampedArray,
    w: number,
    h: number,
    workSide = 768,
    radius = Math.max(w, h) / 100,
): Float32Array {
    const k = Math.min(1, workSide / Math.max(w, h));
    const sw = Math.max(1, Math.round(w * k));
    const sh = Math.max(1, Math.round(h * k));
    const guide = luma(rgba);
    const I = resample(guide, w, h, sw, sh);
    const c0 = resample(confidence, w, h, sw, sh);
    const voted = colourVote(
        c0,
        c0.map(firm),
        smallRgb(rgba, w, h, sw, sh),
        sw,
        sh,
        radius * k * 8,
    );
    const p = dropSpikes(voted, sw, sh, Math.round(radius * k * 1.4));

    const r = Math.max(2, Math.round(radius * k));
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

            if (c <= CLEAR) {
                out[i] = 0;
                continue;
            }

            // Sure body: trust the segmenter.
            if (c >= SOLID) {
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
