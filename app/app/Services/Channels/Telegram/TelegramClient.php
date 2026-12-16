<?php

namespace App\Services\Channels\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** Thin wrapper over the Telegram Bot API for the one platform bot (§17 ফেজ ৪). */
class TelegramClient
{
    /** Bots may only download files up to 20 MB. */
    public const MAX_DOWNLOAD_BYTES = 20 * 1024 * 1024;

    public function enabled(): bool
    {
        return filled(config('services.telegram.bot_token')) && filled(config('services.telegram.bot_username'));
    }

    /** t.me link that opens the bot already pointed at a shop. */
    public function shopLink(string $slug): ?string
    {
        return $this->enabled() ? 'https://t.me/'.config('services.telegram.bot_username').'?start='.$slug : null;
    }

    /** @param  array<int, array<int, array{text: string, callback_data?: string, url?: string}>>|null  $buttons */
    public function sendMessage(int $chatId, string $text, ?array $buttons = null): void
    {
        $payload = ['chat_id' => $chatId, 'text' => $text, 'disable_web_page_preview' => true];

        if ($buttons) {
            $payload['reply_markup'] = ['inline_keyboard' => $buttons];
        }

        $this->call('sendMessage', $payload, quiet: true);
    }

    public function answerCallback(string $id, ?string $text = null): void
    {
        $this->call('answerCallbackQuery', array_filter(['callback_query_id' => $id, 'text' => $text]), quiet: true);
    }

    /** Download a file the customer sent; returns its bytes. */
    public function download(string $fileId): string
    {
        $file = $this->call('getFile', ['file_id' => $fileId]);
        $path = $file['file_path'] ?? throw new RuntimeException('Telegram getFile returned no path');

        $response = $this->guard('file download', fn () => Http::timeout(60)
            ->get('https://api.telegram.org/file/bot'.config('services.telegram.bot_token').'/'.$path));

        if (! $response->successful()) {
            throw new RuntimeException('Telegram file download failed: HTTP '.$response->status());
        }

        return $response->body();
    }

    /** Point Telegram at our webhook (run once from `php artisan telegram:webhook`). */
    public function setWebhook(string $url, string $secret): array
    {
        return $this->call('setWebhook', [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => ['message', 'callback_query'],
            'drop_pending_updates' => true,
        ]);
    }

    private function call(string $method, array $payload, bool $quiet = false): array
    {
        $response = $this->guard($method, fn () => $this->http()->post($method, $payload));

        if (! $response->successful() || ! $response->json('ok')) {
            if ($quiet) {
                Log::warning("telegram {$method} failed", ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 300)]);

                return [];
            }

            throw new RuntimeException("Telegram {$method} failed: ".$response->json('description', 'HTTP '.$response->status()));
        }

        return (array) $response->json('result', []);
    }

    /**
     * The bot token is part of every Telegram URL and a connection error names the URL, so
     * it is replaced (without keeping it as "previous") before it can reach a log.
     *
     * @param  callable(): Response  $request
     */
    private function guard(string $what, callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException) {
            $failure = new RuntimeException("Telegram {$what} failed: no connection");
        }

        throw $failure;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl('https://api.telegram.org/bot'.config('services.telegram.bot_token').'/')
            ->acceptJson()->asJson()->timeout(15);
    }
}
