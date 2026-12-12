<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $waba_id
 * @property string $phone_number_id
 * @property string $access_token
 */
#[Table('whatsapp_accounts')]
#[Fillable(['shop_id', 'waba_id', 'phone_number_id', 'display_phone', 'verified_name', 'access_token', 'coexistence'])]
#[Hidden(['access_token'])]
class WhatsAppAccount extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'coexistence' => 'boolean'];
    }
}
