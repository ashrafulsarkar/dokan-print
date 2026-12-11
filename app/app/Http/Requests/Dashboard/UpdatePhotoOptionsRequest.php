<?php

namespace App\Http\Requests\Dashboard;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePhotoOptionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('item'));
    }

    public function rules(): array
    {
        return [
            'preset_id' => ['required', 'integer', 'exists:photo_presets,id'],
            'copies' => ['required', 'integer', 'min:1', 'max:100'],
            'paper' => ['required', 'in:4R,A4'],
        ];
    }
}
