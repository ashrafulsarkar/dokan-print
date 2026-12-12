<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Global key/value settings (§12 `settings`). Values are JSON.
 */
#[Table(key: 'key', keyType: 'string', incrementing: false, timestamps: false)]
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    public const DEFAULTS = [
        'default_yearly_discount_percent' => 20,
        'default_six_month_discount_percent' => 10,
        'price_rounding' => 'nearest_10',
        'grace_days' => 3,
        'trial_days' => 14,
        'file_retention_hours' => 24,
        'latest_agent_version' => '1.0.0',
        'currency' => 'BDT',
        'announcement' => null,
        // Where shops send manual payments (§10.4), shown on the billing page.
        'manual_bkash_number' => null,
        'manual_nagad_number' => null,
        // Referral rewards (§10.5).
        'referral_enabled' => true,
        'referral_reward_days_referrer' => 30,
        'referral_reward_days_referred' => 30,
        'referral_max_per_shop' => 12,
        'last_cron_at' => null,
        // Contact details on the public pages (about, contact, footer, legal pages).
        'contact_phone' => null,
        'contact_whatsapp' => null,
        'contact_email' => null,
        'contact_facebook' => null,
        'contact_address' => null,
        'contact_hours' => null,
        'legal_name' => null,
    ];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::remember('settings.all', 300, fn () => static::query()->pluck('value', 'key')->all());

        return $all[$key] ?? $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('settings.all');
    }
}
