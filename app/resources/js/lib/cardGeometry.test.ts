import { describe, expect, it } from 'vitest';
import {
    CARD_PX,
    clampPoint,
    docPx,
    fallbackCorners,
    fallbackFor,
    landscapeCorners,
    orderCorners,
    orientCorners,
    plausibleCard,
    quadArea,
} from './cardGeometry';

describe('card geometry (NID copy)', () => {
    it('orders corners whatever order they arrive in', () => {
        const [tl, tr, br, bl] = orderCorners([
            { x: 900, y: 620 },
            { x: 110, y: 90 },
            { x: 100, y: 600 },
            { x: 910, y: 80 },
        ]);

        expect(tl).toEqual({ x: 110, y: 90 });
        expect(tr).toEqual({ x: 910, y: 80 });
        expect(br).toEqual({ x: 900, y: 620 });
        expect(bl).toEqual({ x: 100, y: 600 });
    });

    it('turns a standing card into landscape order', () => {
        const standing = orderCorners([
            { x: 100, y: 100 },
            { x: 400, y: 100 },
            { x: 400, y: 575 },
            { x: 100, y: 575 },
        ]);
        const [tl, tr] = landscapeCorners(standing);

        expect(Math.hypot(tr.x - tl.x, tr.y - tl.y)).toBeCloseTo(475);
    });

    it('keeps a landscape card as it is', () => {
        const c = orderCorners([
            { x: 0, y: 0 },
            { x: 856, y: 0 },
            { x: 856, y: 540 },
            { x: 0, y: 540 },
        ]);

        expect(landscapeCorners(c)).toEqual(c);
    });

    it('outputs the card at 300 DPI', () => {
        expect(CARD_PX).toEqual({ w: 1011, h: 638 });
    });

    it('falls back to a centred card-shaped box', () => {
        const box = fallbackCorners(1000, 1000);
        const w = box[1].x - box[0].x;
        const h = box[3].y - box[0].y;

        expect(w / h).toBeCloseTo(85.6 / 54, 2);
        expect(box[0].x).toBeCloseTo(1000 - box[1].x);
        expect(plausibleCard(box, 1000, 1000)).toBe(true);
    });

    it('rejects tiny or wrongly shaped quadrilaterals', () => {
        const tiny = orderCorners([
            { x: 0, y: 0 },
            { x: 80, y: 0 },
            { x: 80, y: 50 },
            { x: 0, y: 50 },
        ]);
        const square = orderCorners([
            { x: 0, y: 0 },
            { x: 600, y: 0 },
            { x: 600, y: 600 },
            { x: 0, y: 600 },
        ]);

        expect(plausibleCard(tiny, 1000, 1000)).toBe(false);
        expect(plausibleCard(square, 1000, 1000)).toBe(false);
        expect(quadArea(square)).toBe(360000);
    });

    it('keeps dragged corners inside the picture', () => {
        expect(clampPoint({ x: -5, y: 1200 }, 800, 1000)).toEqual({
            x: 0,
            y: 1000,
        });
    });
});

describe('a birth certificate: one upright A4 page', () => {
    it('comes out as an A4 page at 200 DPI', () => {
        expect(docPx('birth')).toEqual({ w: 1654, h: 2339 });
        expect(docPx('nid')).toEqual(CARD_PX);
    });

    it('leaves an upright page alone and turns one that lies down', () => {
        const upright = fallbackFor('birth', 1500, 2000);
        const lying = fallbackFor('birth', 2000, 1500);

        expect(orientCorners(upright, true)).toEqual(upright);

        const [tl, tr, br] = orientCorners(lying, true);
        expect(Math.hypot(tr.x - tl.x, tr.y - tl.y)).toBeLessThan(
            Math.hypot(br.x - tr.x, br.y - tr.y),
        );
        // Cards still lie down.
        expect(orientCorners(upright, false)).toEqual(
            landscapeCorners(upright),
        );
    });
});
