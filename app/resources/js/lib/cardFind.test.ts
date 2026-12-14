import { describe, expect, it } from 'vitest';
import { findCard } from './cardFind';
import type { Pixels } from './cardWarp';

/** A dark table with a light card of 500×315 turned by `angle`, centred at (400, 300). */
function photo(angle: number, band = true): Pixels {
    const width = 800;
    const height = 600;
    const data = new Uint8ClampedArray(width * height * 4);
    const cos = Math.cos(angle);
    const sin = Math.sin(angle);

    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            const dx = x - 400;
            const dy = y - 300;
            const u = dx * cos + dy * sin;
            const v = -dx * sin + dy * cos;
            const inCard = Math.abs(u) <= 250 && Math.abs(v) <= 157;
            const inBand = band && inCard && v < -110;
            const c = inBand
                ? [30, 94, 58]
                : inCard
                  ? [244, 241, 232]
                  : [59, 48, 39];
            data.set([...c, 255], (y * width + x) * 4);
        }
    }

    return { data, width, height };
}

function expected(angle: number) {
    return [
        [-250, -157],
        [250, -157],
        [250, 157],
        [-250, 157],
    ].map(([u, v]) => ({
        x: 400 + u * Math.cos(angle) - v * Math.sin(angle),
        y: 300 + u * Math.sin(angle) + v * Math.cos(angle),
    }));
}

describe('findCard', () => {
    it.each([0, 0.06, -0.2, 0.35])(
        'finds the corners of a card turned by %s rad, dark band included',
        (angle) => {
            const found = findCard(photo(angle));
            expect(found).not.toBeNull();
            expected(angle).forEach((p, i) => {
                expect(
                    Math.hypot(found![i].x - p.x, found![i].y - p.y),
                ).toBeLessThan(12);
            });
        },
    );

    it('gives up on a picture with no card', () => {
        const blank: Pixels = {
            data: new Uint8ClampedArray(400 * 300 * 4).fill(90),
            width: 400,
            height: 300,
        };
        expect(findCard(blank)).toBeNull();
    });
});
