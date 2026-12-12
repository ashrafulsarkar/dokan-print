<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A paired print agent (§8.6).
 *
 * @property int $id
 * @property int $shop_id
 * @property string $name
 * @property array<int, string>|null $accepts
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $revoked_at
 */
#[Fillable([
    'shop_id', 'name', 'token_hash', 'pairing_code_hash', 'pairing_expires_at', 'agent_version', 'os',
    'printers', 'paused', 'last_seen_at', 'document_printer', 'photo_printer', 'color_printer', 'accepts',
    'offline_notified_at', 'revoked_at', 'counter_id',
])]
#[Hidden(['token_hash', 'pairing_code_hash'])]
class Device extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return [
            'printers' => 'array',
            'accepts' => 'array',
            'paused' => 'boolean',
            'pairing_expires_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'offline_notified_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function isPaired(): bool
    {
        return $this->token_hash !== null;
    }

    public function isOnline(): bool
    {
        return $this->revoked_at === null
            && $this->last_seen_at !== null
            && $this->last_seen_at->gt(now()->subSeconds(config('dokanprint.device_online_seconds')));
    }

    /** Whether this device takes the given kind of work (document|photo). */
    public function accepts(string $kind): bool
    {
        return $this->accepts === null || $this->accepts === [] || in_array($kind, $this->accepts, true);
    }
}
