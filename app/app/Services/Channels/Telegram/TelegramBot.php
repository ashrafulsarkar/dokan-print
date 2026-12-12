<?php

namespace App\Services\Channels\Telegram;

use App\Actions\CreateOrder;
use App\Enums\OrderSource;
use App\Enums\UploadKind;
use App\Models\Shop;
use App\Models\TelegramChat;
use App\Models\Upload;
use App\Services\Billing\OrderUsage;
use App\Services\Channels\RemoteFileIntake;
use App\Services\Uploads\ChunkedUploadService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The platform bot (§17 ফেজ ৪). A customer opens t.me/<bot>?start=<shop-slug> (from the QR
 * page or poster), sends photos ("as photo") and documents ("as file"), then taps
 * "অর্ডার দিন". The order gets a token like a web order, and "রেডি" comes back in the chat.
 */
class TelegramBot
{
    public function __construct(
        private TelegramClient $client,
        private RemoteFileIntake $intake,
        private CreateOrder $orders,
        private OrderUsage $usage,
        private ChunkedUploadService $chunks,
    ) {}

    /** @param  array<string, mixed>  $update */
    public function handle(array $update): void
    {
        // Telegram re-sends an update it thinks we missed; handle each one once.
        if (isset($update['update_id']) && ! Cache::add('tg-update-'.$update['update_id'], 1, now()->addDay())) {
            return;
        }

        if (isset($update['callback_query'])) {
            $this->callback($update['callback_query']);

            return;
        }

        $message = $update['message'] ?? null;

        if (! is_array($message) || ($message['chat']['type'] ?? '') !== 'private') {
            return; // groups and channels are ignored
        }

        $chat = $this->chat($message);
        App::setLocale($chat->locale);

        try {
            $this->message($chat, $message);
        } catch (ValidationException $e) {
            $this->client->sendMessage($chat->chat_id, collect($e->errors())->flatten()->first() ?? __('channels.error'));
        } catch (Throwable $e) {
            report($e);
            $this->client->sendMessage($chat->chat_id, __('channels.error'));
        }
    }

    private function message(TelegramChat $chat, array $message): void
    {
        $text = trim((string) ($message['text'] ?? ''));

        if (str_starts_with($text, '/start')) {
            $this->start($chat, trim(substr($text, 6)));

            return;
        }

        if ($text === '/status') {
            $this->status($chat);

            return;
        }

        $shop = $chat->shop;

        if (! $shop) {
            $this->client->sendMessage($chat->chat_id, __('channels.telegram.no_shop', ['url' => route('directory.index')]));

            return;
        }

        if (isset($message['photo']) || isset($message['document'])) {
            $this->file($chat, $shop, $message);

            return;
        }

        if ($text !== '' && $chat->draftUploads()) {
            // Plain text while files are waiting = a note for the shop.
            $draft = $chat->draft;
            $draft['note'] = mb_substr(trim(($draft['note'] ?? '')."\n".$text), 0, 500);
            $chat->update(['draft' => $draft]);
            $this->client->sendMessage($chat->chat_id, __('channels.telegram.note_added'), $this->orderButtons());

            return;
        }

        $this->client->sendMessage($chat->chat_id, __('channels.telegram.how', ['shop' => $shop->name]));
    }

    private function start(TelegramChat $chat, string $slug): void
    {
        $shop = $slug !== '' ? Shop::query()->where('slug', mb_strtolower($slug))->first() : null;

        if (! $shop) {
            $this->client->sendMessage($chat->chat_id, __('channels.telegram.no_shop', ['url' => route('directory.index')]));

            return;
        }

        $this->discardDraft($chat);
        $chat->update(['shop_id' => $shop->id, 'locale' => $shop->locale ?: 'bn']);
        App::setLocale($chat->locale);

        $refusal = $this->usage->refusal($shop);
        $this->client->sendMessage($chat->chat_id, $refusal
            ? __('channels.telegram.not_accepting', ['shop' => $shop->name])
            : __('channels.telegram.welcome', ['shop' => $shop->name]));
    }

    private function file(TelegramChat $chat, Shop $shop, array $message): void
    {
        if ($this->usage->refusal($shop)) {
            $this->client->sendMessage($chat->chat_id, __('channels.telegram.not_accepting', ['shop' => $shop->name]));

            return;
        }

        if (isset($message['photo'])) {
            // A compressed photo: the largest size Telegram kept. Treated as a photo print
            // (passport etc.) when the shop takes photos, else as a picture of a paper.
            $size = collect($message['photo'])->sortByDesc('file_size')->first();
            $kind = $shop->setting('accept_photos') ? UploadKind::Photo : UploadKind::Document;
            $fileId = $size['file_id'];
            $bytes = (int) ($size['file_size'] ?? 0);
            $name = 'telegram-'.($message['message_id'] ?? time()).'.jpg';
        } else {
            $doc = $message['document'];
            $kind = UploadKind::Document;
            $fileId = $doc['file_id'];
            $bytes = (int) ($doc['file_size'] ?? 0);
            $name = $doc['file_name'] ?? 'file';
        }

        if ($kind === UploadKind::Document && ! $shop->setting('accept_documents')) {
            $this->client->sendMessage($chat->chat_id, __('channels.telegram.no_documents', ['shop' => $shop->name]));

            return;
        }

        $max = min(TelegramClient::MAX_DOWNLOAD_BYTES, $this->chunks->maxBytes($shop));

        if ($bytes > $max) {
            $this->client->sendMessage($chat->chat_id, __('upload.too_large', ['mb' => intdiv($max, 1024 * 1024)])."\n".__('channels.telegram.use_web', ['url' => $shop->uploadUrl()]));

            return;
        }

        $upload = $this->intake->store($shop, $kind, $name, $this->client->download($fileId), 'telegram');

        $draft = $chat->draft ?? [];
        $draft['uploads'] = [...($draft['uploads'] ?? []), $upload->id];
        $group = $message['media_group_id'] ?? null;
        $sameAlbum = $group !== null && ($draft['media_group'] ?? null) === $group;
        $draft['media_group'] = $group;
        $chat->update(['draft' => $draft]);

        // One answer per album, not one per picture.
        if (! $sameAlbum) {
            $this->client->sendMessage($chat->chat_id, __('channels.telegram.received'), $this->orderButtons());
        }
    }

    private function callback(array $query): void
    {
        $chat = TelegramChat::query()->where('chat_id', $query['message']['chat']['id'] ?? 0)->first();
        $this->client->answerCallback((string) $query['id']);

        if (! $chat) {
            return;
        }

        App::setLocale($chat->locale);

        match ($query['data'] ?? '') {
            'order' => $this->placeOrder($chat),
            'cancel' => $this->cancel($chat),
            default => null,
        };
    }

    private function placeOrder(TelegramChat $chat): void
    {
        $shop = $chat->shop;
        $uploads = $chat->draftUploads();

        if (! $shop || ! $uploads) {
            $this->client->sendMessage($chat->chat_id, __('channels.telegram.nothing'));

            return;
        }

        try {
            $order = $this->orders->handle($shop, [
                'items' => array_map(fn ($id) => ['upload_id' => $id], $uploads),
                'note' => $chat->draft['note'] ?? null,
                'name' => $chat->name,
            ], OrderSource::Telegram);
        } catch (ValidationException $e) {
            $this->discardDraft($chat);
            $this->client->sendMessage($chat->chat_id, collect($e->errors())->flatten()->first() ?? __('channels.error'));

            return;
        }

        $order->forceFill(['notify_channel' => 'telegram', 'notify_to' => (string) $chat->chat_id])->save();
        $chat->update(['draft' => null, 'last_order_id' => $order->id]);

        $this->client->sendMessage($chat->chat_id, __('channels.telegram.ordered', [
            'token' => $order->token_no,
            'shop' => $shop->name,
            'url' => route('customer.order', $order->public_id),
        ]));
    }

    private function cancel(TelegramChat $chat): void
    {
        $this->discardDraft($chat);
        $this->client->sendMessage($chat->chat_id, __('channels.telegram.cancelled'));
    }

    private function status(TelegramChat $chat): void
    {
        $order = $chat->lastOrder;

        $this->client->sendMessage($chat->chat_id, $order
            ? __('channels.telegram.status', ['token' => $order->token_no, 'status' => __('channels.status.'.$order->status->value), 'url' => route('customer.order', $order->public_id)])
            : __('channels.telegram.no_order'));
    }

    private function discardDraft(TelegramChat $chat): void
    {
        foreach ($chat->draftUploads() as $id) {
            $upload = Upload::withoutGlobalScopes()->whereKey($id)->whereNull('order_item_id')->first();

            if ($upload) {
                $this->chunks->discard($upload);
            }
        }

        $chat->update(['draft' => null]);
    }

    private function chat(array $message): TelegramChat
    {
        $from = $message['from'] ?? [];
        $name = trim(($from['first_name'] ?? '').' '.($from['last_name'] ?? '')) ?: null;
        // Bangla by default (most phones here run Telegram in English anyway); the shop's
        // language after /start.
        $chat = TelegramChat::query()->firstOrCreate(['chat_id' => $message['chat']['id']], ['locale' => 'bn']);
        $chat->fill(['name' => $name ? mb_substr($name, 0, 100) : $chat->name])->save();

        return $chat;
    }

    /** @return array<int, array<int, array{text: string, callback_data: string}>> */
    private function orderButtons(): array
    {
        return [[
            ['text' => __('channels.telegram.btn_order'), 'callback_data' => 'order'],
            ['text' => __('channels.telegram.btn_cancel'), 'callback_data' => 'cancel'],
        ]];
    }
}
