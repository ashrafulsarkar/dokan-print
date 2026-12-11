<?php

namespace App\Http\Requests\Credit;

use App\Support\CurrentShop;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create / edit a credit customer (§8.10). Phone is the lookup key, unique per shop. */
class CreditCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('work', app(CurrentShop::class)->get());
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('phone')) {
            $this->merge(['phone' => Phone::normalize((string) $this->input('phone'))]);
        }
    }

    public function rules(): array
    {
        $shopId = app(CurrentShop::class)->id();
        $customer = $this->route('customer');

        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => [
                'required', 'string', 'regex:/^01[3-9]\d{8}$/',
                Rule::unique('credit_customers', 'phone')->where('shop_id', $shopId)->ignore($customer?->id),
            ],
            'organization' => ['nullable', 'string', 'max:150'],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
