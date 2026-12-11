import type { Pt } from './cardGeometry';
import {
    CARD_PX,
    fallbackCorners,
    landscapeCorners,
    orderCorners,
    plausibleCard,
} from './cardGeometry';

/**
 * Card corner finding and straightening with OpenCV.js (§7.1). Runs only in the shop's
 * dashboard: OpenCV is ~11 MB, too heavy for customers' phones. Loaded once from our own
 * domain and kept by the service worker.
 */

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type CV = any;

let loading: Promise<CV> | null = null;

export function loadOpenCv(src = '/vendor/opencv/opencv.js'): Promise<CV> {
    loading ??= new Promise<CV>((resolve, reject) => {
        const w = window as unknown as { cv?: CV };
        // The Emscripten module is "thenable" and resolves to itself: handing it to a
        // promise as-is loops forever and freezes the page. Drop `then` first.
        const done = (cv: CV) => {
            delete cv.then;
            resolve(cv);
        };
        const ready = async () => {
            let cv = w.cv;

            if (cv instanceof Promise) {
                cv = await cv;
            }

            if (cv?.Mat) {
                done(cv);
            } else if (cv) {
                cv.onRuntimeInitialized = () => done(cv);
            } else {
                reject(new Error('OpenCV did not load'));
            }
        };

        if (w.cv) {
            void ready();

            return;
        }

        const script = document.createElement('script');
        script.src = src;
        script.async = true;
        script.onload = () => void ready();
        script.onerror = () => {
            loading = null;
            reject(new Error('OpenCV download failed'));
        };
        document.head.appendChild(script);
    });

    return loading;
}

/** Find the card's four corners in a picture; falls back to a centred card-shaped box. */
export function detectCorners(
    cv: CV,
    source: HTMLCanvasElement,
): [Pt, Pt, Pt, Pt] {
    const W = source.width;
    const H = source.height;
    const scale = Math.min(1, 800 / Math.max(W, H));
    const mats: CV[] = [];
    const track = <T>(m: T): T => (mats.push(m), m);

    try {
        const src = track(cv.imread(source));
        const small = track(new cv.Mat());
        cv.resize(
            src,
            small,
            new cv.Size(Math.round(W * scale), Math.round(H * scale)),
        );
        const gray = track(new cv.Mat());
        cv.cvtColor(small, gray, cv.COLOR_RGBA2GRAY);
        cv.GaussianBlur(gray, gray, new cv.Size(5, 5), 0);
        const edges = track(new cv.Mat());
        cv.Canny(gray, edges, 40, 120);
        const kernel = track(cv.Mat.ones(5, 5, cv.CV_8U));
        cv.dilate(edges, edges, kernel);

        const contours = track(new cv.MatVector());
        const hierarchy = track(new cv.Mat());
        cv.findContours(
            edges,
            contours,
            hierarchy,
            cv.RETR_EXTERNAL,
            cv.CHAIN_APPROX_SIMPLE,
        );

        const candidates: { area: number; index: number }[] = [];
        for (let i = 0; i < contours.size(); i++) {
            const c = contours.get(i);
            candidates.push({ area: cv.contourArea(c), index: i });
            c.delete();
        }
        candidates.sort((a, b) => b.area - a.area);

        const sw = small.cols;
        const sh = small.rows;

        for (const { index } of candidates.slice(0, 8)) {
            const contour = contours.get(index);
            const approx = new cv.Mat();
            const perimeter = cv.arcLength(contour, true);
            cv.approxPolyDP(contour, approx, 0.02 * perimeter, true);
            let points: Pt[] | null = null;

            if (approx.rows === 4) {
                points = [];
                for (let k = 0; k < 4; k++) {
                    points.push({
                        x: approx.data32S[k * 2],
                        y: approx.data32S[k * 2 + 1],
                    });
                }
            } else if (cv.contourArea(contour) > sw * sh * 0.12) {
                // Rounded card corners often give 5–8 points: use the tight rotated box.
                const box = cv.minAreaRect(contour);
                points = cv.RotatedRect.points(box).map((p: Pt) => ({
                    x: p.x,
                    y: p.y,
                }));
            }

            approx.delete();
            contour.delete();

            if (points) {
                const ordered = orderCorners(points);

                if (plausibleCard(ordered, sw, sh)) {
                    return ordered.map((p) => ({
                        x: p.x / scale,
                        y: p.y / scale,
                    })) as [Pt, Pt, Pt, Pt];
                }
            }
        }
    } finally {
        mats.forEach((m) => m.delete());
    }

    return fallbackCorners(W, H);
}

/** Straighten the card to 1011 × 638 px (85.6 × 54 mm at 300 DPI). */
export function warpCard(
    cv: CV,
    source: HTMLCanvasElement,
    corners: [Pt, Pt, Pt, Pt],
): HTMLCanvasElement {
    const [tl, tr, br, bl] = landscapeCorners(orderCorners(corners));
    const src = cv.imread(source);
    const dst = new cv.Mat();
    const from = cv.matFromArray(4, 1, cv.CV_32FC2, [
        tl.x,
        tl.y,
        tr.x,
        tr.y,
        br.x,
        br.y,
        bl.x,
        bl.y,
    ]);
    const to = cv.matFromArray(4, 1, cv.CV_32FC2, [
        0,
        0,
        CARD_PX.w,
        0,
        CARD_PX.w,
        CARD_PX.h,
        0,
        CARD_PX.h,
    ]);
    const m = cv.getPerspectiveTransform(from, to);

    try {
        cv.warpPerspective(
            src,
            dst,
            m,
            new cv.Size(CARD_PX.w, CARD_PX.h),
            cv.INTER_CUBIC,
            cv.BORDER_REPLICATE,
        );
        const out = document.createElement('canvas');
        cv.imshow(out, dst);

        return out;
    } finally {
        [src, dst, from, to, m].forEach((x) => x.delete());
    }
}
