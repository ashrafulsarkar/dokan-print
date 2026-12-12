<?php

namespace App\Services\Channels\Sms;

/** A Bangladeshi SMS provider. BulkSMSBD now; another one implements this. */
interface SmsGateway
{
    public function configured(): bool;

    /**
     * @param  string  $to  8801XXXXXXXXX
     * @return string|null null when sent, else the provider's error
     */
    public function send(string $to, string $text): ?string;
}
