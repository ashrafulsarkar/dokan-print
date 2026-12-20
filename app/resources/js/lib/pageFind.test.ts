import { describe, expect, it } from 'vitest';
import type { Pt } from './cardGeometry';
import type { Pixels } from './cardWarp';
import { findPage } from './pageFind';

const inside = (q: Pt[], x: number, y: number) =>
    q.every((a, i) => {
        const b = q[(i + 1) % 4];

        return (b.x - a.x) * (y - a.y) - (b.y - a.y) * (x - a.x) >= 0;
    });

/** A page (a slanted quadrilateral, lines of text on it) on a table of `table` colour. */
function photo(page: Pt[], table: number[], paper = [236, 232, 220]): Pixels {
    const width = 600;
    const height = 800;
    const data = new Uint8ClampedArray(width * height * 4);

    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            const on = inside(page, x, y);
            const ink = on && y % 24 < 4 && x % 90 < 70;
            const c = ink ? [40, 40, 50] : on ? paper : table;
            data.set([...c, 255], (y * width + x) * 4);
        }
    }

    return { data, width, height };
}

const page = [
    { x: 110, y: 90 },
    { x: 500, y: 120 },
    { x: 540, y: 700 },
    { x: 70, y: 680 },
];

describe('findPage', () => {
    it.each([
        ['a brown table', [120, 85, 60]],
        ['a light grey floor', [170, 170, 165]],
        ['a dark cloth', [30, 30, 35]],
    ])('finds an A4-ish page in perspective on %s', (_, table) => {
        const found = findPage(photo(page, table));
        expect(found).not.toBeNull();
        page.forEach((p, i) => {
            expect(
                Math.hypot(found![i].x - p.x, found![i].y - p.y),
            ).toBeLessThan(15);
        });
    });

    it('gives up on a plain picture', () => {
        expect(findPage(photo([], [120, 120, 120]))).toBeNull();
    });
});
