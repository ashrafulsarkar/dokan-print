<?php

namespace App\Actions\Shops;

use App\Enums\ShopRole;
use App\Models\PhotoPreset;
use App\Models\PriceRule;
use App\Models\Shop;
use App\Models\User;
use App\Services\Billing\SubscriptionService;
use App\Services\Referrals\ReferralService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A new shop with sensible defaults: common presets switched on (passport = default) and
 * a starter price list the owner can edit (§8.3).
 */
class CreateShop
{
    /** Starter prices in paisa. */
    public const STARTER_PRICES = [
        ['service' => 'bw_page', 'paper' => null, 'duplex' => false, 'min_qty' => 1, 'unit_price' => 300],
        ['service' => 'bw_page', 'paper' => null, 'duplex' => false, 'min_qty' => 50, 'unit_price' => 200],
        ['service' => 'bw_page', 'paper' => null, 'duplex' => true, 'min_qty' => 1, 'unit_price' => 250],
        ['service' => 'color_page', 'paper' => null, 'duplex' => false, 'min_qty' => 1, 'unit_price' => 1000],
        ['service' => 'photo', 'paper' => null, 'duplex' => false, 'min_qty' => 1, 'unit_price' => 4000],
        ['service' => 'nid_copy', 'paper' => null, 'duplex' => false, 'min_qty' => 1, 'unit_price' => 500],
    ];

    public function __construct(private SubscriptionService $subscriptions, private ReferralService $referrals) {}

    public function handle(User $owner, array $data): Shop
    {
        return DB::transaction(function () use ($owner, $data) {
            $presets = PhotoPreset::query()->where('is_active', true)->orderBy('sort_order')->get();
            $default = $presets->firstWhere('slug', 'bd-passport') ?? $presets->first();

            $shop = Shop::create([
                'owner_id' => $owner->id,
                'name' => $data['name'],
                'slug' => $data['slug'] ?? $this->uniqueSlug($data['name']),
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'district' => $data['district'] ?? null,
                'upazila' => $data['upazila'] ?? null,
                'default_photo_preset_id' => $default?->id,
                'default_photo_copies' => $default?->default_copies ?? 4,
                'settings' => Shop::SETTING_DEFAULTS,
            ]);

            $shop->users()->attach($owner->id, ['role' => ShopRole::Owner->value, 'accepted_at' => now()]);
            $shop->photoPresets()->attach($presets->pluck('id'));

            foreach (self::STARTER_PRICES as $rule) {
                PriceRule::create($rule + ['shop_id' => $shop->id]);
            }

            // Free trial, no payment needed (§10.1), on the plan picked on the pricing page.
            // Once per owner: a further shop starts on a paid plan, or trials would never end.
            if (! Shop::query()->where('owner_id', $owner->id)->whereKeyNot($shop->id)->exists()) {
                $this->subscriptions->startTrial($shop, $this->subscriptions->trialPlan($data['plan'] ?? null));
            }

            // Referral code from the /r/{code} link or typed at sign-up (§10.5).
            $this->referrals->record($shop, $data['referral_code'] ?? $owner->referral_code_used);

            return $shop;
        });
    }

    public function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'shop';
        $base = Str::limit($base, 40, '');
        $slug = $base;

        while (Shop::slugTaken($slug) || in_array($slug, self::RESERVED, true)) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }

        return $slug;
    }

    public const RESERVED = ['admin', 'api', 'dashboard', 'login', 'register', 'shops', 'settings', 'sig', 'build'];
}
