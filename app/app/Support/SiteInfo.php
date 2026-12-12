<?php

namespace App\Support;

use App\Models\Setting;

/** Facts the public pages show: contact details from the admin settings and a few live numbers. */
final class SiteInfo
{
    /** Only the contact details the admin filled in, each with its link. */
    public static function contact(): array
    {
        $phone = Setting::get('contact_phone');
        $whatsapp = Setting::get('contact_whatsapp');
        $email = Setting::get('contact_email');
        $facebook = Setting::get('contact_facebook');

        return array_filter([
            'phone' => $phone ? ['text' => self::digits($phone), 'href' => 'tel:+88'.$phone] : null,
            'whatsapp' => $whatsapp ? ['text' => self::digits($whatsapp), 'href' => 'https://wa.me/88'.$whatsapp] : null,
            'email' => $email ? ['text' => $email, 'href' => 'mailto:'.$email] : null,
            'facebook' => $facebook ? ['text' => preg_replace('#^https://(www\.)?#', '', rtrim($facebook, '/')), 'href' => $facebook] : null,
            'address' => Setting::get('contact_address') ? ['text' => Setting::get('contact_address'), 'href' => null] : null,
            'hours' => Setting::get('contact_hours') ? ['text' => Setting::get('contact_hours'), 'href' => null] : null,
        ]);
    }

    public static function legalName(): string
    {
        return Setting::get('legal_name') ?: config('app.name');
    }

    public static function retentionHours(): int
    {
        return (int) Setting::get('file_retention_hours');
    }

    public static function trialDays(): int
    {
        return (int) Setting::get('trial_days');
    }

    /** Bangla digits on the Bangla pages. */
    public static function digits(int|string $value): string
    {
        return app()->getLocale() === 'bn' ? Money::bnDigits((string) $value) : (string) $value;
    }
}
