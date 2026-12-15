<?php

namespace App\Services\Photos;

use App\Enums\Paper;
use App\Enums\ProcessingStatus;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\Files\FileStore;

/**
 * Accepts a Photo Engine result for an order item (from the customer's browser, the
 * dashboard fallback or the editor), validates it and builds the print sheet / digital
 * file. The final JPEG the shop previews is exactly the file placed on the sheet (§6.2).
 */
class PhotoProcessor
{
    public function __construct(
        private PhotoValidator $validator,
        private SheetBuilder $sheets,
        private FileStore $files,
    ) {}

    /**
     * @param  array{mask?: string|null, final?: string|null, params?: mixed, warnings?: mixed, edited?: bool}  $submission
     *                                                                                                                       relative paths on the private disk, already moved into the order folder
     */
    public function apply(OrderItem $item, array $submission, ?User $by = null): OrderItem
    {
        $preset = $item->photoPreset;
        $final = $submission['final'] ?? null;
        $mask = $submission['mask'] ?? null;
        $edited = (bool) ($submission['edited'] ?? false);

        // No preset, or only a HEIC/WebP original the phone could not decode: the dashboard
        // Photo Engine converts and processes it (§6.2 fallback).
        if (! $preset || (! $item->straightened_path && $item->original_path)) {
            $this->files->delete($final, $mask);

            return $this->markPending($item);
        }

        $result = $this->validator->validate(
            $preset,
            $item->straightened_path ? $this->files->absolute($item->straightened_path) : null,
            // An editor save keeps the stored mask unless it sends a new one.
            ($checkMask = $mask ?? $item->edited_mask_path ?? $item->mask_path) ? $this->files->absolute($checkMask) : null,
            $final ? $this->files->absolute($final) : null,
            $submission['params'] ?? null,
            $submission['warnings'] ?? [],
        );

        if ($result['straightened'] === null) {
            $this->files->delete($final, $mask);
            $item->forceFill([
                'processing_status' => ProcessingStatus::Error,
                'processing_error' => __('orders.errors.photo_unreadable'),
            ])->save();

            return $item;
        }

        // Mask: keep only if it matches the straightened image.
        if ($mask && $result['mask_ok']) {
            $column = $edited ? 'edited_mask_path' : 'mask_path';
            $this->files->delete($item->{$column});
            $item->{$column} = $mask;
        } else {
            $this->files->delete($mask);
        }

        if (array_key_exists('warnings', $submission)) {
            $item->warnings = $result['warnings'];
        }

        if (! $result['final_ok']) {
            $this->files->delete($final);

            return $this->markPending($item);
        }

        $this->files->delete($item->final_image_path !== $final ? $item->final_image_path : null);
        $item->final_image_path = $final;
        $item->photo_params = $result['params'];

        if ($by && $edited) {
            $item->edited_by = $by->id;
            $item->edited_at = now();
        }

        $this->buildOutputs($item);

        return $item;
    }

    /** (Re)build the sheet PDF and digital file from the current final image. */
    public function buildOutputs(OrderItem $item): void
    {
        $preset = $item->photoPreset;

        if (! $preset || ! $item->final_image_path) {
            $this->markPending($item);

            return;
        }

        if ($preset->isPrintable()) {
            $paper = $this->paperFor($item, $preset->width_mm, $preset->height_mm);
            $built = $this->sheets->build(
                [['path' => $this->files->absolute($item->final_image_path), 'copies' => $item->copies]],
                $preset->width_mm,
                $preset->height_mm,
                $paper,
                $preset->borderMm(),
            );

            $this->files->delete($item->print_path);
            $item->print_path = $this->files->put($this->files->newPath(dirname($item->final_image_path), 'pdf'), $built['pdf']);
            $item->paper = $paper->value;
            $item->paper_layout = $built['layout'];
            $item->sheet_copies = $built['layout']['sheets'];
            $item->page_count = $built['layout']['sheets'];
            $item->sha256 = $this->files->sha256($item->print_path);
        } else {
            $item->print_path = null;
            $item->paper_layout = null;
        }

        $item->digital_path = $preset->isDigital() ? $item->final_image_path : null;
        $item->processing_status = ProcessingStatus::Ready;
        $item->processing_error = null;
        $item->save();
    }

    /** The item's paper, or A4 when the preset does not fit on the chosen paper. */
    private function paperFor(OrderItem $item, float $w, float $h): Paper
    {
        $paper = Paper::tryFrom((string) $item->paper);

        if (! $paper || ! in_array($paper, Paper::photoPapers(), true)) {
            $paper = Paper::R4;
        }

        [$pw, $ph] = $paper->sizeMm();
        $fits = ($w <= $pw - 4 && $h <= $ph - 4) || ($w <= $ph - 4 && $h <= $pw - 4);

        return $fits ? $paper : Paper::A4;
    }

    private function markPending(OrderItem $item): OrderItem
    {
        $this->files->delete($item->print_path, $item->final_image_path);
        $item->forceFill([
            'final_image_path' => null,
            'print_path' => null,
            'digital_path' => null,
            'photo_params' => null,
            'processing_status' => ProcessingStatus::AutoPending,
        ])->save();

        return $item;
    }
}
