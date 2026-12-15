<?php

namespace App\Http\Requests;

use App\Services\Cards\CardCopyPdf;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A card copy made outside an order: the straightened sides plus the order details. */
class CardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('phone')) {
            $this->merge(['phone' => Phone::normalize((string) $this->input('phone'))]);
        }
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(CardCopyPdf::KINDS)],
            'front' => ['required', 'file', 'max:4096'],
            'back' => ['nullable', 'file', 'max:4096'],
            'copies' => ['nullable', 'integer', 'min:1', 'max:50'],
            'color' => ['nullable', 'boolean'],
            'name' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'regex:/^01[3-9]\d{8}$/'],
            'note' => ['nullable', 'string', 'max:500'],
            'counter_id' => ['nullable', 'integer'],
            'print_now' => ['nullable', 'boolean'],
            'turnstile_token' => ['nullable', 'string', 'max:4096'],
        ];
    }

    public function attributes(): array
    {
        return ['phone' => __('upload.phone')];
    }
}
