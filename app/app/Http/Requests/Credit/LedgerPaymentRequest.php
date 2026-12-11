<?php

namespace App\Http\Requests\Credit;

use Illuminate\Foundation\Http\FormRequest;

/** টাকা জমা (§8.10): amount, method, date, note. */
class LedgerPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('customer'));
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'max:10000000'],
            'method' => ['required', 'in:cash,bkash,nagad'],
            'date' => ['nullable', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
