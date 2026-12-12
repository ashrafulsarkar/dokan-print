<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $slug
 * @property array{bn?: string, en?: string} $name
 * @property int $monthly_price
 * @property float|null $yearly_discount_percent
 * @property int|null $yearly_price_override
 * @property float|null $six_month_discount_percent
 * @property int|null $six_month_price_override
 * @property int $trial_days
 */
#[Fillable([
    'slug', 'name', 'description', 'monthly_price', 'yearly_discount_percent', 'yearly_price_override',
    'six_month_discount_percent', 'six_month_price_override',
    'trial_days', 'sort_order', 'is_popular', 'is_visible', 'is_active',
])]
class Plan extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'yearly_discount_percent' => 'float',
            'six_month_discount_percent' => 'float',
            'is_popular' => 'boolean',
            'is_visible' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function features(): HasMany
    {
        return $this->hasMany(PlanFeature::class);
    }

    public function allows(string $key): bool
    {
        return filter_var($this->featureValue($key), FILTER_VALIDATE_BOOL);
    }

    /** Numeric limit; -1 = unlimited, null = not defined. */
    public function limit(string $key): ?int
    {
        $value = $this->featureValue($key);

        return $value === null ? null : (int) $value;
    }

    private function featureValue(string $key): ?string
    {
        return $this->features->firstWhere('key', $key)?->value;
    }
}
