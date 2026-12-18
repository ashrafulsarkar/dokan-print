<?php

namespace App\Support\Presenters;

use App\Models\PhotoPreset;
use App\Models\Shop;
use App\Models\ShopService;
use App\Services\Counters;

/**
 * Everything the order board needs besides the orders themselves. Shared by the board page
 * and the agent's local-first sync (decision 99), so both show the same thing.
 */
class BoardContext
{
    /** @return array<string, mixed> */
    public function for(Shop $shop): array
    {
        return [
            'counters' => app(Counters::class)->active($shop)->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'presets' => $shop->photoPresets()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn (PhotoPreset $p) => $p->engineRules())->values(),
            'papers' => ['document' => ['A4', 'Legal', 'Letter'], 'photo' => ['4R', 'A4']],
            'savedPhotoDays' => max(1, min(30, (int) $shop->saved_photo_days)),
            'services' => ShopService::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn (ShopService $s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'price' => $s->price !== null ? $s->price / 100 : null,
                    'requires_file' => $s->requires_file,
                ])->values(),
        ];
    }
}
