<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\PhotoPreset;
use App\Models\Setting;
use App\Models\Shop;
use App\Services\Uploads\ChunkedUploadService;
use Inertia\Inertia;
use Inertia\Response;

/** The customer upload page /s/{slug} (§5.2). */
class ShopPageController extends Controller
{
    public function show(Shop $shop, ChunkedUploadService $uploads): Response
    {
        $presets = $shop->photoPresets()->where('is_active', true)->orderBy('sort_order')->get();
        $default = $presets->firstWhere('id', $shop->default_photo_preset_id) ?? $presets->first();

        return Inertia::render('customer/Upload', [
            'shop' => [
                'name' => $shop->name,
                'slug' => $shop->slug,
                'logo_url' => $shop->logo_path ? route('shop.logo', $shop) : null,
                'is_open' => $shop->is_open,
                'accepting' => ! $shop->isSuspended(),
                'welcome_message' => $shop->welcome_message,
                'accept_photos' => (bool) $shop->setting('accept_photos'),
                'accept_documents' => (bool) $shop->setting('accept_documents'),
                'phone_required' => (bool) $shop->setting('phone_required'),
                'saved_photo_days' => (int) $shop->saved_photo_days,
                'upload_original_photo' => (bool) $shop->setting('upload_original_photo'),
                'default_photo_copies' => $shop->default_photo_copies,
                'default_doc_copies' => $shop->default_doc_copies,
            ],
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
