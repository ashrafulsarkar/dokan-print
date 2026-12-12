import { describe, expect, it } from 'vite-plus/test';
import { boxMean, composite, refineMask, resample } from '../mask';

describe('boxMean', () => {
    it('keeps a flat image flat and averages a step', () => {
        const flat = new Float32Array(25).fill(0.4);
        boxMean(flat, 5, 5, 2).forEach((v) => expect(v).toBeCloseTo(0.4));

        // Left half 0, right half 1: the centre column (box spans both) is in between.
        const step = Float32Array.from({ length: 36 }, (_, i) =>
            i % 6 >= 3 ? 1 : 0,
        );
        const m = boxMean(step, 6, 6, 1);
        expect(m[0]).toBeCloseTo(0);
        expect(m[5]).toBeCloseTo(1);
        expect(m[2]).toBeCloseTo(1 / 3);
    });
});

describe('resample', () => {
    it('keeps a constant grid constant at any size', () => {
        resample(new Float32Array(16).fill(0.7), 4, 4, 9, 3).forEach((v) =>
            expect(v).toBeCloseTo(0.7),
        );
    });
});

/** A photo: dark "person" on the left, light "wall" on the right, edge at x = 30. */
function photo(w: number, h: number, edge: number) {
    const rgba = new Uint8ClampedArray(w * h * 4);

    for (let i = 0; i < w * h; i++) {
        const v = i % w < edge ? 40 : 220;
        rgba.set([v, v, v, 255], i * 4);
    }

    return rgba;
}

describe('refineMask', () => {
    it('moves a blurry segmenter edge onto the real edge in the photo', () => {
        const w = 400;
        const h = 20;
        const edge = 200;
        // Segmenter: a soft ramp from x = 194 to x = 206 (as the low-res model gives).
        const confidence = Float32Array.from({ length: w * h }, (_, i) =>
            Math.min(1, Math.max(0, (206 - (i % w)) / 12)),
        );
        const alpha = refineMask(confidence, photo(w, h, edge), w, h);
        const at = (x: number) => alpha[10 * w + x];

        // Person side is solid, wall side is clear, right up to the edge.
        expect(at(edge - 3)).toBeGreaterThan(0.9);
        expect(at(edge + 2)).toBeLessThan(0.1);
        // The raw ramp was still 0.4 there.
        expect(confidence[10 * w + edge + 2]).toBeGreaterThan(0.3);
    });

    it('trusts the segmenter where it is sure', () => {
        const w = 10;
        const h = 10;
        const confidence = Float32Array.from({ length: w * h }, (_, i) =>
            i % w < 5 ? 1 : 0,
        );
        const alpha = refineMask(confidence, photo(w, h, 2), w, h);
        expect(alpha[0]).toBe(1);
        expect(alpha[9]).toBe(0);
    });
});

describe('composite', () => {
    it('removes the old wall colour from a half-covered edge pixel', () => {
        // Row: wall (white) | edge pixel 50% dark hair over white | hair (dark).
        const w = 9;
        const h = 1;
        const rgba = new Uint8ClampedArray(w * h * 4);
        const alpha = new Uint8ClampedArray(w * h * 4);
        const hair = 40;
        const wall = 240;

        for (let x = 0; x < w; x++) {
            const a = x < 4 ? 0 : x === 4 ? 0.5 : 1;
            const v = a * hair + (1 - a) * wall;
            rgba.set([v, v, v, 255], x * 4);
            alpha.set([a * 255, a * 255, a * 255, 255], x * 4);
        }

        composite(rgba, alpha, w, h, [0, 0, 255]);

        // Background pixels take the new colour; hair is untouched.
        expect([rgba[0], rgba[1], rgba[2]]).toEqual([0, 0, 255]);
        expect(rgba[8 * 4]).toBe(hair);
        // Edge pixel: half hair + half new blue, with no white left in it.
        expect(rgba[4 * 4]).toBeLessThan(hair / 2 + 15);
        expect(rgba[4 * 4 + 2]).toBeGreaterThan(255 / 2);
    });
});
