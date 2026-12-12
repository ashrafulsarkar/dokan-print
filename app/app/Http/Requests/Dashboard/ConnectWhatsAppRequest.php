<?php

namespace App\Http\Requests\Dashboard;

use Illuminate\Foundation\Http\FormRequest;

/** What the Embedded Signup popup hands back to the page. */
class ConnectWhatsAppRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:1024'],
            'waba_id' => ['required', 'string', 'regex:/^\d{5,32}$/'],
            'phone_number_id' => ['required', 'string', 'regex:/^\d{5,32}$/'],
            'coexistence' => ['boolean'],
        ];
    }
}
