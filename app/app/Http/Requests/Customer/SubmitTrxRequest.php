<?php

namespace App\Http\Requests\Customer;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;

/** "আমি পাঠিয়েছি": the bKash TrxID and the number it was sent from. */
class SubmitTrxRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'sender_number' => Phone::normalize($this->input('sender_number')),
            'trx_id' => mb_strtoupper(preg_replace('/\s+/', '', (string) $this->input('trx_id'))),
        ]);
    }

    public function rules(): array
    {
        return [
            'trx_id' => ['required', 'string', 'regex:/^[A-Z0-9]{8,12}$/'],
            'sender_number' => ['required', 'regex:/^01[3-9]\d{8}$/'],
        ];
    }

    public function attributes(): array
    {
        return ['trx_id' => 'TrxID', 'sender_number' => __('ui.pay.sender')];
    }
}
