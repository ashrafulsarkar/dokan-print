<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One message in a support ticket; reached only through its ticket, which belongs to a shop. */
#[Fillable(['support_ticket_id', 'user_id', 'from_admin', 'body', 'image_path'])]
class SupportMessage extends Model
{
    protected function casts(): array
    {
        return ['from_admin' => 'boolean'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
