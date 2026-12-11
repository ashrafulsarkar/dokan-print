<?php

namespace App\Models;

use App\Enums\UploadKind;
use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A chunked upload that has not been attached to an order yet (deleted after 2 hours).
 *
 * @property string $id
 * @property int $shop_id
 * @property UploadKind $kind
 * @property string $original_name
 * @property int $size_bytes
 * @property int $total_chunks
 * @property int $received_chunks
 * @property string|null $mime
 * @property string|null $path
 * @property array<string, mixed>|null $meta
 * @property Carbon|null $completed_at
 * @property int|null $order_item_id
 */
#[Fillable([
    'shop_id', 'kind', 'source', 'original_name', 'size_bytes', 'total_chunks', 'received_chunks', 'mime',
    'path', 'meta', 'ip', 'completed_at', 'order_item_id',
])]
class Upload extends Model
{
    use BelongsToShop, HasUlids;

    protected function casts(): array
    {
        return [
            'kind' => UploadKind::class,
            'meta' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    public function chunkDir(): string
    {
        return "chunks/{$this->id}";
    }

    public function meta(string $key, mixed $default = null): mixed
    {
        return data_get($this->meta, $key, $default);
    }
}
