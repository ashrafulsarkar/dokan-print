<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\PhotoPreset;
use App\Models\Setting;
use App\Models\Shop;
use App\Services\Billing\OrderUsage;
use App\Services\Channels\Sms\SmsService;
use App\Services\Channels\Telegram\TelegramClient;
use App\Services\Counters;
use App\Services\Uploads\ChunkedUploadService;
use App\Support\Branding;
use Inertia\Inertia;
use Inertia\Response;

/** The customer upload page /s/{slug} (§5.2). */
class ShopPageController extends Controller
{
    public function show(Shop $shop, ChunkedUploadService $uploads, OrderUsage $usage, TelegramClient $telegram, SmsService $sms, Counters $counters): Response
    {
        $branding = $shop->plan()->allows('branding');

        $presets = $shop->photoPresets()->where('is_active', true)->orderBy('sort_order')->get();
        $default = $presets->firstWhere('id', $shop->default_photo_preset_id) ?? $presets->first();

        return Inertia::render('customer/Upload', [
            'shop' => [
                'name' => $shop->name,
                'slug' => $shop->slug,
                'logo_url' => $branding && $shop->logo_path ? route('shop.logo', $shop) : null,
                'brand' => Branding::for($shop),
                'is_open' => $shop->is_open,
                'accepting' => $usage->acceptsOrders($shop),
                // Why not (suspended|expired|limit) — the page shows a polite note (§10.1, §10.3).
                'closed_reason' => $usage->refusal($shop),
                'keep_photos_allowed' => $shop->plan()->allows('saved_photos'),
                'welcome_message' => $shop->welcome_message,
                'accept_photos' => (bool) $shop->setting('accept_photos'),
                'accept_documents' => (bool) $shop->setting('accept_documents'),
                'phone_required' => (bool) $shop->setting('phone_required'),
                'saved_photo_days' => (int) $shop->saved_photo_days,
                'upload_original_photo' => (bool) $shop->setting('upload_original_photo'),
                'default_photo_copies' => $shop->default_photo_copies,
                'default_doc_copies' => $shop->default_doc_copies,
                'telegram_url' => $telegram->shopLink($shop->slug),
                'sms_available' => $sms->available($shop),
                'card_url' => CardController::accepts($shop) ? route('customer.card', $shop) : null,
                'cv_url' => $shop->setting('accept_cv') && $shop->setting('accept_documents') ? route('customer.cv', $shop) : null,
            ],
            // Counters (Phase 5): the QR link of a counter preselects it.
            'counters' => $counters->active($shop)->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'counterId' => $counters->resolve($shop, request()->query('counter')),
            'presets' => $presets->map(fn (PhotoPreset $p) => $p->engineRules())->values(),
            'defaultPresetId' => $default?->id,
            'limits' => [
                'max_bytes' => $uploads->maxBytes($shop),
                'chunk_bytes' => (int) config('dokanprint.chunk_bytes'),
                'retention_hours' => (int) Setting::get('file_retention_hours'),
            ],
            'turnstileSiteKey' => config('dokanprint.turnstile.site_key'),
        ]);
    }
}
