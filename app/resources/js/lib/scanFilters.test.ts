import { describe, expect, it } from 'vitest';
import type { Pixels } from './cardWarp';
import { applyFilter, pageSize } from './scanFilters';

/** Paper lit from the left (dim on the right, yellowish), with a dark ink bar in the middle. */
function shadedPage(): Pixels {
    const width = 400;
    const height = 300;
    const data = new Uint8ClampedArray(width * height * 4);

    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            const light = 240 - (x / width) * 110; // 240 → 130
            const ink = y > 140 && y < 150 && x % 40 < 30;
            const i = (y * width + x) * 4;
            const k = ink ? 0.25 : 1;
            data.set([light * k, light * k * 0.95, light * k * 0.8, 255], i);
        }
    }

    return { data, width, height };
}

const at = (px: Uint8ClampedArray, w: number, x: number, y: number) =>
    Array.from(px.slice((y * w + x) * 4, (y * w + x) * 4 + 3));

describe('scan filters', () => {
    const page = shadedPage();

    it('original leaves the picture as it is', () => {
        expect(applyFilter(page, 'original')).toEqual(page.data);
    });

    it('magic turns shaded paper white on both sides and keeps the ink dark', () => {
        const out = applyFilter(page, 'magic');
        for (const x of [20, 380]) {
            at(out, 400, x, 40).forEach((v) => expect(v).toBeGreaterThan(225));
        }
        expect(Math.max(...at(out, 400, 385, 145))).toBeLessThan(60);
        expect(Math.max(...at(out, 400, 5, 145))).toBeLessThan(60);
    });

    it('black and white gives white paper and black ink, even in the shadow', () => {
        const out = applyFilter(page, 'bw');
        expect(at(out, 400, 380, 40)).toEqual([255, 255, 255]);
        expect(at(out, 400, 20, 40)).toEqual([255, 255, 255]);
        expect(at(out, 400, 385, 145)).toEqual([0, 0, 0]);
    });

    it('gray makes every pixel grey', () => {
        const [r, g, b] = at(applyFilter(page, 'gray'), 400, 100, 100);
        expect(r).toBe(g);
        expect(g).toBe(b);
    });

    it('page size follows the corners, standing or lying, capped on the long side', () => {
        const up = pageSize(
            [
                { x: 10, y: 10 },
                { x: 220, y: 12 },
                { x: 222, y: 307 },
                { x: 8, y: 305 },
            ],
            2000,
        );
        expect(up.h / up.w).toBeCloseTo(297 / 210, 1);
        const big = pageSize(
            [
                { x: 0, y: 0 },
                { x: 4000, y: 0 },
                { x: 4000, y: 3000 },
                { x: 0, y: 3000 },
            ],
            2000,
        );
        expect(big).toEqual({ w: 2000, h: 1500 });
    });
});
