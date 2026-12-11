<?php

namespace App\Http\Requests\Dashboard;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('item'));
    }

    public function rules(): array
    {
        return [
            'copies' => ['required', 'integer', 'min:1', 'max:500'],
            'color' => ['required', 'boolean'],
            'paper' => ['required', 'in:A4,Legal,Letter'],
            'duplex' => ['required', 'boolean'],
            'page_range' => ['nullable', 'string', 'max:100', 'regex:/^[\d\s,\-]*$/'],
            'orientation' => ['required', 'in:auto,portrait,landscape'],
        ];
    }
}
