<?php

namespace App\Actions\Shops;

use App\Models\PriceRule;
use App\Models\Shop;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Saves the prices, presets and defaults page (§8.3) in one transaction. Taka in, paisa stored. */
class UpdateShopPricing
{
    public function handle(Shop $shop, array $data): void
    {
        DB::transaction(function () use ($shop, $data) {
            PriceRule::withoutGlobalScopes()->where('shop_id', $shop->id)->delete();

            foreach ($data['rules'] ?? [] as $rule) {
                PriceRule::create([
                    'shop_id' => $shop->id,
                    'service' => $rule['service'],
                    'paper' => $rule['paper'] ?? null,
                    'duplex' => $rule['duplex'],
                    'min_qty' => $rule['min_qty'],
                    'unit_price' => Money::toPaisa($rule['price']),
                ]);
            }

            $sync = [];
            foreach ($data['presets'] ?? [] as $preset) {
                if ($preset['enabled']) {
                    $sync[$preset['id']] = ['price_override' => $preset['price_override'] !== null ? Money::toPaisa($preset['price_override']) : null];
                }
            }

            if ($sync) {
                $shop->photoPresets()->sync($sync);
            }

            $defaults = $data['defaults'];
            if (! isset($sync[$defaults['default_photo_preset_id'] ?? 0])) {
                $defaults['default_photo_preset_id'] = array_key_first($sync) ?? $shop->default_photo_preset_id;
            }

            $settings = array_merge($shop->settings ?? [], $data['settings']);
            $settings['min_order_total'] = Money::toPaisa($settings['min_order_total'] ?? 0);

            $shop->fill($defaults + ['settings' => $settings])->save();
        });
    }
}
