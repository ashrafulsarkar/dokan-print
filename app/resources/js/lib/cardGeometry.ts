/**
 * Pure geometry for the ID card copy (§7.1). Kept free of OpenCV so it can be unit-tested.
 */

export interface Pt {
    x: number;
    y: number;
}

/** ID-1 card (NID, licence, student ID): 85.6 × 54 mm. */
export const CARD_MM = { w: 85.6, h: 54 } as const;
/** Output at 300 DPI. */
export const CARD_PX = {
    w: Math.round((CARD_MM.w / 25.4) * 300),
    h: Math.round((CARD_MM.h / 25.4) * 300),
} as const;

/** A passport's data page (ID-3): 125 × 88 mm. */
export const PASSPORT_MM = { w: 125, h: 88 } as const;

/** A birth certificate: one upright A4 page, no back. */
export const PAGE_MM = { w: 210, h: 297 } as const;

/** Whether a kind is a single sheet of paper instead of a two-sided card. */
export const isPage = (kind: string) => kind === 'birth';

/** The real size of what is copied: an A4 page, a passport page or an ID-1 card. */
export function docMm(kind: string): { w: number; h: number } {
    if (isPage(kind)) {
        return PAGE_MM;
    }

    return kind === 'passport' ? PASSPORT_MM : CARD_MM;
}

/** The straightened output for a kind: 300 DPI, or 200 DPI for a whole A4 page. */
export function docPx(kind: string): { w: number; h: number } {
    const mm = docMm(kind);
    const dpi = isPage(kind) ? 200 : 300;

    return {
        w: Math.round((mm.w / 25.4) * dpi),
        h: Math.round((mm.h / 25.4) * dpi),
    };
}

/** Longest side the photo is kept at: a whole page needs more detail than a card. */
export const sourceMax = (kind: string) => (isPage(kind) ? 3000 : 2000);

/** JPEG quality of the straightened picture (a page is six times a card's pixels). */
export const jpegQuality = (kind: string) => (isPage(kind) ? 0.85 : 0.92);

/**
 * Four points → [top-left, top-right, bottom-right, bottom-left], whatever order they
 * came in (smallest x+y is top-left, largest is bottom-right; y−x splits the other two).
 */
export function orderCorners(points: Pt[]): [Pt, Pt, Pt, Pt] {
    if (points.length !== 4) {
        throw new Error('Need exactly four corners');
    }

    const bySum = [...points].sort((a, b) => a.x + a.y - (b.x + b.y));
    const tl = bySum[0];
    const br = bySum[3];
    const [p, q] = [bySum[1], bySum[2]];
    // Of the remaining two, top-right has the smaller y − x.
    const [tr, bl] = p.y - p.x < q.y - q.x ? [p, q] : [q, p];

    return [tl, tr, br, bl];
}

const dist = (a: Pt, b: Pt) => Math.hypot(a.x - b.x, a.y - b.y);

/**
 * The card is always laid out landscape. If the photo shows it standing up (the long sides
 * are vertical), rotate the corner order a quarter turn so the long side becomes the width.
 */
export function landscapeCorners(c: [Pt, Pt, Pt, Pt]): [Pt, Pt, Pt, Pt] {
    const [tl, tr, br, bl] = c;
    const horizontal = (dist(tl, tr) + dist(bl, br)) / 2;
    const vertical = (dist(tl, bl) + dist(tr, br)) / 2;

    return vertical > horizontal ? [bl, tl, tr, br] : c;
}

/**
 * The same for an output of any shape: a page comes out standing up, a card lying down.
 */
export function orientCorners(
    c: [Pt, Pt, Pt, Pt],
    portrait: boolean,
): [Pt, Pt, Pt, Pt] {
    const turned = landscapeCorners(c);

    if (!portrait) {
        return turned;
    }

    // Already standing up when the landscape rule wanted to turn it.
    const [tl, tr, br, bl] = c;

    return turned === c ? [bl, tl, tr, br] : c;
}

/** Quadrilateral area (shoelace), for "is this big enough to be the card". */
export function quadArea(c: Pt[]): number {
    let a = 0;

    for (let i = 0; i < c.length; i++) {
        const j = (i + 1) % c.length;
        a += c[i].x * c[j].y - c[j].x * c[i].y;
    }

    return Math.abs(a) / 2;
}

/** When nothing is found: a card-shaped box in the middle of the picture. */
export function fallbackCorners(
    w: number,
    h: number,
    ratio: number = CARD_MM.w / CARD_MM.h,
    fill = 0.8,
): [Pt, Pt, Pt, Pt] {
    let bw = w * fill;
    let bh = bw / ratio;

    if (bh > h * fill) {
        bh = h * fill;
        bw = bh * ratio;
    }

    const x = (w - bw) / 2;
    const y = (h - bh) / 2;

    return [
        { x, y },
        { x: x + bw, y },
        { x: x + bw, y: y + bh },
        { x, y: y + bh },
    ];
}

/** The starting box for a kind; a page is usually photographed filling the picture. */
export function fallbackFor(
    kind: string,
    w: number,
    h: number,
): [Pt, Pt, Pt, Pt] {
    const mm = docMm(kind);

    return isPage(kind)
        ? fallbackCorners(w, h, w > h ? mm.h / mm.w : mm.w / mm.h, 0.96)
        : fallbackCorners(w, h, mm.w / mm.h);
}

/** Keep a dragged corner inside the picture. */
export function clampPoint(p: Pt, w: number, h: number): Pt {
    return {
        x: Math.min(w, Math.max(0, p.x)),
        y: Math.min(h, Math.max(0, p.y)),
    };
}

/** Whether a found quadrilateral is plausibly a card (big, card-ish proportions). */
export function plausibleCard(
    c: [Pt, Pt, Pt, Pt],
    w: number,
    h: number,
): boolean {
    const [tl, tr, br, bl] = landscapeCorners(c);
    const width = (dist(tl, tr) + dist(bl, br)) / 2;
    const height = (dist(tl, bl) + dist(tr, br)) / 2;
    const ratio = width / Math.max(1, height);

    return quadArea(c) > w * h * 0.12 && ratio > 1.2 && ratio < 2.1;
}
