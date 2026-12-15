import { describe, expect, it } from 'vite-plus/test';
import { dropRepeats, searchBoxes } from '../faces';
import { dropForeign } from '../mask';

describe('searchBoxes', () => {
    it('covers the whole photo with overlapping parts', () => {
        for (const [w, h] of [
            [1536, 2048],
            [2000, 900],
        ]) {
            const boxes = searchBoxes(w, h, 0.45);
            const side = Math.min(w, h) * 0.45;

            for (const [x, y] of [
                [1, 1],
                [w - 1, h - 1],
                [w / 2, h / 2],
                [w * 0.53, h * 0.3],
            ]) {
                // Anything up to half a part wide is fully inside one of them.
                const r = Math.min(side / 4, x, y, w - x, h - y);
                expect(
                    boxes.some(
                        (b) =>
                            b.x <= x - r + 0.01 &&
                            b.y <= y - r + 0.01 &&
                            b.x + b.w >= x + r - 0.01 &&
                            b.y + b.h >= y + r - 0.01,
                    ),
                ).toBe(true);
            }
        }
    });
});

describe('dropRepeats', () => {
    const face = (x: number, score: number) => ({
        box: { x, y: 100, w: 100, h: 100 },
        eyes: [
            { x: x + 30, y: 140 },
            { x: x + 70, y: 140 },
        ] as [{ x: number; y: number }, { x: number; y: number }],
        score,
    });

    it('keeps one find per face, the surest one', () => {
        const kept = dropRepeats([
            face(100, 0.8),
            face(110, 0.95),
            face(400, 0.9),
        ]);
        expect(kept.map((f) => f.score)).toEqual([0.95, 0.9]);
    });
});

describe('dropForeign', () => {
    it('takes out a half-kept flower but not half-kept hair', () => {
        const w = 60;
        const h = 60;
        const alpha = new Float32Array(w * h);
        const rgba = new Uint8ClampedArray(w * h * 4);
        const paint = (i: number, c: number[]) => rgba.set([...c, 255], i * 4);

        for (let y = 0; y < h; y++) {
            for (let x = 0; x < w; x++) {
                const i = y * w + x;
                // Pink flowers above, dark hair below, an unsure band between them.
                alpha[i] = y < 25 ? 0 : y < 35 ? 0.6 : 1;
                paint(
                    i,
                    y < 25 || (y < 35 && x < 30)
                        ? [240, 130, 160]
                        : [30, 25, 25],
                );
            }
        }

        const out = dropForeign(alpha, rgba, w, h, 16);
        expect(out[30 * w + 10]).toBeLessThan(0.05);
        expect(out[30 * w + 50]).toBeCloseTo(0.6);
        expect(out[50 * w + 30]).toBe(1);
    });
});
