<?php

namespace App\Models;

use App\Enums\PhotoOutput;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property array{bn?: string, en?: string} $name
 * @property float|null $width_mm
 * @property float|null $height_mm
 * @property int $width_px
 * @property int $height_px
 * @property int $dpi
 * @property float $head_height_ratio
 * @property float $eye_line_ratio
 * @property array<int, string> $backgrounds
 * @property int|null $max_kb
 * @property PhotoOutput $output
 * @property int $default_copies
 * @property string $subject face|signature
 */
#[Fillable([
    'slug', 'name', 'width_mm', 'height_mm', 'width_px', 'height_px', 'dpi', 'head_height_ratio',
    'eye_line_ratio', 'backgrounds', 'max_kb', 'output', 'subject', 'default_copies', 'sort_order', 'is_active',
])]
class PhotoPreset extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'backgrounds' => 'array',
            'width_mm' => 'float',
            'height_mm' => 'float',
            'head_height_ratio' => 'float',
            'eye_line_ratio' => 'float',
            'output' => PhotoOutput::class,
            'is_active' => 'boolean',
        ];
    }

    public function label(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $this->name[$locale] ?? $this->name['en'] ?? $this->slug;
    }

    /** White edge inside the cut line on the print sheet, in mm (§6.4). */
    public function borderMm(): float
    {
        return (float) (config('dokanprint.photo_border_mm')[$this->slug] ?? 0);
    }

    public function isPrintable(): bool
    {
        return $this->output !== PhotoOutput::Digital && $this->width_mm && $this->height_mm;
    }

    /** A signature preset has no face: no mask, no face guides (Teletalk স্বাক্ষর). */
    public function isSignature(): bool
    {
        return $this->subject === 'signature';
    }

    public function isDigital(): bool
    {
        return $this->output !== PhotoOutput::Print;
    }

    /** Rules the browser Photo Engine needs (sent as JSON on page load, §6.2-4). */
    public function engineRules(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->label(),
            'width_px' => $this->width_px,
            'height_px' => $this->height_px,
            'width_mm' => $this->width_mm,
            'height_mm' => $this->height_mm,
            'dpi' => $this->dpi,
            'head_height_ratio' => $this->head_height_ratio,
            'eye_line_ratio' => $this->eye_line_ratio,
            'background' => $this->backgrounds[0] ?? '#ffffff',
            'max_kb' => $this->max_kb,
            'output' => $this->output->value,
            'subject' => $this->subject ?? 'face',
            'default_copies' => $this->default_copies,
        ];
    }
}
