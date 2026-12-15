import { describe, expect, it } from 'vite-plus/test';
import { matteBox } from '../matting';
import { blendCloseUps, closeUpBoxes } from '../segment';

describe('closeUpBoxes', () => {
    it('gives square boxes that hold the whole face', () => {
        const face = { x: 100, y: 200, w: 80, h: 80 };

        for (const b of closeUpBoxes(face)) {
            expect(b.w).toBe(b.h);
            expect(b.x).toBeLessThan(face.x);
            expect(b.y).toBeLessThan(face.y);
            expect(b.x + b.w).toBeGreaterThan(face.x + face.w);
            expect(b.y + b.h).toBeGreaterThan(face.y + face.h);
        }
    });
});

describe('matteBox', () => {
    it('stays inside the photo and holds the head and shoulders', () => {
        const face = { x: 344, y: 819, w: 465, h: 465 };
        const b = matteBox(face, 1080, 2400);
        expect(b.x).toBeGreaterThanOrEqual(0);
        expect(b.x + b.w).toBeLessThanOrEqual(1080);
        expect(b.y).toBeLessThan(face.y - face.h / 2);
        expect(b.y + b.h).toBeGreaterThan(face.y + face.h * 1.5);
    });

    it('takes the whole photo when there is no face', () => {
        expect(matteBox(null, 300, 400)).toEqual({
            x: 0,
            y: 0,
            w: 300,
            h: 400,
        });
    });
});

describe('blendCloseUps', () => {
    const w = 100;
    const h = 100;
    const closeUp = (
        box: { x: number; y: number; w: number; h: number },
        v: number,
    ) => ({
        box,
        grid: new Float32Array(16).fill(v),
        size: 4,
    });

    it('averages the close-ups inside and leaves the rest alone', () => {
        const c = new Float32Array(w * h).fill(0.5);
        const box = { x: 20, y: 20, w: 60, h: 60 };
        blendCloseUps(c, w, h, [closeUp(box, 1), closeUp(box, 0.6)]);
        expect(c[50 * w + 50]).toBeCloseTo(0.8);
        expect(c[5 * w + 5]).toBe(0.5);
        // Just inside the border it is still close to the old value: no visible seam.
        expect(c[50 * w + 20]).toBeLessThan(0.6);
    });

    it('does not fade at a side that lies outside the photo', () => {
        const c = new Float32Array(w * h).fill(0);
        blendCloseUps(c, w, h, [closeUp({ x: -10, y: -10, w: 60, h: 60 }, 1)]);
        expect(c[0]).toBeCloseTo(1);
    });
});
