<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Text and an optional screenshot; used by both sides of a ticket. */
class SupportMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The routes decide who gets here.
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ];
    }
}
