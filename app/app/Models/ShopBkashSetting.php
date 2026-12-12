<?php

namespace App\Models;

use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string|null $number
 * @property string $number_type
 * @property string|null $app_key
 * @property string|null $app_secret
 * @property string|null $username
 * @property string|null $password
 * @property bool $sandbox
 */
#[Table('shop_bkash_settings')]
#[Fillable(['shop_id', 'number', 'number_type', 'app_key', 'app_secret', 'username', 'password', 'sandbox'])]
#[Hidden(['app_key', 'app_secret', 'username', 'password'])]
class ShopBkashSetting extends Model
{
    use BelongsToShop;

    protected function casts(): array
    {
        return [
            'app_key' => 'encrypted',
            'app_secret' => 'encrypted',
            'username' => 'encrypted',
            'password' => 'encrypted',
            'sandbox' => 'boolean',
        ];
    }

    public function hasCheckout(): bool
    {
        return filled($this->app_key) && filled($this->app_secret) && filled($this->username) && filled($this->password);
    }

    public function hasNumber(): bool
    {
        return filled($this->number);
    }
}
