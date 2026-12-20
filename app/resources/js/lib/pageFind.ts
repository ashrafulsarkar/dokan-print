import { bestQuad, borderColour, largestRegion, otsu } from './cardFind';
import type { Pt } from './cardGeometry';
import { orderCorners, quadArea } from './cardGeometry';
import type { Pixels } from './cardWarp';

/**
 * Finds a sheet of paper in a photo, without OpenCV (cheap enough for a phone). Unlike a
 * card, a page has no fixed shape (A4, letter, a receipt, a half sheet), so it is not held
 * to a card's proportions. Two ways of telling the paper from the table are tried:
 * - how far each pixel's colour is from the table (the picture's border);
 * - how bright it is (paper is usually the brightest thing in the picture).
 * Each gives a biggest region and its four corners; the one whose quadrilateral the region
 * fills best wins. Returns null when nothing looks like a page.
 */
export function findPage(src: Pixels, maxSide = 400): [Pt, Pt, Pt, Pt] | null {
    const { w, h, rgb } = shrink(src, maxSide);
    const n = w * h;
    const bg = borderColour(rgb, w, h);
    const dist = new Uint8Array(n);
    const light = new Uint8Array(n);

    for (let i = 0; i < n; i++) {
        const r = rgb[i * 3];
        const g = rgb[i * 3 + 1];
        const b = rgb[i * 3 + 2];
        const dr = r - bg[0];
        const dg = g - bg[1];
        const db = b - bg[2];
        dist[i] = Math.min(255, Math.sqrt(dr * dr + dg * dg + db * db));
        light[i] = 0.299 * r + 0.587 * g + 0.114 * b;
    }

    const tries: [Uint8Array, number][] = [
        [dist, Math.min(90, Math.max(20, otsu(dist)))],
        [dist, 30],
        [light, otsu(light)],
    ];
    let best: Pt[] | null = null;
    let bestScore = -1;

    for (const [values, t] of tries) {
        const points = largestRegion(values, w, h, t);

        if (points.length < n * 0.1) {
            continue;
        }

        const quad = bestQuad(points);
        const area = quadArea(quad);
        const fill = points.length / Math.max(1, area);

        if (!plausiblePage(quad, area / n, fill)) {
            continue;
        }

        const score = Math.min(1, fill) + 0.2 * (area / n);

        if (score > bestScore) {
            bestScore = score;
            best = quad;
        }
    }

    if (!best) {
        return null;
    }

    const sx = src.width / w;
    const sy = src.height / h;

    return orderCorners(
        best.map((p) => ({ x: (p.x + 0.5) * sx, y: (p.y + 0.5) * sy })),
    );
}

/** The picture at most `maxSide` long, each pixel the mean of the block it covers. */
function shrink(src: Pixels, maxSide: number) {
    const k = Math.min(1, maxSide / Math.max(src.width, src.height));
    const w = Math.max(1, Math.round(src.width * k));
    const h = Math.max(1, Math.round(src.height * k));
    const sum = new Float32Array(w * h * 3);
    const count = new Uint32Array(w * h);

    for (let y = 0; y < src.height; y++) {
        const ty = Math.min(h - 1, Math.floor(y * k)) * w;

        for (let x = 0; x < src.width; x++) {
            const t = ty + Math.min(w - 1, Math.floor(x * k));
            const s = (y * src.width + x) * 4;
            sum[t * 3] += src.data[s];
            sum[t * 3 + 1] += src.data[s + 1];
            sum[t * 3 + 2] += src.data[s + 2];
            count[t]++;
        }
    }

    for (let i = 0; i < w * h; i++) {
        const c = Math.max(1, count[i]);
        sum[i * 3] /= c;
        sum[i * 3 + 1] /= c;
        sum[i * 3 + 2] /= c;
    }

    return { w, h, rgb: sum };
}

/**
 * Big enough, not the whole picture, filled by its region (a real edge, not a blob), not
 * a sliver, and every corner a sensible angle (a photographed rectangle, not a kite).
 */
function plausiblePage(quad: Pt[], areaShare: number, fill: number): boolean {
    if (areaShare < 0.12 || areaShare > 0.97 || fill < 0.7) {
        return false;
    }

    const c = orderCorners(quad);
    const side = (i: number) =>
        Math.hypot(c[(i + 1) % 4].x - c[i].x, c[(i + 1) % 4].y - c[i].y);
    const across = (side(0) + side(2)) / 2;
    const down = (side(1) + side(3)) / 2;

    if (Math.max(across, down) / Math.max(1, Math.min(across, down)) > 3.5) {
        return false;
    }

    for (let i = 0; i < 4; i++) {
        const p = c[(i + 3) % 4];
        const q = c[i];
        const r = c[(i + 1) % 4];
        const a =
            Math.atan2(p.y - q.y, p.x - q.x) - Math.atan2(r.y - q.y, r.x - q.x);
        const deg = Math.abs(
            (((((a * 180) / Math.PI) % 360) + 540) % 360) - 180,
        );

        if (deg < 45 || deg > 135) {
            return false;
        }
    }

    return true;
}
