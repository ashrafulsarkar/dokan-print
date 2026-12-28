<?php

namespace App\Services\Directory;

use App\Models\PriceRule;
use App\Models\Shop;
use App\Services\Billing\Entitlements;
use App\Support\Areas;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Public shop directory (§5.6). Only shops that turned "show in directory" on, are not
 * suspended and whose plan is not expired. Distance is Haversine on our own coordinates —
 * no map API, and the customer's location is never stored.
 */
class ShopDirectory
{
    /** How far "near me" looks. */
    public const RADIUS_KM = 25;

    public function __construct(private Entitlements $entitlements) {}

    /**
     * @param  array{district?: ?string, upazila?: ?string, lat?: ?float, lng?: ?float}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function search(array $filters): Collection
    {
        $lat = $filters['lat'] ?? null;
        $lng = $filters['lng'] ?? null;
        $near = $lat !== null && $lng !== null;

        $query = $this->listed()
            ->when($filters['district'] ?? null, fn ($q, $d) => $q->where('district', $d))
            ->when($filters['upazila'] ?? null, fn ($q, $u) => $q->where('upazila_slug', $u));

        if ($near) {
            // Bounding box in SQL (works on MySQL and SQLite), exact distance below.
            $dLat = self::RADIUS_KM / 111.0;
            $dLng = self::RADIUS_KM / (111.0 * max(0.1, cos(deg2rad($lat))));
            $query->whereBetween('latitude', [$lat - $dLat, $lat + $dLat])
                ->whereBetween('longitude', [$lng - $dLng, $lng + $dLng]);
        }

        $rows = $query->limit(500)->get()
            ->filter(fn (Shop $s) => $this->visible($s))
            ->map(fn (Shop $s) => $this->card($s, $near ? [$lat, $lng] : null));

        if ($near) {
            return $rows->filter(fn ($r) => $r['distance_km'] <= self::RADIUS_KM)
                ->sortBy('distance_km')->values();
        }

        // Featured (Business) first, then open shops, then by name.
        return $rows->sortBy([['featured', 'desc'], ['is_open', 'desc'], ['name', 'asc']])->values();
    }

    /** One listed shop for its own page, or null. */
    public function find(string $slug): ?Shop
    {
        $shop = $this->listed()->where('slug', $slug)->first();

        return $shop && $this->visible($shop) ? $shop : null;
    }

    /**
     * Districts and upazilas that have at least one listed shop (for menus and the sitemap).
     *
     * @return Collection<string, array{name: string, count: int, upazilas: array<string, array{name: string, count: int}>}>
     */
    public function areas(): Collection
    {
        return $this->listed()->whereNotNull('district')->get(['id', 'owner_id', 'district', 'upazila', 'upazila_slug', 'suspended_at', 'updated_at'])
            ->filter(fn (Shop $s) => $this->visible($s))
            ->groupBy('district')
            ->map(fn (Collection $shops, string $district) => [
                'name' => Areas::districtName($district),
                'count' => $shops->count(),
                'upazilas' => $shops->whereNotNull('upazila_slug')->groupBy('upazila_slug')
                    ->map(fn (Collection $u) => ['name' => $u->first()->upazila, 'count' => $u->count()])
                    ->sortKeys()->all(),
            ])
            ->sortBy('name');
    }

    /** @return Builder<Shop> */
    private function listed(): Builder
    {
        return Shop::query()->where('is_listed', true)->whereNull('suspended_at');
    }

    private function visible(Shop $shop): bool
    {
        return ! $this->entitlements->isLocked($shop) && $this->entitlements->allows($shop, 'directory');
    }

    /** @return array<string, mixed> */
    public function card(Shop $shop, ?array $from = null): array
    {
        $locale = app()->getLocale();
        $hasPoint = $shop->latitude !== null && $shop->longitude !== null;

        return [
            'id' => $shop->id,
            'name' => $shop->name,
            'slug' => $shop->slug,
            'logo_url' => $shop->logo_path && $this->entitlements->allows($shop, 'branding') ? route('shop.logo', $shop) : null,
            'address' => $shop->address,
            'phone' => $shop->phone,
            'district' => $shop->district,
            'district_name' => Areas::districtName($shop->district, $locale),
            'upazila' => $shop->upazila,
            'upazila_slug' => $shop->upazila_slug,
            'is_open' => (bool) $shop->is_open,
            'hours' => $shop->opening_hours['text'] ?? null,
            'featured' => $this->entitlements->allows($shop, 'featured'),
            'services' => array_values(array_filter([
                $shop->setting('accept_photos') ? 'photo' : null,
                $shop->setting('accept_documents') ? 'document' : null,
                $this->entitlements->allows($shop, 'nid_tool') ? 'nid' : null,
            ])),
            'photo_from' => ($p = $this->photoFrom($shop)) !== null ? Money::format($p, $locale, false) : null,
            'latitude' => $shop->latitude,
            'longitude' => $shop->longitude,
            'distance_km' => $from && $hasPoint ? round(Areas::distanceKm($from[0], $from[1], $shop->latitude, $shop->longitude), 1) : null,
            'upload_url' => $shop->uploadUrl(),
            'page_url' => route('directory.shop', $shop->slug),
            'updated_on' => $shop->updated_at?->toDateString(),
            'maps_url' => $hasPoint
                ? 'https://www.google.com/maps/dir/?api=1&destination='.$shop->latitude.','.$shop->longitude
                : ($shop->address ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($shop->address.' '.Areas::districtName($shop->district, 'en')) : null),
        ];
    }

    /** Lowest photo print price: preset override or the photo price rule (paisa). */
    private function photoFrom(Shop $shop): ?int
    {
        $override = $shop->photoPresets()->whereNotNull('shop_photo_preset.price_override')->min('shop_photo_preset.price_override');
        $rule = PriceRule::withoutGlobalScopes()->where('shop_id', $shop->id)->whereIn('service', ['photo', 'passport_sheet'])->min('unit_price');
        $prices = array_filter([$override, $rule], fn ($v) => $v !== null);

        return $prices ? (int) min($prices) : null;
    }
}
