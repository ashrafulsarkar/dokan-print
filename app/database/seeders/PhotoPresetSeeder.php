<?php

namespace Database\Seeders;

use App\Models\PhotoPreset;
use Illuminate\Database\Seeder;

/**
 * Photo presets (§6.1). Visa sizes must be checked against the embassy websites before
 * launch, so the unverified ones (Saudi, Malaysia) start inactive; the super admin switches
 * them on. The Teletalk sizes come straight from the spec (300×300 ≤100 KB, 300×80 ≤60 KB).
 */
class PhotoPresetSeeder extends Seeder
{
    public static function presets(): array
    {
        $px = fn (float $mm, int $dpi = 300) => (int) round($mm / 25.4 * $dpi);

        return [
            ['slug' => 'bd-passport', 'name' => ['bn' => 'পাসপোর্ট', 'en' => 'Passport'], 'width_mm' => 35, 'height_mm' => 45, 'width_px' => $px(35), 'height_px' => $px(45), 'head_height_ratio' => 0.65, 'eye_line_ratio' => 0.46, 'backgrounds' => ['#ffffff'], 'output' => 'print', 'default_copies' => 4, 'sort_order' => 1, 'is_active' => true],
            ['slug' => 'stamp', 'name' => ['bn' => 'স্ট্যাম্প', 'en' => 'Stamp'], 'width_mm' => 20, 'height_mm' => 25, 'width_px' => $px(20), 'height_px' => $px(25), 'head_height_ratio' => 0.65, 'eye_line_ratio' => 0.46, 'backgrounds' => ['#ffffff'], 'output' => 'print', 'default_copies' => 8, 'sort_order' => 2, 'is_active' => true],
            ['slug' => 'us-visa-2in', 'name' => ['bn' => '২ ইঞ্চি (US ভিসা)', 'en' => '2 inch (US visa)'], 'width_mm' => 51, 'height_mm' => 51, 'width_px' => 600, 'height_px' => 600, 'head_height_ratio' => 0.6, 'eye_line_ratio' => 0.4, 'backgrounds' => ['#ffffff'], 'output' => 'both', 'max_kb' => 240, 'default_copies' => 2, 'sort_order' => 3, 'is_active' => true],
            ['slug' => 'saudi-visa', 'name' => ['bn' => 'সৌদি ভিসা', 'en' => 'Saudi visa'], 'width_mm' => 40, 'height_mm' => 60, 'width_px' => $px(40), 'height_px' => $px(60), 'head_height_ratio' => 0.7, 'eye_line_ratio' => 0.42, 'backgrounds' => ['#ffffff'], 'output' => 'print', 'default_copies' => 4, 'sort_order' => 4, 'is_active' => false],
            ['slug' => 'malaysia-visa', 'name' => ['bn' => 'মালয়েশিয়া ভিসা', 'en' => 'Malaysia visa'], 'width_mm' => 35, 'height_mm' => 50, 'width_px' => $px(35), 'height_px' => $px(50), 'head_height_ratio' => 0.72, 'eye_line_ratio' => 0.44, 'backgrounds' => ['#dbeafe', '#ffffff'], 'output' => 'print', 'default_copies' => 4, 'sort_order' => 5, 'is_active' => false],
            ['slug' => 'teletalk-photo', 'name' => ['bn' => 'Teletalk আবেদনের ছবি', 'en' => 'Teletalk application photo'], 'width_mm' => null, 'height_mm' => null, 'width_px' => 300, 'height_px' => 300, 'head_height_ratio' => 0.62, 'eye_line_ratio' => 0.42, 'backgrounds' => ['#ffffff'], 'output' => 'digital', 'max_kb' => 100, 'default_copies' => 1, 'sort_order' => 6, 'is_active' => true],
            ['slug' => 'teletalk-signature', 'name' => ['bn' => 'Teletalk স্বাক্ষর', 'en' => 'Teletalk signature'], 'width_mm' => null, 'height_mm' => null, 'width_px' => 300, 'height_px' => 80, 'head_height_ratio' => 0.6, 'eye_line_ratio' => 0.5, 'backgrounds' => ['#ffffff'], 'output' => 'digital', 'subject' => 'signature', 'max_kb' => 60, 'default_copies' => 1, 'sort_order' => 7, 'is_active' => true],
        ];
    }

    public function run(): void
    {
        foreach (self::presets() as $preset) {
            PhotoPreset::query()->updateOrCreate(['slug' => $preset['slug']], $preset + ['dpi' => 300, 'subject' => 'face']);
        }
    }
}
