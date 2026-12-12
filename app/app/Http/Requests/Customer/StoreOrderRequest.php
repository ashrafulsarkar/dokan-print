<?php

namespace App\Http\Requests\Customer;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;

/** Everything except the files is optional (§5.1). */
class StoreOrderRequest extends FormRequest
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
        $shop = $this->route('shop');
        $phoneRequired = $shop && ($shop->setting('phone_required') || $this->boolean('keep_photos') || $this->boolean('sms'));

        return [
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.upload_id' => ['required', 'string', 'size:26', 'distinct'],
            'items.*.preset_id' => ['nullable', 'integer'],
            'items.*.copies' => ['nullable', 'integer', 'min:1', 'max:100'],
            'items.*.color' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
            'name' => ['nullable', 'string', 'max:100'],
            'phone' => [$phoneRequired ? 'required' : 'nullable', 'string', 'regex:/^01[3-9]\d{8}$/'],
            'keep_photos' => ['nullable', 'boolean'],
            'sms' => ['nullable', 'boolean'],
            'counter_id' => ['nullable', 'integer'],
            'turnstile_token' => ['nullable', 'string', 'max:4096'],
        ];
    }

    public function attributes(): array
    {
        return ['phone' => __('upload.phone')];
    }
}
