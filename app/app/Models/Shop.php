<?php

namespace App\Models;

use App\Enums\ShopRole;
use App\Services\Billing\Entitlements;
use App\Support\Areas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property array<string, mixed>|null $settings
 * @property int|null $default_photo_preset_id
 */
#[Fillable([
    'owner_id', 'name', 'slug', 'logo_path', 'brand_color', 'address', 'phone', 'opening_hours', 'is_open',
    'welcome_message', 'locale', 'district', 'upazila', 'latitude', 'longitude', 'is_listed',
    'referral_code', 'saved_photo_days', 'settings', 'default_photo_preset_id', 'default_photo_copies',
    'default_photo_paper', 'default_photo_background', 'default_doc_copies', 'default_doc_color',
    'default_doc_paper', 'suspended_at', 'billing_flags',
])]
class Shop extends Model
{
    use HasFactory;

    /** Defaults for keys inside the `settings` JSON column (§8.3). */
    public const SETTING_DEFAULTS = [
        'auto_print_documents' => false,
        'auto_print_max_pages' => 10,
        'auto_print_color' => false,
        'auto_print_photos' => false,
        'phone_required' => false,
        'accept_photos' => true,
        'accept_documents' => true,
        'upload_original_photo' => false,
        'photo_pricing_mode' => 'per_sheet', // per_sheet|per_copy
        'min_order_total' => 0,
        'payment_methods' => ['cash'],
        'sms_notify' => true,
        'accept_cv' => true,
        'accept_card' => true,
    ];

    protected static function booted(): void
    {
        static::creating(function (Shop $shop) {
            $shop->referral_code ??= strtoupper(Str::random(8));
        });

        // Printed QR codes carry the shop link: keep the old one working when it changes.
        static::updated(function (Shop $shop) {
            if ($shop->wasChanged('slug') && $old = $shop->getOriginal('slug')) {
                ShopSlugRedirect::query()->updateOrCreate(['old_slug' => $old], ['shop_id' => $shop->id]);
                ShopSlugRedirect::query()->where('old_slug', $shop->slug)->delete();
            }
        });

        // Directory URLs (§5.6): district by slug, upazila slug from the typed name.
        static::saving(function (Shop $shop) {
            if ($shop->isDirty('district')) {
                $shop->district = Areas::normalizeDistrict($shop->district);
            }

            if ($shop->isDirty('upazila') || $shop->upazila_slug === null) {
                $shop->upazila_slug = Areas::upazilaSlug($shop->upazila);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'opening_hours' => 'array',
            'settings' => 'array',
            'is_open' => 'boolean',
            'is_listed' => 'boolean',
            'default_doc_color' => 'boolean',
            'token_counter_date' => 'date',
            'suspended_at' => 'datetime',
            'billing_flags' => 'array',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    public function setting(string $key): mixed
    {
        return $this->settings[$key] ?? self::SETTING_DEFAULTS[$key] ?? null;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot(['role', 'invited_at', 'accepted_at']);
    }

    public function photoPresets(): BelongsToMany
    {
        return $this->belongsToMany(PhotoPreset::class, 'shop_photo_preset')->withPivot('price_override');
    }

    public function defaultPhotoPreset(): BelongsTo
    {
        return $this->belongsTo(PhotoPreset::class, 'default_photo_preset_id');
    }

    public function priceRules(): HasMany
    {
        return $this->hasMany(PriceRule::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class)->withoutGlobalScope('shop');
    }

    /** The newest subscription is the one in force (§10). */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->withoutGlobalScope('shop')->latestOfMany();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->withoutGlobalScope('shop');
    }

    /**
     * The plan whose features and limits apply now (§10.3):
     * `$shop->plan()->allows('nid_tool')`, `$shop->plan()->limit('devices')`.
     */
    public function plan(): Plan
    {
        return app(Entitlements::class)->plan($this);
    }

    public function roleOf(User $user): ?ShopRole
    {
        $role = $this->users()->whereKey($user->id)->first()?->pivot?->role;

        return $role ? ShopRole::from($role) : null;
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** The shop for a link, current or old (old links are kept for printed QR codes). */
    public static function findBySlug(string $slug): ?self
    {
        return static::query()->where('slug', $slug)->first()
            ?? ShopSlugRedirect::query()->where('old_slug', $slug)->first()?->shop;
    }

    /** A link is free only if no shop uses it now or used it before. */
    public static function slugTaken(string $slug, ?int $exceptShopId = null): bool
    {
        return static::query()->where('slug', $slug)->when($exceptShopId, fn ($q) => $q->whereKeyNot($exceptShopId))->exists()
            || ShopSlugRedirect::query()->where('old_slug', $slug)->when($exceptShopId, fn ($q) => $q->where('shop_id', '!=', $exceptShopId))->exists();
    }

    /**
     * `s/{shop:slug}` and friends: an old link answers a GET with a permanent redirect
     * to the same page under the current link, so a QR printed before still works.
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        $shop = parent::resolveRouteBinding($value, $field);

        if ($shop || ($field ?? $this->getRouteKeyName()) !== 'slug') {
            return $shop;
        }

        $current = ShopSlugRedirect::query()->where('old_slug', $value)->first()?->shop;
        $request = request();

        if ($current && $request->isMethod('GET')) {
            $path = preg_replace('#/'.preg_quote((string) $value, '#').'(?=/|$)#', '/'.$current->slug, '/'.ltrim($request->path(), '/'), 1);
            $query = $request->getQueryString();

            throw new HttpResponseException(redirect()->to(url($path).($query ? '?'.$query : ''), 301));
        }

        return null;
    }

    public function uploadUrl(): string
    {
        return route('customer.shop', $this->slug);
    }
}
