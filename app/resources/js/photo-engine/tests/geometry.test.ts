import { describe, expect, it } from 'vite-plus/test';
import { autoLevels, luminanceHistogram, applyAdjustments } from '../adjust';
import { laplacianVariance } from '../blur';
import {
    BLUR_THRESHOLD,
    centredCropBox,
    computeCropBox,
    computeWarnings,
    eyeLineAngle,
    fitWithin,
    HEAD_FROM_FACE_BOX,
    levellingRotation,
    outsideFraction,
    rotatePoint,
    turnCrop,
} from '../geometry';
import type { FaceDetection, PresetRules } from '../types';

/** "Sample photos": detections as MediaPipe reports them for typical customer shots. */
const passport: PresetRules = {
    id: 1,
    width_px: 413,
    height_px: 531,
    head_height_ratio: 0.65,
    eye_line_ratio: 0.46,
    background: '#ffffff',
};
const usVisa: PresetRules = {
    id: 3,
    width_px: 600,
    height_px: 600,
    head_height_ratio: 0.6,
    eye_line_ratio: 0.4,
    background: '#ffffff',
};

// A 1200×1600 phone selfie, face in the middle, eyes level.
const straight: FaceDetection = {
    box: { x: 450, y: 500, w: 300, h: 340 },
    eyes: [
        { x: 540, y: 620 },
        { x: 660, y: 620 },
    ],
    score: 0.95,
};

// Same face, head tilted ~10° clockwise (right eye lower).
const tilted: FaceDetection = {
    box: { x: 450, y: 500, w: 300, h: 340 },
    eyes: [
        { x: 540, y: 610 },
        { x: 658, y: 630.8 },
    ],
    score: 0.93,
};

describe('crop_box', () => {
    it('keeps the preset aspect ratio', () => {
        for (const preset of [passport, usVisa]) {
            const box = computeCropBox(straight, 1200, 1600, 0, preset);
            expect(box.w / box.h).toBeCloseTo(
                preset.width_px / preset.height_px,
                2,
            );
        }
    });

    it('makes the head the preset share of the photo height', () => {
        const box = computeCropBox(straight, 1200, 1600, 0, passport);
        expect((straight.box.h * HEAD_FROM_FACE_BOX) / box.h).toBeCloseTo(
            passport.head_height_ratio,
            3,
        );
    });

    it('puts the eye line at the preset ratio from the top and centres the eyes', () => {
        const box = computeCropBox(straight, 1200, 1600, 0, passport);
        expect((620 - box.y) / box.h).toBeCloseTo(passport.eye_line_ratio, 3);
        expect(box.x + box.w / 2).toBeCloseTo(600, 1);
    });

    it('uses eye positions after rotation', () => {
        const rotation = levellingRotation(tilted.eyes);
        const box = computeCropBox(tilted, 1200, 1600, rotation, passport);
        const centre = { x: 600, y: 800 };
        const eyes = tilted.eyes.map((e) => rotatePoint(e, centre, rotation));

        expect(eyes[0].y).toBeCloseTo(eyes[1].y, 1); // levelled
        expect(box.x + box.w / 2).toBeCloseTo((eyes[0].x + eyes[1].x) / 2, 1);
    });

    it('falls back to a centred crop of the right ratio', () => {
        const box = centredCropBox(1000, 1000, passport);
        expect(box.w / box.h).toBeCloseTo(413 / 531, 2);
        expect(outsideFraction(box, 1000, 1000)).toBe(0);
    });
});

describe('rotation', () => {
    it('measures the eye line angle regardless of eye order', () => {
        expect(eyeLineAngle(tilted.eyes)).toBeCloseTo(10, 0);
        expect(eyeLineAngle([tilted.eyes[1], tilted.eyes[0]])).toBeCloseTo(
            10,
            0,
        );
    });

    it('levels a tilted head and is clamped to ±15°', () => {
        expect(levellingRotation(tilted.eyes)).toBeCloseTo(-10, 0);
        expect(
            levellingRotation([
                { x: 0, y: 0 },
                { x: 100, y: 100 },
            ]),
        ).toBe(-15);
        expect(levellingRotation(straight.eyes)).toBeCloseTo(0, 5);
    });

    it('rotates points clockwise like the canvas', () => {
        const p = rotatePoint({ x: 10, y: 0 }, { x: 0, y: 0 }, 90);
        expect(p.x).toBeCloseTo(0, 6);
        expect(p.y).toBeCloseTo(10, 6);
    });
});

describe('warnings', () => {
    const base = {
        imgW: 1200,
        imgH: 1600,
        rawAngle: 0,
        blurScore: 200,
        preset: passport,
    };

    it('no warnings for a good photo', () => {
        const crop = computeCropBox(straight, 1200, 1600, 0, passport);
        expect(computeWarnings({ ...base, faces: [straight], crop })).toEqual(
            [],
        );
    });

    it('no_face', () => {
        expect(computeWarnings({ ...base, faces: [], crop: null })).toEqual([
            'no_face',
        ]);
        // Low-confidence detections do not count.
        expect(
            computeWarnings({
                ...base,
                faces: [{ ...straight, score: 0.3 }],
                crop: null,
            }),
        ).toEqual(['no_face']);
    });

    it('multi_face only for comparable faces', () => {
        const other = { ...straight, box: { ...straight.box, x: 100 } };
        const tiny = { ...straight, box: { x: 10, y: 10, w: 40, h: 40 } };
        const crop = computeCropBox(straight, 1200, 1600, 0, passport);
        expect(
            computeWarnings({ ...base, faces: [straight, other], crop }),
        ).toContain('multi_face');
        expect(
            computeWarnings({ ...base, faces: [straight, tiny], crop }),
        ).not.toContain('multi_face');
    });

    it('low_res when the crop is much smaller than the print size', () => {
        const small = { ...straight, box: { x: 580, y: 600, w: 60, h: 70 } };
        const crop = computeCropBox(small, 1200, 1600, 0, passport);
        expect(computeWarnings({ ...base, faces: [small], crop })).toContain(
            'low_res',
        );
    });

    it('blurry, tilted and cut_off', () => {
        const crop = computeCropBox(straight, 1200, 1600, 0, passport);
        expect(
            computeWarnings({
                ...base,
                faces: [straight],
                crop,
                blurScore: BLUR_THRESHOLD - 1,
            }),
        ).toContain('blurry');
        expect(
            computeWarnings({ ...base, faces: [straight], crop, rawAngle: 22 }),
        ).toContain('tilted');

        const atTop = {
            ...straight,
            box: { x: 450, y: 0, w: 300, h: 340 },
            eyes: [
                { x: 540, y: 100 },
                { x: 660, y: 100 },
            ] as FaceDetection['eyes'],
        };
        const crop2 = computeCropBox(atTop, 1200, 1600, 0, passport);
        expect(
            computeWarnings({ ...base, faces: [atTop], crop: crop2 }),
        ).toContain('cut_off');
    });
});

describe('measurements', () => {
    it('sharp edges score higher than a flat image', () => {
        const w = 64;
        const flat = new Float32Array(w * w).fill(128);
        const stripes = new Float32Array(w * w).map((_, i) =>
            (i % w) % 2 ? 255 : 0,
        );
        expect(laplacianVariance(flat, w, w)).toBe(0);
        expect(laplacianVariance(stripes, w, w)).toBeGreaterThan(1000);
    });

    it('auto levels brighten dark faces and leave good ones alone', () => {
        const dark = new Uint32Array(256);
        for (let i = 40; i < 90; i++) dark[i] = 100;
        expect(autoLevels(dark).brightness).toBeGreaterThan(10);

        const good = new Uint32Array(256);
        for (let i = 70; i < 230; i++) good[i] = 100;
        const levels = autoLevels(good);
        expect(Math.abs(levels.brightness)).toBeLessThanOrEqual(5);
        expect(Math.abs(levels.contrast)).toBeLessThanOrEqual(5);
    });

    it('adjustments change pixels predictably', () => {
        const px = new Uint8ClampedArray([100, 150, 200, 255]);
        applyAdjustments(px, { brightness: 10, contrast: 0, saturation: -100 });
        expect(px[0]).toBe(px[1]);
        expect(px[1]).toBe(px[2]);

        const hist = luminanceHistogram(
            new Uint8ClampedArray([0, 0, 0, 255, 255, 255, 255, 255]),
        );
        expect(hist[0]).toBe(1);
        expect(hist[255]).toBe(1);
    });

    it('resizes to the 2400 px long side', () => {
        expect(fitWithin(4032, 3024, 2400)).toMatchObject({ w: 2400, h: 1800 });
        expect(fitWithin(800, 600, 2400)).toMatchObject({
            w: 800,
            h: 600,
            scale: 1,
        });
    });
});

describe('turnCrop', () => {
    it('keeps the photo point under the guide cross where it is', () => {
        const box = { x: 700, y: 400, w: 200, h: 250 };
        const pivot = { x: 0.5, y: 0.46 };
        const centre = { x: 768, y: 1024 };
        const under = (b: typeof box, rotation: number) =>
            rotatePoint(
                { x: b.x + b.w * pivot.x, y: b.y + b.h * pivot.y },
                centre,
                -rotation,
            );
        const turned = turnCrop(box, 4, -20, 1536, 2048, pivot);

        expect(turned.w).toBe(200);
        expect(turned.h).toBe(250);
        expect(under(turned, -20).x).toBeCloseTo(under(box, 4).x);
        expect(under(turned, -20).y).toBeCloseTo(under(box, 4).y);

        const back = turnCrop(turned, -20, 4, 1536, 2048, pivot);
        expect(back.x).toBeCloseTo(box.x);
        expect(back.y).toBeCloseTo(box.y);
    });
});
