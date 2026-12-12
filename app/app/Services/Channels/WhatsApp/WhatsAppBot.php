<?php

namespace App\Services\Channels\WhatsApp;

use App\Actions\CreateOrder;
use App\Enums\OrderSource;
use App\Enums\UploadKind;
use App\Models\Shop;
use App\Models\Upload;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppChat;
use App\Services\Billing\OrderUsage;
use App\Services\Channels\RemoteFileIntake;
use App\Services\Uploads\ChunkedUploadService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Messages to a shop's own WhatsApp number (§17 ফেজ ৪). With Coexistence the shopkeeper
 * still chats from the WhatsApp Business app on the same number, so the bot stays quiet
 * for ordinary chat: it only answers files (photo/document) and its own buttons. Text is
 * kept as a note only while files are waiting.
 */
class WhatsAppBot
{
    public function __construct(
        private WhatsAppClient $client,
        private RemoteFileIntake $intake,
        private CreateOrder $orders,
        private OrderUsage $usage,
        private ChunkedUploadService $chunks,
    ) {}

    /** @param  array<string, mixed>  $payload  the webhook body */
    public function handle(array $payload): void
    {
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                // "smb_message_echoes" (the shop's own replies from the app) and others are ignored.
                if (($change['field'] ?? '') !== 'messages') {
                    continue;
                }

                $value = $change['value'] ?? [];
                $account = WhatsAppAccount::withoutGlobalScopes()
                    ->where('phone_number_id', (string) ($value['metadata']['phone_number_id'] ?? ''))
                    ->first();

                if (! $account) {
                    continue;
                }

                $names = collect($value['contacts'] ?? [])->mapWithKeys(fn ($c) => [(string) ($c['wa_id'] ?? '') => $c['profile']['name'] ?? null]);

                foreach ($value['messages'] ?? [] as $message) {
                    $this->message($account, $message, $names[(string) ($message['from'] ?? '')] ?? null);
                }
            }
        }
    }

    private function message(WhatsAppAccount $account, array $message, ?string $name): void
    {
        // Meta re-delivers when we are slow; handle each message once.
        if (! isset($message['id'], $message['from']) || ! Cache::add('wa-msg-'.$message['id'], 1, now()->addDay())) {
            return;
        }

        $shop = Shop::query()->find($account->shop_id);

        if (! $shop) {
            return;
        }

        App::setLocale($shop->locale ?: 'bn');
        $chat = WhatsAppChat::withoutGlobalScopes()->firstOrNew(['shop_id' => $shop->id, 'wa_id' => (string) $message['from']]);
        $chat->fill(['name' => $name ? mb_substr($name, 0, 100) : $chat->name, 'last_inbound_at' => now()])->save();

        try {
            match ($message['type'] ?? '') {
                'image', 'document' => $this->file($account, $shop, $chat, $message),
                'interactive' => $this->button($account, $shop, $chat, (string) ($message['interactive']['button_reply']['id'] ?? '')),
                'text' => $this->text($account, $chat, trim((string) ($message['text']['body'] ?? ''))),
                default => null,
            };
        } catch (ValidationException $e) {
            $this->client->sendText($account, $chat->wa_id, collect($e->errors())->flatten()->first() ?? __('channels.error'));
        } catch (Throwable $e) {
            report($e);
            $this->client->sendText($account, $chat->wa_id, __('channels.error'));
        }
    }

    private function file(WhatsAppAccount $account, Shop $shop, WhatsAppChat $chat, array $message): void
    {
        if ($this->usage->refusal($shop)) {
            $this->client->sendText($account, $chat->wa_id, __('channels.telegram.not_accepting', ['shop' => $shop->name]));

            return;
        }

        $isImage = $message['type'] === 'image';
        $media = $message[$message['type']] ?? [];
        // A WhatsApp photo is compressed like a Telegram photo: a photo print when the shop
        // takes photos, else a picture of a paper. "Document" keeps the original file.
        $kind = $isImage && $shop->setting('accept_photos') ? UploadKind::Photo : UploadKind::Document;

        if ($kind === UploadKind::Document && ! $shop->setting('accept_documents')) {
            $this->client->sendText($account, $chat->wa_id, __('channels.telegram.no_documents', ['shop' => $shop->name]));

            return;
        }

        $info = $this->client->media($account, (string) ($media['id'] ?? ''));
        $max = min(WhatsAppClient::MAX_DOWNLOAD_BYTES, $this->chunks->maxBytes($shop));

        if ($info['file_size'] > $max) {
            $this->client->sendText($account, $chat->wa_id, __('upload.too_large', ['mb' => intdiv($max, 1024 * 1024)])."\n".__('channels.telegram.use_web', ['url' => $shop->uploadUrl()]));

            return;
        }

        $name = $media['filename'] ?? 'whatsapp-'.substr(md5((string) $message['id']), 0, 8).'.jpg';
        $upload = $this->intake->store($shop, $kind, $name, $this->client->download($account, $info['url']), 'whatsapp');

        $draft = $chat->draft ?? [];
        $draft['uploads'] = [...($draft['uploads'] ?? []), $upload->id];

        if (filled($media['caption'] ?? null)) {
            $draft['note'] = mb_substr(trim(($draft['note'] ?? '')."\n".$media['caption']), 0, 500);
        }

        $chat->update(['draft' => $draft]);

        // Several pictures arrive as separate messages; answer once per burst.
        if (Cache::add('wa-ack-'.$chat->id, 1, now()->addSeconds(30))) {
            $this->client->sendButtons($account, $chat->wa_id, __('channels.whatsapp.received', ['shop' => $shop->name]), $this->orderButtons());
        }
    }

    private function text(WhatsAppAccount $account, WhatsAppChat $chat, string $text): void
    {
        if ($text === '' || ! $chat->draftUploads()) {
            return; // ordinary chat with the shopkeeper
        }

        $draft = $chat->draft;
        $draft['note'] = mb_substr(trim(($draft['note'] ?? '')."\n".$text), 0, 500);
        $chat->update(['draft' => $draft]);
    }

    private function button(WhatsAppAccount $account, Shop $shop, WhatsAppChat $chat, string $id): void
    {
        if ($id === 'cancel') {
            $this->discardDraft($chat);
            $this->client->sendText($account, $chat->wa_id, __('channels.telegram.cancelled'));

            return;
        }

        if ($id !== 'order') {
            return;
        }

        $uploads = $chat->draftUploads();

        if (! $uploads) {
            $this->client->sendText($account, $chat->wa_id, __('channels.telegram.nothing'));

            return;
        }

        try {
            $order = $this->orders->handle($shop, [
                'items' => array_map(fn ($id) => ['upload_id' => $id], $uploads),
                'note' => $chat->draft['note'] ?? null,
                'name' => $chat->name,
                'phone' => $this->localPhone($chat->wa_id),
            ], OrderSource::Whatsapp);
        } catch (ValidationException $e) {
            $this->discardDraft($chat);
            $this->client->sendText($account, $chat->wa_id, collect($e->errors())->flatten()->first() ?? __('channels.error'));

            return;
        }

        $order->forceFill(['notify_channel' => 'whatsapp', 'notify_to' => $chat->wa_id])->save();
        $chat->update(['draft' => null, 'last_order_id' => $order->id]);

        $this->client->sendText($account, $chat->wa_id, __('channels.whatsapp.ordered', [
            'token' => $order->token_no,
            'url' => route('customer.order', $order->public_id),
        ]));
    }

    private function discardDraft(WhatsAppChat $chat): void
    {
        foreach ($chat->draftUploads() as $id) {
            $upload = Upload::withoutGlobalScopes()->whereKey($id)->whereNull('order_item_id')->first();

            if ($upload) {
                $this->chunks->discard($upload);
            }
        }

        $chat->update(['draft' => null]);
    }

    /** 8801712345678 → 01712345678; other countries are not kept as a phone. */
    private function localPhone(string $waId): ?string
    {
        return preg_match('/^880(1[3-9]\d{8})$/', $waId, $m) ? '0'.$m[1] : null;
    }

    /** @return array<string, string> */
    private function orderButtons(): array
    {
        return ['order' => __('channels.telegram.btn_order'), 'cancel' => __('channels.telegram.btn_cancel')];
    }
}
