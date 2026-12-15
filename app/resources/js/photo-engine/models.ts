/**
 * MediaPipe models (Apache-2.0), served from our own domain and cached by the service
 * worker so a phone downloads them only once (§3 Photo Engine).
 */
import {
    FaceDetector,
    FilesetResolver,
    ImageSegmenter,
} from '@mediapipe/tasks-vision';
import type { MattingPaths } from './matting';
import type { FaceDetection } from './types';

export interface ModelPaths {
    wasmBase: string;
    faceModel: string;
    segmenterModel: string;
    useModule?: boolean;
    /** The precise model for the shop's PC (matting.ts). Left out: never loaded. */
    precise?: MattingPaths;
}

export const DEFAULT_PATHS: ModelPaths = {
    wasmBase: '/mediapipe/wasm',
    faceModel: '/models/blaze_face_short_range.tflite',
    segmenterModel: '/models/selfie_segmenter.tflite',
    precise: {
        ort: '/vendor/ort/ort.js',
        matting: '/models/birefnet-lite-v1.onnx',
    },
};

export interface Models {
    detectFaces(
        image: TexImageSource | OffscreenCanvas | ImageBitmap,
        w: number,
        h: number,
    ): FaceDetection[];
    segment(
        image: TexImageSource | OffscreenCanvas | ImageBitmap,
    ): Float32Array | null;
}

export async function loadModels(
    paths: ModelPaths = DEFAULT_PATHS,
): Promise<Models> {
    const fileset = await FilesetResolver.forVisionTasks(
        paths.wasmBase,
        paths.useModule,
    );

    const [detector, segmenter] = await Promise.all([
        FaceDetector.createFromOptions(fileset, {
            baseOptions: { modelAssetPath: paths.faceModel, delegate: 'CPU' },
            runningMode: 'IMAGE',
            minDetectionConfidence: 0.5,
        }),
        ImageSegmenter.createFromOptions(fileset, {
            baseOptions: {
                modelAssetPath: paths.segmenterModel,
                delegate: 'CPU',
            },
            runningMode: 'IMAGE',
            outputCategoryMask: false,
            outputConfidenceMasks: true,
        }),
    ]);

    return {
        detectFaces(image, w, h) {
            const result = detector.detect(image as ImageBitmap);

            return result.detections.flatMap((d) => {
                const b = d.boundingBox;
                const k = d.keypoints;

                if (!b || k.length < 2) {
                    return [];
                }

                return [
                    {
                        box: {
                            x: b.originX,
                            y: b.originY,
                            w: b.width,
                            h: b.height,
                        },
                        // BlazeFace keypoints 0 and 1 are the eyes, normalised 0..1.
                        eyes: [
                            { x: k[0].x * w, y: k[0].y * h },
                            { x: k[1].x * w, y: k[1].y * h },
                        ],
                        score: d.categories[0]?.score ?? 0,
                    },
                ];
            });
        },

        segment(image) {
            const result = segmenter.segment(image as ImageBitmap);
            const masks = result.confidenceMasks ?? [];
            // Selfie segmenter: the last mask is the person.
            const mask = masks[masks.length - 1];
            const data = mask
                ? new Float32Array(mask.getAsFloat32Array())
                : null;
            masks.forEach((m) => m.close());

            return data;
        },
    };
}
