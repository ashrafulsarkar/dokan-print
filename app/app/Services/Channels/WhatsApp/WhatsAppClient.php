<?php

namespace App\Services\Channels\WhatsApp;

use App\Models\Order;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppChat;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * WhatsApp Cloud API (Meta Graph API). Each shop sends from its own number with the token
 * it got through Embedded Signup; the platform's app id/secret only exchange the code and
 * check webhook signatures. Everything is off until META_APP_ID, META_APP_SECRET and
 * WHATSAPP_CONFIG_ID are set.
 */
class WhatsAppClient
{
    /** Cloud API media limit for documents. */
    public const MAX_DOWNLOAD_BYTES = 100 * 1024 * 1024;

    public function enabled(): bool
    {
        return filled(config('services.whatsapp.app_id'))
            && filled(config('services.whatsapp.app_secret'))
            && filled(config('services.whatsapp.config_id'));
    }

    /** What the browser needs to start Embedded Signup. */
    public function signupConfig(): ?array
    {
        return $this->enabled() ? [
            'app_id' => (string) config('services.whatsapp.app_id'),
            'config_id' => (string) config('services.whatsapp.config_id'),
            'version' => $this->version(),
        ] : null;
    }

    /** Embedded Signup gives the browser a short code; trade it for the business token. */
    public function exchangeCode(string $code): string
    {
        $response = Http::timeout(15)->get($this->url('oauth/access_token'), [
            'client_id' => config('services.whatsapp.app_id'),
            'client_secret' => config('services.whatsapp.app_secret'),
            'code' => $code,
        ]);

        $token = $response->json('access_token');

        if (! $response->ok() || ! is_string($token) || $token === '') {
            throw new RuntimeException('WhatsApp code exchange failed: '.$response->status());
        }

        return $token;
    }

    /** Ask Meta to send this WABA's webhooks to our app. */
    public function subscribeApp(string $wabaId, string $token): void
    {
        $this->api($token)->post($this->url($wabaId.'/subscribed_apps'))->throw();
    }

    public function unsubscribeApp(WhatsAppAccount $account): void
    {
        $this->api($account->access_token)->delete($this->url($account->waba_id.'/subscribed_apps'));
    }

    /** A brand-new number (not Coexistence) must be registered for Cloud API once. */
    public function register(string $phoneNumberId, string $token, string $pin): void
    {
        $this->api($token)->post($this->url($phoneNumberId.'/register'), [
            'messaging_product' => 'whatsapp',
            'pin' => $pin,
        ])->throw();
    }

    /** @return array{display_phone: ?string, verified_name: ?string} */
    public function phoneInfo(string $phoneNumberId, string $token): array
    {
        $response = $this->api($token)->get($this->url($phoneNumberId), ['fields' => 'display_phone_number,verified_name']);

        return [
            'display_phone' => $response->json('display_phone_number'),
            'verified_name' => $response->json('verified_name'),
        ];
    }

    public function sendText(WhatsAppAccount $account, string $to, string $text): void
    {
        $this->send($account, $to, ['type' => 'text', 'text' => ['body' => $text, 'preview_url' => false]]);
    }

    /** Up to three reply buttons: id => title (20 characters at most). */
    public function sendButtons(WhatsAppAccount $account, string $to, string $text, array $buttons): void
    {
        $this->send($account, $to, [
            'type' => 'interactive',
            'interactive' => [
                'type' => 'button',
                'body' => ['text' => $text],
                'action' => ['buttons' => collect($buttons)->map(fn ($title, $id) => [
                    'type' => 'reply',
                    'reply' => ['id' => (string) $id, 'title' => mb_substr($title, 0, 20)],
                ])->values()->all()],
            ],
        ]);
    }

    /** @param  list<string>  $params  body variables {{1}}, {{2}}… */
    public function sendTemplate(WhatsAppAccount $account, string $to, string $name, string $language, array $params): void
    {
        $this->send($account, $to, [
            'type' => 'template',
            'template' => [
                'name' => $name,
                'language' => ['code' => $language],
                'components' => [[
                    'type' => 'body',
                    'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => $p], $params),
                ]],
            ],
        ]);
    }

    /** @return array{url: string, mime_type: ?string, file_size: int} */
    public function media(WhatsAppAccount $account, string $mediaId): array
    {
        $info = $this->api($account->access_token)->get($this->url($mediaId))->throw();

        return [
            'url' => (string) $info->json('url'),
            'mime_type' => $info->json('mime_type'),
            'file_size' => (int) $info->json('file_size'),
        ];
    }

    public function download(WhatsAppAccount $account, string $url): string
    {
        return $this->api($account->access_token)->timeout(60)->get($url)->throw()->body();
    }

    /**
     * Tell the customer about their order. Inside 24 hours of their last message a plain
     * text is allowed; after that Meta only allows an approved template.
     */
    public function notifyOrder(Order $order, string $text): void
    {
        $account = WhatsAppAccount::withoutGlobalScopes()->where('shop_id', $order->shop_id)->first();

        if (! $account || ! $order->notify_to) {
            return;
        }

        $chat = WhatsAppChat::withoutGlobalScopes()->where('shop_id', $order->shop_id)->where('wa_id', $order->notify_to)->first();

        if ($chat?->last_inbound_at && $chat->last_inbound_at->gt(now()->subHours(23))) {
            $this->sendText($account, $order->notify_to, $text);

            return;
        }

        $template = config('services.whatsapp.templates.'.$order->status->value);

        if (! $template) {
            Log::info('whatsapp: outside the 24 h window and no template', ['order' => $order->id]);

            return;
        }

        $this->sendTemplate($account, $order->notify_to, $template, (string) config('services.whatsapp.template_language', 'bn'), [
            (string) $order->token_no,
            $order->shop->name,
        ]);
    }

    /** X-Hub-Signature-256: "sha256=" + HMAC of the raw body with the app secret. */
    public function validSignature(string $body, ?string $header): bool
    {
        $secret = (string) config('services.whatsapp.app_secret');

        if ($secret === '' || ! $header || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $body, $secret), $header);
    }

    private function send(WhatsAppAccount $account, string $to, array $message): void
    {
        $this->api($account->access_token)
            ->post($this->url($account->phone_number_id.'/messages'), [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
            ] + $message)
            ->throw();
    }

    private function api(string $token): PendingRequest
    {
        return Http::withToken($token)->acceptJson()->timeout(20);
    }

    private function url(string $path): string
    {
        return 'https://graph.facebook.com/'.$this->version().'/'.ltrim($path, '/');
    }

    private function version(): string
    {
        return (string) config('services.whatsapp.graph_version', 'v21.0');
    }
}
