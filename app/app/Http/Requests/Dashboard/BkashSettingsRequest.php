<?php

namespace App\Http\Requests\Dashboard;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The shop's bKash number and/or merchant (Tokenized Checkout) credentials. */
class BkashSettingsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['number' => Phone::normalize($this->input('number'))]);
    }

    public function rules(): array
    {
        return [
            'number' => ['nullable', 'regex:/^01[3-9]\d{8}$/'],
            'number_type' => ['required', Rule::in(['personal', 'agent', 'merchant'])],
            // Blank secret fields keep what is saved; "clear_checkout" removes them.
            'app_key' => ['nullable', 'string', 'max:255'],
            'app_secret' => ['nullable', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'sandbox' => ['boolean'],
            'clear_checkout' => ['boolean'],
        ];
    }
}
