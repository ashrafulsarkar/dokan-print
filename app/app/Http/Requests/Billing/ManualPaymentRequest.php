<?php

namespace App\Http\Requests\Billing;

use App\Support\Phone;
use Illuminate\Validation\Rule;

/** Manual bKash/Nagad payment: which wallet, the TrxID and the sending number (§10.4). */
class ManualPaymentRequest extends CheckoutRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'sender_number' => Phone::normalize($this->input('sender_number')),
            'transaction_id' => mb_strtoupper(trim((string) $this->input('transaction_id'))),
        ]);
    }

    public function rules(): array
    {
        return parent::rules() + [
            'gateway' => ['required', Rule::in(['manual_bkash', 'manual_nagad'])],
            'transaction_id' => ['required', 'string', 'regex:/^[A-Z0-9]{6,20}$/'],
            'sender_number' => ['required', 'regex:/^01[3-9]\d{8}$/'],
        ];
    }
}
