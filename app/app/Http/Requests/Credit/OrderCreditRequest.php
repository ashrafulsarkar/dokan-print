<?php

namespace App\Http\Requests\Credit;

use App\Support\CurrentShop;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** "বাকিতে" on an order: pick an existing customer, or add one on the spot (§8.10). */
class OrderCreditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('order'));
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('phone')) {
            $this->merge(['phone' => Phone::normalize((string) $this->input('phone'))]);
        }
    }

    public function rules(): array
    {
        $shopId = app(CurrentShop::class)->id();

        return [
            'credit_customer_id' => ['nullable', 'integer', Rule::exists('credit_customers', 'id')->where('shop_id', $shopId)],
            'name' => ['required_without:credit_customer_id', 'nullable', 'string', 'max:100'],
            'phone' => ['required_without:credit_customer_id', 'nullable', 'string', 'regex:/^01[3-9]\d{8}$/'],
            'organization' => ['nullable', 'string', 'max:150'],
        ];
    }
}
