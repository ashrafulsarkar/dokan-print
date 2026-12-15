<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Passport and stamp photos get some background above the hair, as studios here frame them.
 * Presets an admin has already changed are left alone.
 */
return new class extends Migration
{
    private const OLD = ['bd-passport' => [0.75, 0.44], 'stamp' => [0.72, 0.44]];

    private const NEW = [0.65, 0.46];

    public function up(): void
    {
        foreach (self::OLD as $slug => $old) {
            $this->change($slug, $old, self::NEW);
        }
    }

    public function down(): void
    {
        foreach (self::OLD as $slug => $old) {
            $this->change($slug, self::NEW, $old);
        }
    }

    /**
     * @param  array{float, float}  $from  head height, eye line
     * @param  array{float, float}  $to
     */
    private function change(string $slug, array $from, array $to): void
    {
        DB::table('photo_presets')->where('slug', $slug)
            ->whereBetween('head_height_ratio', [$from[0] - 0.0005, $from[0] + 0.0005])
            ->whereBetween('eye_line_ratio', [$from[1] - 0.0005, $from[1] + 0.0005])
            ->update(['head_height_ratio' => $to[0], 'eye_line_ratio' => $to[1]]);
    }
};
