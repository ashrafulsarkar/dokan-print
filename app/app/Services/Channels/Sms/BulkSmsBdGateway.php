<?php

namespace App\Services\Channels\Sms;

use Illuminate\Support\Facades\Http;
use Throwable;

/** BulkSMSBD HTTP API. Response code 202 = accepted. Bangla text is sent as Unicode. */
class BulkSmsBdGateway implements SmsGateway
{
    public function configured(): bool
    {
        return filled(config('services.bulksmsbd.api_key')) && filled(config('services.bulksmsbd.sender_id'));
    }

    public function send(string $to, string $text): ?string
    {
        try {
            $response = Http::asForm()->timeout(20)->post((string) config('services.bulksmsbd.url'), [
                'api_key' => config('services.bulksmsbd.api_key'),
                'senderid' => config('services.bulksmsbd.sender_id'),
                'type' => preg_match('/[^\x00-\x7F]/', $text) ? 'unicode' : 'text',
                'number' => $to,
                'message' => $text,
            ]);
        } catch (Throwable $e) {
            return mb_substr($e->getMessage(), 0, 200);
        }

        if ((int) $response->json('response_code') === 202) {
            return null;
        }

        return mb_substr((string) ($response->json('error_message') ?: 'HTTP '.$response->status()), 0, 200);
    }
}
