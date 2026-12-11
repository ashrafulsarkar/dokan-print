<?php

namespace App\Models;

use App\Enums\ItemType;
use App\Enums\Paper;
use App\Enums\ProcessingStatus;
use App\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One file or service in an order (§12 order_items).
 *
 * @property int $id
 * @property int $shop_id
 * @property int $order_id
 * @property ItemType $type
 * @property ProcessingStatus $processing_status
 * @property string|null $mime
 * @property int|null $page_count
 * @property string|null $page_range
 * @property int $copies
 * @property bool $color
 * @property string|null $paper
 * @property bool $duplex
 * @property array<string, mixed>|null $customer_set
 * @property array<string, mixed>|null $photo_params
 * @property array<int, string>|null $warnings
 * @property array<string, mixed>|null $paper_layout
 * @property int|null $photo_preset_id
 * @property int|null $sheet_copies
 * @property string|null $print_path
 * @property string|null $original_path
 * @property string|null $straightened_path
 * @property string|null $mask_path
 * @property string|null $edited_mask_path
 * @property string|null $final_image_path
 * @property string|null $digital_path
 * @property string|null $thumbnail_path
 * @property int $unit_price
 * @property int $line_total
 */
#[Fillable([
    'shop_id', 'order_id', 'type', 'original_name', 'original_path', 'print_path', 'thumbnail_path', 'mime',
    'size_bytes', 'sha256', 'page_count', 'page_range', 'copies', 'color', 'paper', 'duplex', 'orientation',
    'customer_set', 'page_count_unverified', 'photo_preset_id', 'sheet_copies', 'paper_layout', 'photo_params',
    'straightened_path', 'mask_path', 'edited_mask_path', 'final_image_path', 'digital_path', 'warnings',
    'edited_by', 'edited_at', 'shop_service_id', 'unit_price', 'line_total', 'processing_status',
    'processing_error',
])]
class OrderItem extends Model
{
    use BelongsToShop, HasFactory;

    /** Every file column; used by pruning and deletion. */
    public const FILE_COLUMNS = [
        'original_path', 'print_path', 'thumbnail_path', 'straightened_path', 'mask_path',
        'edited_mask_path', 'final_image_path', 'digital_path',
    ];

    protected function casts(): array
    {
        return [
            'type' => ItemType::class,
            'processing_status' => ProcessingStatus::class,
            'color' => 'boolean',
            'duplex' => 'boolean',
            'page_count_unverified' => 'boolean',
            'customer_set' => 'array',
            'photo_params' => 'array',
            'warnings' => 'array',
            'paper_layout' => 'array',
            'edited_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function photoPreset(): BelongsTo
    {
        return $this->belongsTo(PhotoPreset::class);
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }

    public function latestPrintJob(): HasOne
    {
        return $this->hasOne(PrintJob::class)->latestOfMany();
    }

    public function isPhoto(): bool
    {
        return $this->type === ItemType::PhotoSheet;
    }

    public function isWord(): bool
    {
        return in_array($this->mime, [
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ], true);
    }

    public function paperEnum(): ?Paper
    {
        return $this->paper ? Paper::tryFrom($this->paper) : null;
    }

    /** Whether the customer chose this option themselves (vs. a shop default). */
    public function customerChose(string $key): bool
    {
        return array_key_exists($key, $this->customer_set ?? []);
    }
}
