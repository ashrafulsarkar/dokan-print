<?php

namespace App\Http\Middleware;

use App\Services\Devices\DeviceService;
use App\Support\CurrentShop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Agent API auth (§13.1): Authorization: Bearer <device_token>. Revoked devices and
 * suspended shops get 401.
 */
class AuthenticateDevice
{
    public function __construct(private DeviceService $devices, private CurrentShop $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $device = $this->devices->findByToken($request->bearerToken());

        if (! $device || $device->revoked_at || ! $device->shop || $device->shop->isSuspended()) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $this->current->set($device->shop);
        $request->attributes->set('device', $device);

        if (! $device->last_seen_at || $device->last_seen_at->lt(now()->subSeconds(30))) {
            $device->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
