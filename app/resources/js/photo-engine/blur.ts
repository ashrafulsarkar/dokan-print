/**
 * Sharpness score: variance of the Laplacian on a grayscale image (§6.2-7 "blurry").
 * Run on a face crop scaled to ≤256 px so scores are comparable between photos.
 */
export function laplacianVariance(
    gray: Float32Array,
    w: number,
    h: number,
): number {
    if (w < 3 || h < 3) {
        return 0;
    }

    let sum = 0;
    let sumSq = 0;
    let n = 0;

    for (let y = 1; y < h - 1; y++) {
        for (let x = 1; x < w - 1; x++) {
            const i = y * w + x;
            const lap =
                gray[i - w] +
                gray[i + w] +
                gray[i - 1] +
                gray[i + 1] -
                4 * gray[i];
            sum += lap;
            sumSq += lap * lap;
            n++;
        }
    }

    const mean = sum / n;

    return sumSq / n - mean * mean;
}

export function toGray(rgba: Uint8ClampedArray): Float32Array {
    const out = new Float32Array(rgba.length / 4);

    for (let i = 0, j = 0; i < rgba.length; i += 4, j++) {
        out[j] = 0.299 * rgba[i] + 0.587 * rgba[i + 1] + 0.114 * rgba[i + 2];
    }

    return out;
}
