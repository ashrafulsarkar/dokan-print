<?php

namespace App\Services\Photos;

use App\Enums\PhotoWarning;
use App\Models\PhotoPreset;

/**
 * Validates what the browser Photo Engine sent (§6.2 "সার্ভারের কাজ"). Browser data is
 * never trusted: wrong sizes, crops outside the image or out-of-range numbers are rejected
 * and the item falls back to auto_pending instead of printing something wrong.
 *
 * Coordinate model (shared with resources/js/photo-engine): `crop_box` {x, y, w, h} is in
 * pixels of the straightened image after rotating it by `rotation` degrees about its centre.
 */
class PhotoValidator
{
    private const MAX_SOURCE_SIDE = 8000;

    private const RATIO_TOLERANCE = 0.03;

    /** Real JPEG/PNG with sane dimensions? Returns [w, h, mime] or null. */
    public function imageInfo(?string $absolutePath, array $allowedMimes = ['image/jpeg', 'image/png']): ?array
    {
        if (! $absolutePath || ! is_file($absolutePath)) {
            return null;
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($absolutePath);
        $info = @getimagesize($absolutePath);

        if (! $info || ! in_array($mime, $allowedMimes, true) || $info['mime'] !== $mime) {
            return null;
        }

        [$w, $h] = $info;

        if ($w < 1 || $h < 1 || $w > self::MAX_SOURCE_SIDE || $h > self::MAX_SOURCE_SIDE) {
            return null;
        }

        return [$w, $h, $mime];
    }

    /**
     * @return array{straightened: array{0:int,1:int}|null, mask_ok: bool, final_ok: bool, params: array<string,mixed>|null, warnings: list<string>, errors: list<string>}
     */
    public function validate(PhotoPreset $preset, ?string $straightened, ?string $mask, ?string $final, mixed $params, mixed $warnings = []): array
    {
        $errors = [];
        $source = $this->imageInfo($straightened);

        if (! $source) {
            return ['straightened' => null, 'mask_ok' => false, 'final_ok' => false, 'params' => null, 'warnings' => [], 'errors' => ['straightened_invalid']];
        }

        [$sw, $sh] = $source;

        $maskInfo = $mask ? $this->imageInfo($mask, ['image/png']) : null;
        $maskOk = $maskInfo !== null && $maskInfo[0] === $sw && $maskInfo[1] === $sh;

        if ($mask && ! $maskOk) {
            $errors[] = 'mask_size';
        }

        $cleanParams = is_array($params) ? $this->sanitizeParams($params, $sw, $sh, $preset, $errors) : null;

        if ($params !== null && $cleanParams === null) {
            $errors[] = 'params_invalid';
        }

        $finalOk = false;

        if ($final && $cleanParams !== null) {
            $finalInfo = $this->imageInfo($final, ['image/jpeg']);
            $finalOk = $finalInfo !== null && $finalInfo[0] === $preset->width_px && $finalInfo[1] === $preset->height_px;

            if (! $finalOk) {
                $errors[] = 'final_size';
            } elseif ($preset->max_kb && filesize($final) > $preset->max_kb * 1024 * 1.05) {
                $finalOk = false;
                $errors[] = 'final_too_large';
            }
        }

        // A background colour needs a valid mask to cut the person out.
        if ($cleanParams !== null && $cleanParams['background'] !== null && ! $maskOk) {
            $finalOk = false;
            $errors[] = 'background_without_mask';
        }

        return [
            'straightened' => [$sw, $sh],
            'mask_ok' => $maskOk,
            'final_ok' => $finalOk,
            'params' => $finalOk ? $cleanParams : null,
            'warnings' => $this->sanitizeWarnings($warnings),
            'errors' => $errors,
        ];
    }

    /**
     * @param  list<string>  $errors
     * @return array<string, mixed>|null
     */
    public function sanitizeParams(array $params, int $imgW, int $imgH, PhotoPreset $preset, array &$errors = []): ?array
    {
        $box = $params['crop_box'] ?? null;

        if (! is_array($box)) {
            $errors[] = 'crop_missing';

            return null;
        }

        foreach (['x', 'y', 'w', 'h'] as $k) {
            if (! isset($box[$k]) || ! is_numeric($box[$k]) || ! is_finite((float) $box[$k])) {
                $errors[] = 'crop_not_numeric';

                return null;
            }
            $box[$k] = round((float) $box[$k], 2);
        }

        if ($box['w'] < 32 || $box['h'] < 32 || $box['w'] > $imgW * 2 || $box['h'] > $imgH * 2) {
            $errors[] = 'crop_size';

            return null;
        }

        $expectedRatio = $preset->width_px / $preset->height_px;
        if (abs(($box['w'] / $box['h']) / $expectedRatio - 1) > self::RATIO_TOLERANCE) {
            $errors[] = 'crop_ratio';

            return null;
        }

        // At least half of the crop must lie on the image.
        $overlapW = max(0, min($box['x'] + $box['w'], $imgW) - max($box['x'], 0));
        $overlapH = max(0, min($box['y'] + $box['h'], $imgH) - max($box['y'], 0));
        if ($overlapW * $overlapH < 0.5 * $box['w'] * $box['h']) {
            $errors[] = 'crop_outside';

            return null;
        }

        $rotation = $params['rotation'] ?? 0;
        if (! is_numeric($rotation) || abs((float) $rotation) > 180) {
            $errors[] = 'rotation';

            return null;
        }

        $adjust = [];
        foreach (['brightness', 'contrast', 'saturation'] as $k) {
            $v = $params[$k] ?? 0;
            if (! is_numeric($v) || abs((float) $v) > 100) {
                $errors[] = $k;

                return null;
            }
            $adjust[$k] = round((float) $v, 1);
        }

        $background = $params['background'] ?? null;
        if ($background !== null && $background !== 'original' && ! (is_string($background) && preg_match('/^#[0-9a-fA-F]{6}$/', $background))) {
            $errors[] = 'background';

            return null;
        }

        return [
            'crop_box' => $box,
            'rotation' => round((float) $rotation, 2),
            'background' => $background === 'original' ? null : ($background ? strtolower($background) : null),
            ...$adjust,
            'auto' => (bool) ($params['auto'] ?? false),
            'engine_version' => substr((string) ($params['engine_version'] ?? ''), 0, 20),
            'preset_id' => $preset->id,
            'processed_on' => in_array($params['processed_on'] ?? null, ['customer', 'dashboard', 'agent'], true) ? $params['processed_on'] : 'customer',
        ];
    }

    /** @return list<string> */
    public function sanitizeWarnings(mixed $warnings): array
    {
        if (! is_array($warnings)) {
            return [];
        }

        $allowed = array_column(PhotoWarning::cases(), 'value');

        return array_values(array_unique(array_filter($warnings, fn ($w) => is_string($w) && in_array($w, $allowed, true))));
    }
}
