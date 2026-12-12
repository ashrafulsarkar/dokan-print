<?php

namespace App\Http\Requests\Billing;

use App\Enums\BillingCycle;
use App\Models\Plan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Plan + cycle + optional coupon, for a quote or a payment (§10.4). */
class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'cycle' => ['required', Rule::enum(BillingCycle::class)],
            'coupon' => ['nullable', 'string', 'max:40'],
        ];
    }

    public function plan(): Plan
    {
        return Plan::query()->with('features')->findOrFail($this->integer('plan_id'));
    }

    public function cycle(): BillingCycle
    {
        return BillingCycle::from((string) $this->input('cycle'));
    }
}
