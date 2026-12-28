<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Shop;
use App\Services\Sync\SyncSequence;

/**
 * Realtime via static "signal files" (§3.1-4).
 *
 * Each shop and order has public/sig/{token}.json holding only {"v": N}. Clients poll the
 * static file every 3 seconds and call the real API only when N changes. The token is an
 * HMAC so it cannot be guessed, and the file never contains personal data.
 */
class SignalService
{
    public function __construct(private PushService $push) {}

    public function tokenFor(Shop|Order $subject): string
    {
        $prefix = $subject instanceof Shop ? 'shop' : 'order';

        return substr(hash_hmac('sha256', "{$prefix}:{$subject->getKey()}", (string) config('app.key')), 0, 32);
    }

    public function url(Shop|Order $subject): string
    {
        return rtrim((string) config('dokanprint.signal_url'), '/').'/'.$this->tokenFor($subject).'.json';
    }

    /** WebSocket that says when the shop's file changed; null when push is not set up. */
    public function pushUrl(Shop $shop): ?string
    {
        return $this->push->socketUrl($this->tokenFor($shop));
    }

    public function absoluteUrl(Shop|Order $subject): string
    {
        $url = $this->url($subject);

        return str_starts_with($url, 'http') ? $url : url($url);
    }

    public function path(Shop|Order $subject): string
    {
        return rtrim((string) config('dokanprint.signal_dir'), '/').'/'.$this->tokenFor($subject).'.json';
    }

    public function current(Shop|Order $subject): int
    {
        $path = $this->path($subject);

        if (! is_file($path)) {
            return 0;
        }

        $data = json_decode((string) @file_get_contents($path), true);

        return (int) ($data['v'] ?? 0);
    }

    /**
     * Increase the number by one and atomically rewrite the file (temp file → rename).
     */
    public function bump(Shop|Order $subject): int
    {
        $dir = (string) config('dokanprint.signal_dir');

        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $path = $this->path($subject);
        $lock = fopen($path.'.lock', 'c');

        try {
            if ($lock) {
                flock($lock, LOCK_EX);
            }

            $value = $this->current($subject) + 1;
            $tmp = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
            file_put_contents($tmp, json_encode(['v' => $value]));
            @chmod($tmp, 0644);
            rename($tmp, $path);

            // Order pages are short visits and keep polling; agents and boards stay open.
            if ($subject instanceof Shop) {
                $this->push->wake($this->tokenFor($subject));
            }

            return $value;
        } finally {
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /** Bump both the order and its shop — the usual case when an order changes. */
    /** Every change to an order comes through here: live update and local-first sync number. */
    public function bumpOrder(Order $order): void
    {
        app(SyncSequence::class)->stamp($order);
        $this->bump($order);
        $this->bump($order->shop);
    }

    public function forget(Shop|Order $subject): void
    {
        @unlink($this->path($subject));
        @unlink($this->path($subject).'.lock');
    }
}
