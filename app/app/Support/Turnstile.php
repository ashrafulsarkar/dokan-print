<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/** Invisible Cloudflare Turnstile check on the customer order form (§15). */
class Turnstile
{
    public function enabled(): bool
    {
        return (bool) config('dokanprint.turnstile.secret');
    }

    public function verify(?string $token, ?string $ip): bool
    {
        if (! $this->enabled()) {
            return true;
        }

        if (! $token) {
            return false;
        }

        try {
            return (bool) Http::asForm()->timeout(5)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret' => config('dokanprint.turnstile.secret'),
                    'response' => $token,
                    'remoteip' => $ip,
                ])->json('success', false);
        } catch (\Throwable) {
            // Never block an order because Cloudflare is unreachable.
            return true;
        }
    }
}
