import type { Pt } from './cardGeometry';
import { orderCorners, plausibleCard } from './cardGeometry';
import type { Pixels } from './cardWarp';

/**
 * Finds a card lying on a plain table without OpenCV, so it is cheap enough for the
 * customer's phone. The table's colour is taken from the picture's border; whatever
 * differs from it (Otsu on the colour distance) is the card. The biggest such region's
 * extreme points give four corners. Returns null when the result does not look like a card,
 * and the customer places the corners by hand.
 */
export function findCard(src: Pixels, maxSide = 320): [Pt, Pt, Pt, Pt] | null {
    const scale = Math.min(1, maxSide / Math.max(src.width, src.height));
    const w = Math.max(1, Math.round(src.width * scale));
    const h = Math.max(1, Math.round(src.height * scale));
    const rgb = new Float32Array(w * h * 3);

    for (let y = 0; y < h; y++) {
        const sy = Math.min(src.height - 1, Math.floor(y / scale));

        for (let x = 0; x < w; x++) {
            const sx = Math.min(src.width - 1, Math.floor(x / scale));
            const s = (sy * src.width + sx) * 4;
            const d = (y * w + x) * 3;
            rgb[d] = src.data[s];
            rgb[d + 1] = src.data[s + 1];
            rgb[d + 2] = src.data[s + 2];
        }
    }

    const bg = borderColour(rgb, w, h);
    const dist = new Uint8Array(w * h);

    for (let i = 0; i < w * h; i++) {
        const dr = rgb[i * 3] - bg[0];
        const dg = rgb[i * 3 + 1] - bg[1];
        const db = rgb[i * 3 + 2] - bg[2];
        dist[i] = Math.min(255, Math.sqrt(dr * dr + dg * dg + db * db));
    }

    // Otsu splits table from the card's bright body; a dark strip on the card (a coloured
    // header) is still well apart from the table, so the cut is capped low.
    const t = Math.min(45, Math.max(25, otsu(dist)));
    const points = largestRegion(dist, w, h, t);

    if (points.length < w * h * 0.1) {
        return null;
    }

    const quad = bestQuad(points);
    const corners = orderCorners(
        quad.map((p) => ({ x: (p.x + 0.5) / scale, y: (p.y + 0.5) / scale })),
    );

    return plausibleCard(corners, src.width, src.height) ? corners : null;
}

/** Per-channel median of the outermost pixels: the table. */
export function borderColour(
    rgb: Float32Array,
    w: number,
    h: number,
): number[] {
    const channels: number[][] = [[], [], []];
    const push = (x: number, y: number) => {
        for (let c = 0; c < 3; c++) {
            channels[c].push(rgb[(y * w + x) * 3 + c]);
        }
    };

    for (let x = 0; x < w; x++) {
        push(x, 0);
        push(x, h - 1);
    }

    for (let y = 1; y < h - 1; y++) {
        push(0, y);
        push(w - 1, y);
    }

    return channels.map((v) => {
        v.sort((a, b) => a - b);

        return v[Math.floor(v.length / 2)];
    });
}

export function otsu(values: Uint8Array): number {
    const hist = new Uint32Array(256);
    values.forEach((v) => hist[v]++);
    const total = values.length;
    let sum = 0;

    for (let i = 0; i < 256; i++) {
        sum += i * hist[i];
    }

    let sumB = 0;
    let wB = 0;
    let best = 0;
    let threshold = 0;

    for (let i = 0; i < 256; i++) {
        wB += hist[i];

        if (wB === 0) {
            continue;
        }

        const wF = total - wB;

        if (wF === 0) {
            break;
        }

        sumB += i * hist[i];
        const between = wB * wF * (sumB / wB - (sum - sumB) / wF) ** 2;

        if (between > best) {
            best = between;
            threshold = i;
        }
    }

    return threshold;
}

/** Pixels of the biggest 4-connected region above the threshold. */
export function largestRegion(
    dist: Uint8Array,
    w: number,
    h: number,
    t: number,
): Pt[] {
    const seen = new Uint8Array(w * h);
    const stack = new Int32Array(w * h);
    let best: Pt[] = [];

    for (let start = 0; start < w * h; start++) {
        if (seen[start] || dist[start] <= t) {
            continue;
        }

        const region: Pt[] = [];
        let top = 0;
        stack[top++] = start;
        seen[start] = 1;

        while (top > 0) {
            const i = stack[--top];
            const x = i % w;
            const y = (i - x) / w;
            region.push({ x, y });

            const next = [
                x > 0 ? i - 1 : -1,
                x < w - 1 ? i + 1 : -1,
                y > 0 ? i - w : -1,
                y < h - 1 ? i + w : -1,
            ];

            for (const n of next) {
                if (n >= 0 && !seen[n] && dist[n] > t) {
                    seen[n] = 1;
                    stack[top++] = n;
                }
            }
        }

        if (region.length > best.length) {
            best = region;
        }
    }

    return best;
}

/**
 * Four extreme points of the region along diagonal directions, tried at several turns;
 * the turn giving the biggest quadrilateral wins (it hugs a turned card's corners).
 */
export function bestQuad(points: Pt[]): Pt[] {
    let best: Pt[] = [];
    let bestArea = -1;

    for (let deg = 0; deg < 90; deg += 5) {
        const a = (deg * Math.PI) / 180;
        const dirs = [0, 1, 2, 3].map((k) => {
            const b = a + Math.PI / 4 + (k * Math.PI) / 2;

            return { x: Math.cos(b), y: Math.sin(b) };
        });
        const quad = dirs.map((d) => {
            let pick = points[0];
            let max = -Infinity;

            for (const p of points) {
                const v = p.x * d.x + p.y * d.y;

                if (v > max) {
                    max = v;
                    pick = p;
                }
            }

            return pick;
        });
        const area = Math.abs(
            quad.reduce((s, p, i) => {
                const q = quad[(i + 1) % 4];

                return s + p.x * q.y - q.x * p.y;
            }, 0) / 2,
        );

        if (area > bestArea) {
            bestArea = area;
            best = quad;
        }
    }

    return best;
}
