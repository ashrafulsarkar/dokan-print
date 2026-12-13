/**
 * DokanPrint Photo Engine — shared types.
 *
 * Coordinate model (mirrored by App\Services\Photos\PhotoValidator):
 * - The *straightened* image is the EXIF-oriented, resized source (≤2400 px long side).
 * - `rotation` (degrees, clockwise positive) rotates that image about its centre.
 * - `crop_box` {x, y, w, h} is an axis-aligned box in pixels of the rotated image.
 */

export const ENGINE_VERSION = '1.1.0';

export type Warning =
    | 'no_face'
    | 'multi_face'
    | 'low_res'
    | 'blurry'
    | 'tilted'
    | 'cut_off';

export interface Point {
    x: number;
    y: number;
}

export interface Box {
    x: number;
    y: number;
    w: number;
    h: number;
}

export interface FaceDetection {
    box: Box;
    /** Eye keypoints in image pixels. Order does not matter. */
    eyes: [Point, Point];
    score: number;
}

export interface PresetRules {
    id: number;
    slug?: string;
    name?: string;
    width_px: number;
    height_px: number;
    width_mm?: number | null;
    height_mm?: number | null;
    dpi?: number;
    head_height_ratio: number;
    eye_line_ratio: number;
    background: string;
    max_kb?: number | null;
    output?: 'print' | 'digital' | 'both';
    /** 'signature' = ink on paper (no face, no mask). */
    subject?: 'face' | 'signature';
    default_copies?: number;
}

export interface PhotoParams {
    crop_box: Box;
    rotation: number;
    /** '#rrggbb', or null to keep the original background. */
    background: string | null;
    brightness: number;
    contrast: number;
    saturation: number;
    auto: boolean;
    engine_version: string;
    preset_id: number;
    processed_on?: 'customer' | 'dashboard' | 'agent';
}

/** What processing a photo produces (§6.2 step 9). */
export interface EngineResult {
    straightened: Blob;
    mask: Blob | null;
    final: Blob;
    thumb: Blob;
    params: PhotoParams;
    warnings: Warning[];
    /** Kept so a size change can be re-rendered without detecting again. */
    analysis: Analysis;
}

export interface Analysis {
    width: number;
    height: number;
    faces: FaceDetection[];
    blurScore: number | null;
    autoBrightness: number;
    autoContrast: number;
    /** Where the ink is, for signature presets. */
    inkBox?: Box | null;
    /** Levels measured on the whole picture (signatures: whiter paper, darker ink). */
    pageBrightness?: number;
    pageContrast?: number;
}
