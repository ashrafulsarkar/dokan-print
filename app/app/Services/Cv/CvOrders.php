<?php

namespace App\Services\Cv;

use App\Actions\CreateOrder;
use App\Enums\OrderSource;
use App\Enums\UploadKind;
use App\Models\Order;
use App\Models\Shop;
use App\Services\Channels\RemoteFileIntake;
use App\Services\Counters;
use Illuminate\Http\UploadedFile;

/** A finished CV becomes a normal document order (one PDF item), web or counter. */
class CvOrders
{
    public function __construct(
        private CvRenderer $renderer,
        private RemoteFileIntake $intake,
        private CreateOrder $orders,
        private Counters $counters,
    ) {}

    /** @param  array<string, mixed>  $data  validated CvRequest data */
    public function create(Shop $shop, array $data, ?UploadedFile $photo, OrderSource $source): Order
    {
        $cv = $data['cv'];
        $upload = $this->intake->store($shop, UploadKind::Document, $this->renderer->filename($cv), $this->renderer->pdf($cv, $photo), 'cv');

        return $this->orders->handle($shop, [
            'items' => [['upload_id' => $upload->id, 'copies' => (int) ($data['copies'] ?? 1)]],
            'name' => mb_substr($cv['name'], 0, 100),
            'phone' => $data['phone'] ?? null,
            'note' => $data['note'] ?? null,
            'counter_id' => $this->counters->resolve($shop, $data['counter_id'] ?? null),
        ], $source);
    }
}
