import { describe, expect, it } from 'vitest';
import { isIos } from './pwa';

describe('isIos', () => {
    it('spots Safari on iPhone and iPad', () => {
        expect(
            isIos(
                'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1',
            ),
        ).toBe(true);
        expect(isIos('Mozilla/5.0 (iPad; CPU OS 16_0 like Mac OS X)')).toBe(
            true,
        );
    });

    it('leaves Android and desktop Chrome to the install prompt', () => {
        expect(
            isIos(
                'Mozilla/5.0 (Linux; Android 14; SM-A145F) AppleWebKit/537.36 Chrome/126.0 Mobile Safari/537.36',
            ),
        ).toBe(false);
        expect(
            isIos('Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/126.0'),
        ).toBe(false);
    });
});
