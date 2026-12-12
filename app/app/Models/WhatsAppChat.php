<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $wa_id
 * @property array{uploads?: list<string>, note?: ?string}|null $draft
 */
#[Table('whatsapp_chats')]
#[Fillable(['shop_id', 'wa_id', 'name', 'draft', 'last_order_id', 'last_inbound_at'])]
class WhatsAppChat extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return ['draft' => 'array', 'last_inbound_at' => 'datetime'];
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
