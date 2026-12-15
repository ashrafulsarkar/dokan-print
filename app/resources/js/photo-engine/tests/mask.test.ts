import { describe, expect, it } from 'vite-plus/test';
import {
    boxMean,
    colourVote,
    composite,
    dropSpikes,
    refineMask,
    resample,
} from '../mask';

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

describe('colourVote', () => {
    // Person (dark) | unsure band | wall (light); the band's true edge is at x = 20.
    const w = 40;
    const h = 9;
    const at = (f: (x: number) => number) =>
        Float32Array.from({ length: w * h }, (_, i) => f(i % w));
    const confidence = at((x) => (x < 15 ? 1 : x < 25 ? 0.6 : 0));
    const mask = at((x) => (x < 15 ? 1 : x < 25 ? 0.5 : 0));
    const rgb = (wall: number) =>
        Float32Array.from({ length: w * h * 3 }, (_, i) =>
            Math.floor(i / 3) % w < 20 ? 30 : wall,
        );

    it('gives each unsure pixel to the side whose colour it has', () => {
        const out = colourVote(confidence, mask, rgb(200), w, h, 14);
        expect(out[4 * w + 18]).toBeGreaterThan(0.9);
        expect(out[4 * w + 22]).toBeLessThan(0.1);
    });

    it('changes nothing when both sides have the same colour', () => {
        const out = colourVote(confidence, mask, rgb(30), w, h, 14);
        expect(out[4 * w + 18]).toBeCloseTo(0.5);
        expect(out[4 * w + 22]).toBeCloseTo(0.5);
    });
});

describe('dropSpikes', () => {
    it('removes a thin bar and keeps the body it touches', () => {
        const w = 30;
        const h = 30;
        // Body: left 15 columns. Bar: 3 rows running off to the right.
        const mask = Float32Array.from({ length: w * h }, (_, i) => {
            const y = Math.floor(i / w);

            return i % w < 15 || (y >= 10 && y < 13) ? 1 : 0;
        });
        const out = dropSpikes(mask, w, h, 2);
        expect(out[11 * w + 22]).toBe(0);
        expect(out[11 * w + 14]).toBe(1);
        expect(out[0]).toBe(1);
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
