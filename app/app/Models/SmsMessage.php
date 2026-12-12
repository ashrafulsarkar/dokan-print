<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table('sms_messages')]
#[Fillable(['shop_id', 'order_id', 'to', 'body', 'status', 'error'])]
class SmsMessage extends Model
{
    use BelongsToShop;
}
