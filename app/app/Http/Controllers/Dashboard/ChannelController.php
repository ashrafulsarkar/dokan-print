<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Channels\ConnectWhatsApp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\ConnectWhatsAppRequest;
use App\Models\Shop;
use App\Models\WhatsAppAccount;
use App\Services\Channels\Sms\SmsGateway;
use App\Services\Channels\Sms\SmsService;
use App\Services\Channels\Telegram\TelegramClient;
use App\Services\Channels\WhatsApp\WhatsAppClient;
use App\Support\CurrentShop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Where customers can also send files: the Telegram bot link and the shop's WhatsApp number. */
class ChannelController extends Controller
{
    public function __construct(private CurrentShop $current, private WhatsAppClient $whatsapp) {}

    public function index(TelegramClient $telegram, SmsService $sms, SmsGateway $gateway): Response
    {
        $shop = $this->shop();
        $account = WhatsAppAccount::query()->first();

        return Inertia::render('shop/Channels', [
            'telegram_url' => $telegram->shopLink($shop->slug),
            'sms' => [
                'configured' => $gateway->configured(),
                'enabled' => (bool) $shop->setting('sms_notify'),
                'used' => $sms->usedThisMonth($shop),
                'limit' => $sms->limit($shop),
            ],
            'whatsapp' => [
                'signup' => $this->whatsapp->signupConfig(),
                'account' => $account?->only(['display_phone', 'verified_name', 'coexistence']),
            ],
        ]);
    }

    public function sms(Request $request): RedirectResponse
    {
        $shop = $this->shop();
        $shop->forceFill(['settings' => array_merge($shop->settings ?? [], ['sms_notify' => $request->boolean('enabled')])])->save();

        return back();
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
