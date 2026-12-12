<?php

namespace App\Console\Commands;

use App\Services\Channels\Telegram\TelegramClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Run once after setting TELEGRAM_* in .env: tells Telegram where to send updates. */
#[Signature('telegram:webhook')]
#[Description('Point the DokanPrint Telegram bot at this server')]
class TelegramWebhookCommand extends Command
{
    public function handle(TelegramClient $client): int
    {
        $secret = (string) config('services.telegram.webhook_secret');

        if (! $client->enabled() || strlen($secret) < 16) {
            $this->error('Set TELEGRAM_BOT_TOKEN, TELEGRAM_BOT_USERNAME and TELEGRAM_WEBHOOK_SECRET (16+ characters) first.');

            return self::FAILURE;
        }

        $url = route('channels.telegram.webhook');

        if (! str_starts_with($url, 'https://')) {
            $this->error("Telegram needs an https URL; APP_URL gives {$url}");

            return self::FAILURE;
        }

        $client->setWebhook($url, $secret);
        $this->info("Webhook set: {$url}");

        return self::SUCCESS;
    }
}
