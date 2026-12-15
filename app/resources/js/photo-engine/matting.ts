/**
 * Precise background removal for the shop's PC: BiRefNet-lite (MIT), run on the graphics
 * card through ONNX Runtime Web. It tells hair from a window grille where the small selfie
 * segmenter cannot, but it is a ~114 MB download (once) and needs WebGPU, so it is not for
 * phones. Without it the engine works on with the segmenter (segment.ts).
 *
 * The model file is made by scripts/matting-model.mjs.
 */
import { createCanvas, ctx2d } from './canvas';
import type { AnyCanvas } from './canvas';
import { fetchModel } from './download';
import type { Progress } from './download';
import type { Box } from './types';

export interface MattingPaths {
    /** ONNX Runtime Web (its .wasm lies next to it). Loaded only when needed. */
    ort: string;
    matting: string;
}

/** Side of the model's input and output. */
export const MATTE_SIZE = 1024;

export interface Matting {
    /** Person alpha 0..1, MATTE_SIZE², stretched over `box` (which must lie in the image). */
    matte(image: AnyCanvas, box: Box): Promise<Float32Array>;
}

/** The little of ONNX Runtime Web used here. */
interface Ort {
    env: { wasm: { wasmPaths?: { wasm: string }; numThreads?: number } };
    InferenceSession: {
        create(
            model: Uint8Array,
            options: { executionProviders: string[] },
        ): Promise<{
            inputNames: readonly string[];
            outputNames: readonly string[];
            run(
                feeds: Record<string, unknown>,
            ): Promise<Record<string, { data: Float32Array }>>;
        }>;
    };
    Tensor: new (
        type: 'float32',
        data: Float32Array,
        dims: number[],
    ) => {
        dispose(): void;
    };
}

interface Gpu {
    requestAdapter(): Promise<{
        features: { has(name: string): boolean };
    } | null>;
}

const MEAN = [0.485, 0.456, 0.406];
const STD = [0.229, 0.224, 0.225];

/** null when this computer cannot run it. */
export async function loadMatting(
    paths: MattingPaths,
    onProgress: (p: Progress) => void = () => undefined,
): Promise<Matting | null> {
    const gpu = (navigator as Navigator & { gpu?: Gpu }).gpu;
    const adapter = await gpu?.requestAdapter();

    // The model's weights are 16-bit floats.
    if (!adapter?.features.has('shader-f16')) {
        return null;
    }

    const ort = (await import(/* @vite-ignore */ paths.ort)) as Ort;
    // Only the .wasm: its loader is already inside the bundle.
    ort.env.wasm.wasmPaths = {
        wasm: new URL('ort-wasm-simd-threaded.asyncify.wasm', paths.ort).href,
    };
    ort.env.wasm.numThreads = 1;
    const session = await ort.InferenceSession.create(
        await fetchModel(paths.matting, onProgress),
        { executionProviders: ['webgpu'] },
    );

    return {
        async matte(image, box) {
            const S = MATTE_SIZE;
            const n = S * S;
            const canvas = createCanvas(S, S);
            const ctx = ctx2d(canvas, { willReadFrequently: true });
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(image, box.x, box.y, box.w, box.h, 0, 0, S, S);
            const rgba = ctx.getImageData(0, 0, S, S).data;
            const data = new Float32Array(3 * n);

            for (let i = 0; i < n; i++) {
                for (let c = 0; c < 3; c++) {
                    data[c * n + i] =
                        (rgba[i * 4 + c] / 255 - MEAN[c]) / STD[c];
                }
            }

            const input = new ort.Tensor('float32', data, [1, 3, S, S]);
            const result = await session.run({
                [session.inputNames[0]]: input,
            });
            input.dispose();

            // The model answers in logits.
            return result[session.outputNames[0]].data.map(
                (v) => 1 / (1 + Math.exp(-v)),
            );
        },
    };
}

/**
 * The part of the photo to look at closely: head and shoulders with some room, so every
 * preset's crop fits in it; the whole photo when there is no face.
 */
export function matteBox(face: Box | null, w: number, h: number): Box {
    if (!face) {
        return { x: 0, y: 0, w, h };
    }

    const side = Math.max(face.w, face.h) * 2.8;
    const cx = face.x + face.w / 2;
    const cy = face.y + face.h / 2;
    const x = Math.max(0, Math.round(cx - side / 2));
    const y = Math.max(0, Math.round(cy - side * 0.48));

    return {
        x,
        y,
        w: Math.min(w, Math.round(cx + side / 2)) - x,
        h: Math.min(h, Math.round(cy + side * 0.52)) - y,
    };
}
