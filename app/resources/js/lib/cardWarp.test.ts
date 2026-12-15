import { describe, expect, it } from 'vitest';
import { homography, project, warpPixels } from './cardWarp';
import type { Pixels } from './cardWarp';

/** A w×h picture, coloured by a function of the pixel position. */
function picture(
    w: number,
    h: number,
    colour: (x: number, y: number) => [number, number, number],
): Pixels {
    const data = new Uint8ClampedArray(w * h * 4);

    for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
            const [r, g, b] = colour(x, y);
            data.set([r, g, b, 255], (y * w + x) * 4);
        }
    }

    return { data, width: w, height: h };
}

const at = (px: Uint8ClampedArray, w: number, x: number, y: number) =>
    Array.from(px.slice((y * w + x) * 4, (y * w + x) * 4 + 3));

describe('homography', () => {
    it('takes each corner exactly onto its target', () => {
        const from = [
            { x: 0, y: 0 },
            { x: 100, y: 0 },
            { x: 100, y: 60 },
            { x: 0, y: 60 },
        ];
        const to = [
            { x: 12, y: 8 },
            { x: 190, y: 20 },
            { x: 170, y: 140 },
            { x: 5, y: 120 },
        ];
        const h = homography(from, to);

        from.forEach((p, i) => {
            const q = project(h, p);
            expect(q.x).toBeCloseTo(to[i].x, 6);
            expect(q.y).toBeCloseTo(to[i].y, 6);
        });
    });

    it('refuses corners that are all on one line', () => {
        const line = [0, 1, 2, 3].map((i) => ({ x: i * 10, y: i * 10 }));
        expect(() => homography(line, line)).toThrow();
    });
});

describe('warpPixels', () => {
    // A card from (40,30) to (240,156) on grey: left half red, right half blue.
    const src = picture(300, 200, (x, y) => {
        if (x < 40 || x > 240 || y < 30 || y > 156) {
            return [128, 128, 128];
        }

        return x < 140 ? [255, 0, 0] : [0, 0, 255];
    });
    const corners: [
        { x: number; y: number },
        { x: number; y: number },
        { x: number; y: number },
        { x: number; y: number },
    ] = [
        { x: 40, y: 30 },
        { x: 240, y: 30 },
        { x: 240, y: 156 },
        { x: 40, y: 156 },
    ];

    it('cuts out the card and keeps it the right way round', () => {
        const out = warpPixels(src, corners, 100, 63);

        expect(at(out, 100, 10, 30)).toEqual([255, 0, 0]);
        expect(at(out, 100, 90, 30)).toEqual([0, 0, 255]);
        // No grey background left inside the card.
        expect(at(out, 100, 1, 1)).toEqual([255, 0, 0]);
        expect(at(out, 100, 98, 61)).toEqual([0, 0, 255]);
    });

    it('does not care in which order the corners were placed', () => {
        const shuffled = [
            corners[2],
            corners[0],
            corners[3],
            corners[1],
        ] as typeof corners;
        const out = warpPixels(src, shuffled, 100, 63);

        expect(at(out, 100, 10, 30)).toEqual([255, 0, 0]);
        expect(at(out, 100, 90, 30)).toEqual([0, 0, 255]);
    });

    it('lays a card photographed standing up out landscape', () => {
        // The same card turned a quarter: 126 wide, 200 tall; red on top.
        const tall = picture(200, 300, (x, y) => {
            if (x < 30 || x > 156 || y < 40 || y > 240) {
                return [128, 128, 128];
            }

            return y < 140 ? [255, 0, 0] : [0, 0, 255];
        });
        const out = warpPixels(
            tall,
            [
                { x: 30, y: 40 },
                { x: 156, y: 40 },
                { x: 156, y: 240 },
                { x: 30, y: 240 },
            ],
            100,
            63,
        );

        // Landscape output; the two colours end up on the two short ends.
        const left = at(out, 100, 5, 30);
        const right = at(out, 100, 95, 30);
        expect([left, right]).toContainEqual([255, 0, 0]);
        expect([left, right]).toContainEqual([0, 0, 255]);
    });
});
