import { describe, expect, it } from 'vitest';
import { inkBounds, otsuThreshold, signatureCrop } from '../signature';

/** White paper with a dark "signature" stroke block. */
function paper(
    w: number,
    h: number,
    ink: { x: number; y: number; w: number; h: number } | null,
) {
    const g = new Float32Array(w * h).fill(235);

    if (ink) {
        for (let y = ink.y; y < ink.y + ink.h; y++) {
            for (let x = ink.x; x < ink.x + ink.w; x++) {
                // A stroke pattern, not a solid block.
                if ((x + y) % 3 !== 0) {
                    g[y * w + x] = 40;
                }
            }
        }
    }

    return g;
}

describe('signature presets', () => {
    it('finds a threshold between ink and paper', () => {
        const hist = new Uint32Array(256);
        hist[40] = 100;
        hist[235] = 900;
        const t = otsuThreshold(hist);

        expect(t).toBeGreaterThanOrEqual(40);
        expect(t).toBeLessThan(235);
    });

    it('finds the ink on the paper', () => {
        const box = inkBounds(
            paper(600, 400, { x: 150, y: 180, w: 260, h: 60 }),
            600,
            400,
        )!;

        expect(box.x).toBeCloseTo(150, -1);
        expect(box.y).toBeCloseTo(180, -1);
        expect(box.w).toBeCloseTo(260, -1);
        expect(box.h).toBeCloseTo(60, -1);
    });

    it('returns null for blank paper', () => {
        expect(inkBounds(paper(300, 200, null), 300, 200)).toBeNull();
    });

    it('crops at the preset ratio (300×80) with a margin, inside the picture', () => {
        const crop = signatureCrop(
            { x: 150, y: 180, w: 260, h: 60 },
            600,
            400,
            300 / 80,
        );

        expect(crop.w / crop.h).toBeCloseTo(3.75, 2);
        expect(crop.x).toBeLessThanOrEqual(150);
        expect(crop.x + crop.w).toBeGreaterThanOrEqual(410);
        expect(crop.y).toBeLessThanOrEqual(180);
        expect(crop.y + crop.h).toBeGreaterThanOrEqual(240);
        expect(crop.x).toBeGreaterThanOrEqual(0);
        expect(crop.x + crop.w).toBeLessThanOrEqual(600);
    });

    it('a signature filling the width still fits inside', () => {
        const crop = signatureCrop(
            { x: 5, y: 100, w: 590, h: 120 },
            600,
            400,
            3.75,
        );

        expect(crop.w).toBeLessThanOrEqual(600);
        expect(crop.w / crop.h).toBeCloseTo(3.75, 2);
    });
});
