<?php

namespace App\Http\Requests\Admin;

use App\Enums\PriceRounding;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Global settings (§11.2 and §11.6). */
class SettingsRequest extends FormRequest
{
    public const KEYS = [
        'default_yearly_discount_percent', 'default_six_month_discount_percent', 'price_rounding', 'grace_days', 'trial_days', 'currency',
        'file_retention_hours', 'announcement', 'latest_agent_version', 'manual_bkash_number', 'manual_nagad_number',
        'referral_enabled', 'referral_reward_days_referrer', 'referral_reward_days_referred', 'referral_max_per_shop',
        'contact_phone', 'contact_whatsapp', 'contact_email', 'contact_facebook', 'contact_address', 'contact_hours', 'legal_name',
    ];

    public function authorize(): bool
    {
        return (bool) $this->user()?->is_super_admin;
    }

    public function rules(): array
    {
        return [
            'default_yearly_discount_percent' => ['required', 'numeric', 'min:0', 'max:90'],
            'default_six_month_discount_percent' => ['required', 'numeric', 'min:0', 'max:90'],
            'price_rounding' => ['required', Rule::enum(PriceRounding::class)],
            'grace_days' => ['required', 'integer', 'min:0', 'max:30'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            'currency' => ['required', Rule::in(['BDT'])],
            'file_retention_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'announcement' => ['nullable', 'string', 'max:300'],
            'latest_agent_version' => ['required', 'string', 'max:20', 'regex:/^\d+\.\d+\.\d+$/'],
            'manual_bkash_number' => ['nullable', 'regex:/^01[3-9]\d{8}$/'],
            'manual_nagad_number' => ['nullable', 'regex:/^01[3-9]\d{8}$/'],
            'referral_enabled' => ['boolean'],
            'referral_reward_days_referrer' => ['required', 'integer', 'min:0', 'max:365'],
            'referral_reward_days_referred' => ['required', 'integer', 'min:0', 'max:365'],
            'referral_max_per_shop' => ['required', 'integer', 'min:0', 'max:1000'],
            'contact_phone' => ['nullable', 'regex:/^01[3-9]\d{8}$/'],
            'contact_whatsapp' => ['nullable', 'regex:/^01[3-9]\d{8}$/'],
            'contact_email' => ['nullable', 'email', 'max:120'],
            'contact_facebook' => ['nullable', 'url:https', 'max:200'],
            'contact_address' => ['nullable', 'string', 'max:300'],
            'contact_hours' => ['nullable', 'string', 'max:100'],
            'legal_name' => ['nullable', 'string', 'max:120'],
        ];
    }
}
