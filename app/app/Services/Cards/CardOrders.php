<?php

namespace App\Services\Cards;

use App\Actions\CreateOrder;
use App\Enums\OrderSource;
use App\Enums\UploadKind;
use App\Models\Order;
use App\Models\Shop;
use App\Services\Channels\RemoteFileIntake;
use App\Services\Counters;
use App\Services\Files\FileStore;
use Illuminate\Http\UploadedFile;

/**
 * A card copy made outside an order (the customer's card page or the shop's counter tool):
 * the straightened sides become the A4 PDF, which reaches the shop as a normal order with
 * one ready-to-print card item.
 */
class CardOrders
{
    public function __construct(
        private CardCopyPdf $cards,
        private RemoteFileIntake $intake,
        private CreateOrder $orders,
        private Counters $counters,
        private FileStore $files,
    ) {}

    /** @param  array<string, mixed>  $data  validated CardRequest data */
    public function create(Shop $shop, array $data, UploadedFile $front, ?UploadedFile $back, OrderSource $source): Order
    {
        $kind = in_array($data['kind'] ?? null, CardCopyPdf::KINDS, true) ? $data['kind'] : 'nid';
        $back = CardCopyPdf::isPage($kind) ? null : $back;
        $this->cards->check($front, 'front', $kind);
        if ($back) {
            $this->cards->check($back, 'back', $kind);
        }

        $sides = array_values(array_filter([$front, $back]));
        $pdf = $this->cards->pdf(array_map(fn (UploadedFile $f) => $f->getRealPath(), $sides), $kind);

        $upload = $this->intake->store($shop, UploadKind::Document, __('orders.card_kinds.'.$kind).'.pdf', $pdf, 'card');

        // CreateOrder turns a card upload into a card item, with the front as its thumbnail.
        $meta = $upload->meta ?? [];
        $meta['card'] = $kind;
        $thumb = $this->cards->thumbnail($front->getRealPath());
        if ($thumb !== null) {
            $meta['thumb_path'] = $this->files->put($this->files->uploadDir($upload->id).'/thumb.jpg', $thumb);
        }
        $upload->forceFill(['meta' => $meta])->save();

        return $this->orders->handle($shop, [
            'items' => [['upload_id' => $upload->id, 'copies' => (int) ($data['copies'] ?? 1), 'color' => (bool) ($data['color'] ?? false)]],
            'name' => $data['name'] ?? null,
            'phone' => $data['phone'] ?? null,
            'note' => $data['note'] ?? null,
            'counter_id' => $this->counters->resolve($shop, $data['counter_id'] ?? null),
        ], $source);
    }
}
