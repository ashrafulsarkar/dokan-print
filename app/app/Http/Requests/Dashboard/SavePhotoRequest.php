<?php

namespace App\Http\Requests\Dashboard;

use Illuminate\Foundation\Http\FormRequest;

/** Editor save / dashboard auto-result (§6.3, §13.2). */
class SavePhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('item'));
    }

    public function rules(): array
    {
        return [
            'failed' => ['nullable', 'boolean'],
            'final' => ['required_unless:failed,1', 'nullable', 'file', 'max:6144'],
            'mask' => ['nullable', 'file', 'max:6144'],
            'straightened' => ['nullable', 'file', 'max:12288'],
            'photo_params' => ['required_unless:failed,1', 'nullable', 'string', 'max:20000'],
            'warnings' => ['nullable', 'string', 'max:2000'],
            'print' => ['nullable', 'boolean'],
        ];
    }
}
