<?php

namespace App\Http\Requests\Admin;

use App\Services\Billing\Entitlements;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Plan form (§11.2). Prices arrive in taka and are stored in paisa. */
class PlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_super_admin;
    }

    public function rules(): array
    {
        $plan = $this->route('plan');
        $rules = [
            'slug' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/', Rule::unique('plans', 'slug')->ignore($plan?->id)],
            'name.bn' => ['required', 'string', 'max:60'],
            'name.en' => ['required', 'string', 'max:60'],
            'description.bn' => ['nullable', 'string', 'max:500'],
            'description.en' => ['nullable', 'string', 'max:500'],
            'monthly_price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'yearly_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'yearly_price_override' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'six_month_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'six_month_price_override' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            'is_popular' => ['boolean'],
            'is_visible' => ['boolean'],
            'is_active' => ['boolean'],
            'features' => ['array'],
            'features.reports' => ['nullable', Rule::in(['basic', 'full'])],
        ];

        foreach (Entitlements::FEATURES as $f) {
            $rules["features.{$f}"] = ['boolean'];
        }

        foreach (Entitlements::LIMITS as $l) {
            $rules["features.{$l}"] = ['required', 'integer', 'min:-1', 'max:1000000'];
        }

        return $rules;
    }

    /** @return array<string, mixed> plan attributes in paisa + features */
    public function planData(): array
    {
        $data = $this->validated();

        return [
            ...$data,
            'monthly_price' => Money::toPaisa($data['monthly_price']),
            'yearly_price_override' => isset($data['yearly_price_override']) ? Money::toPaisa($data['yearly_price_override']) : null,
            'yearly_discount_percent' => $data['yearly_discount_percent'] ?? null,
            'six_month_price_override' => isset($data['six_month_price_override']) ? Money::toPaisa($data['six_month_price_override']) : null,
            'six_month_discount_percent' => $data['six_month_discount_percent'] ?? null,
            'description' => array_filter($data['description'] ?? []) ?: null,
        ];
    }
}
