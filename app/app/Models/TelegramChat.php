<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's chat with the platform Telegram bot. Not shop-scoped: one chat can send to
 * different shops over time (the last /start decides).
 *
 * @property int $chat_id
 * @property array{uploads?: list<string>, note?: ?string, media_group?: ?string}|null $draft
 */
#[Fillable(['chat_id', 'shop_id', 'name', 'locale', 'draft', 'last_order_id'])]
class TelegramChat extends Model
{
    protected function casts(): array
    {
        return ['draft' => 'array'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function lastOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'last_order_id')->withoutGlobalScopes();
    }

    /** @return list<string> */
    public function draftUploads(): array
    {
        return $this->draft['uploads'] ?? [];
    }
}
