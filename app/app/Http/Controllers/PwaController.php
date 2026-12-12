<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** The shop owner's installable app (Phase 5): web manifest and the offline page the service worker keeps. */
class PwaController extends Controller
{
    public function manifest(): JsonResponse
    {
        return response()->json([
            'id' => '/dashboard',
            'name' => config('app.name').' — '.__('ui.pwa.subtitle'),
            'short_name' => config('app.name'),
            'description' => __('ui.pwa.description'),
            'lang' => app()->getLocale(),
            'start_url' => route('dashboard', absolute: false),
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => '#ffffff',
            'theme_color' => '#0f766e',
            'icons' => [
                ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => '/icons/maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => __('ui.nav.orders'), 'url' => route('dashboard', absolute: false)],
                ['name' => __('ui.nav.cv'), 'url' => route('dashboard.cv', absolute: false)],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function offline(): Response
    {
        return response()->view('offline')->header('Cache-Control', 'no-cache');
    }
}
