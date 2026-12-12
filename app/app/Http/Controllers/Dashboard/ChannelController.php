<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Channels\ConnectWhatsApp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\ConnectWhatsAppRequest;
use App\Models\Shop;
use App\Models\WhatsAppAccount;
use App\Services\Channels\Telegram\TelegramClient;
use App\Services\Channels\WhatsApp\WhatsAppClient;
use App\Support\CurrentShop;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Where customers can also send files: the Telegram bot link and the shop's WhatsApp number. */
class ChannelController extends Controller
{
    public function __construct(private CurrentShop $current, private WhatsAppClient $whatsapp) {}

    public function index(TelegramClient $telegram): Response
    {
        $shop = $this->shop();
        $account = WhatsAppAccount::query()->first();

        return Inertia::render('shop/Channels', [
            'telegram_url' => $telegram->shopLink($shop->slug),
            'whatsapp' => [
                'signup' => $this->whatsapp->signupConfig(),
                'account' => $account?->only(['display_phone', 'verified_name', 'coexistence']),
            ],
        ]);
    }

    public function connect(ConnectWhatsAppRequest $request, ConnectWhatsApp $connect): RedirectResponse
    {
        abort_unless($this->whatsapp->enabled(), 404);
        $connect->handle($this->shop(), $request->validated());

        return back()->with('success', __('channels.whatsapp.connected'));
    }

    public function disconnect(): RedirectResponse
    {
        $this->shop();
        $account = WhatsAppAccount::query()->first();

        if ($account) {
            try {
                $this->whatsapp->unsubscribeApp($account);
            } catch (Throwable $e) {
                report($e); // the number is forgotten here either way
            }

            $account->delete();
        }

        return back()->with('success', __('channels.whatsapp.disconnected'));
    }

    private function shop(): Shop
    {
        $shop = $this->current->get();
        $this->authorize('manage', $shop);

        return $shop;
    }
}
