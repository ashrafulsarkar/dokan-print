<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Tells the Cloudflare Worker (/push) which shops changed, so their agents and dashboards
 * read the signal file at once instead of every 3 seconds. Only the file's random name is
 * sent. A lost message costs nothing but time: everyone still reads the file now and then.
 */
class PushService
{
    /** @var array<string, true> */
    private static array $waiting = [];

    public function enabled(): bool
    {
        return $this->base() !== '' && $this->secret() !== '';
    }

    public function socketUrl(string $token): ?string
    {
        if (! $this->enabled()) {
            return null;
        }

        $key = hash_hmac('sha256', "ws:{$token}", $this->secret());

        return preg_replace('/^http/', 'ws', $this->base())."/ws/{$token}?k={$key}";
    }

    /** Sent once per request, after the response, so an order never waits for it. */
    public function wake(string $token): void
    {
        if (! $this->enabled()) {
            return;
        }

        self::$waiting[$token] = true;
        defer(fn () => $this->flush(), 'dokanprint-push', always: true);
    }

    public function flush(): void
    {
        $tokens = array_keys(self::$waiting);
        self::$waiting = [];

        foreach (array_chunk($tokens, 100) as $chunk) {
            try {
                Http::connectTimeout(2)->timeout(4)
                    ->withToken($this->secret())
                    ->post($this->base().'/bump', ['tokens' => array_map(strval(...), $chunk)])
                    ->throw();
            } catch (Throwable $e) {
                Log::warning('push: '.$e->getMessage());
            }
        }
    }

    private function base(): string
    {
        return rtrim((string) config('dokanprint.push.url'), '/');
    }

    private function secret(): string
    {
        return (string) config('dokanprint.push.secret');
    }
}
