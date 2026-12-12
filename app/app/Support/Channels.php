<?php

namespace App\Support;

use App\Services\Channels\Sms\SmsGateway;
use App\Services\Channels\Telegram\TelegramClient;
use App\Services\Channels\WhatsApp\WhatsAppClient;

/**
 * Which customer channels are switched on (their key or token is in .env).
 * Pages mention Telegram, WhatsApp and SMS only while they are on, so the owner
 * can turn them on one at a time later without touching the code.
 */
final class Channels
{
    private const NAMES = ['telegram' => 'Telegram', 'whatsapp' => 'WhatsApp', 'sms' => 'SMS'];

    /** @return array{telegram: bool, whatsapp: bool, sms: bool} */
    public static function enabled(): array
    {
        return [
            'telegram' => app(TelegramClient::class)->enabled(),
            'whatsapp' => app(WhatsAppClient::class)->enabled(),
            'sms' => app(SmsGateway::class)->configured(),
        ];
    }

    /** Names of the switched-on channels among $only (all three by default). */
    public static function names(array $only = ['telegram', 'whatsapp', 'sms']): array
    {
        return array_values(array_map(
            fn ($key) => self::NAMES[$key],
            array_filter($only, fn ($key) => self::enabled()[$key]),
        ));
    }

    /** "Telegram, WhatsApp or SMS" in the page's language; '' when none is on. */
    public static function list(array $names, string $word): string
    {
        if (count($names) < 2) {
            return $names[0] ?? '';
        }
        $last = array_pop($names);

        return implode(', ', $names).__("site.channels.{$word}").$last;
    }
}
