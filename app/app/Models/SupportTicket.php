<?php

namespace App\Models;

use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A problem a shop reported to the super admin.
 *
 * @property int $id
 * @property int $shop_id
 * @property string $subject
 * @property TicketStatus $status
 * @property TicketCategory $category
 * @property bool $shop_unread
 * @property Carbon $last_message_at
 */
#[Fillable(['shop_id', 'user_id', 'category', 'subject', 'status', 'page', 'browser', 'shop_unread', 'last_message_at', 'closed_at'])]
class SupportTicket extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return [
            'category' => TicketCategory::class,
            'status' => TicketStatus::class,
            'shop_unread' => 'boolean',
            'last_message_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class);
    }
}
