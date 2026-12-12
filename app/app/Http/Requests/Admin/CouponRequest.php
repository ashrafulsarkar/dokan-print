<?php

namespace App\Http\Requests\Admin;

use App\Enums\BillingCycle;
use App\Enums\CouponType;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Coupon form (§11.3): % off or fixed taka off, for some plans/cycles, limited uses. */
class CouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_super_admin;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => mb_strtoupper(trim((string) $this->input('code')))]);
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('coupons', 'code')->ignore($this->route('coupon')?->id)],
            'type' => ['required', Rule::enum(CouponType::class)],
            'value' => ['required', 'numeric', 'min:1', $this->input('type') === 'percent' ? 'max:100' : 'max:1000000'],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', 'exists:plans,id'],
            'billing_cycles' => ['nullable', 'array'],
            'billing_cycles.*' => [Rule::enum(BillingCycle::class)],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'first_payment_only' => ['boolean'],
            'is_active' => ['boolean'],
            'expires_at' => ['nullable', 'date'],
        ];
    }

    /** @return array<string, mixed> */
    public function couponData(): array
    {
        $data = $this->validated();
        $data['value'] = $data['type'] === 'percent' ? (int) $data['value'] : Money::toPaisa($data['value']);
        $data['plan_ids'] = ($data['plan_ids'] ?? []) ?: null;
        $data['billing_cycles'] = ($data['billing_cycles'] ?? []) ?: null;

        return $data;
    }
}
