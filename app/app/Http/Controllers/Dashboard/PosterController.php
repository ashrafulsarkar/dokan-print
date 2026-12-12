<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Channels\Telegram\TelegramClient;
use App\Services\PosterService;
use App\Support\CurrentShop;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** QR poster (§8.5). */
class PosterController extends Controller
{
    public function __construct(private CurrentShop $current, private PosterService $posters, private TelegramClient $telegram) {}

    public function index(): Response
    {
        $shop = $this->current->get();

        return Inertia::render('shop/Poster', [
            'upload_url' => $shop->uploadUrl(),
            'qr_svg' => $this->posters->qrSvg($shop, 280),
            'telegram_url' => $this->telegram->shopLink($shop->slug),
        ]);
    }

    public function pdf(string $size): HttpResponse
    {
        abort_unless(in_array($size, ['A4', 'A5'], true), 404);
        $shop = $this->current->get();

        return response($this->posters->pdf($shop, $size), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="dokanprint-poster-'.$shop->slug.'-'.$size.'.pdf"',
        ]);
    }

    public function qr(): HttpResponse
    {
        return response($this->posters->qrSvg($this->current->get(), 1000), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="qr.svg"',
        ]);
    }
}
