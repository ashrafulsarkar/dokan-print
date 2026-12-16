<?php

namespace App\Services\Devices;

use App\Models\Device;
use App\Models\Setting;
use App\Models\Shop;
use App\Services\Billing\Entitlements;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Print agent pairing (§8.6, §9.1). Only SHA-256 hashes of codes and tokens are stored.
 */
class DeviceService
{
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Create a device slot with a one-time pairing code (8 characters, 10 minutes).
     *
     * @return array{device: Device, code: string}
     */
    public function createPairing(Shop $shop, string $name): array
    {
        // Plan device limit (§10.2). Revoked devices do not count.
        $used = Device::withoutGlobalScopes()->where('shop_id', $shop->id)->whereNull('revoked_at')->count();

        if (! app(Entitlements::class)->withinLimit($shop, 'devices', $used)) {
            throw ValidationException::withMessages(['name' => __('billing.limit_reached.devices', ['n' => $shop->plan()->limit('devices')])]);
        }

        $code = $this->generateCode();

        $device = Device::create([
            'shop_id' => $shop->id,
            'name' => $name,
            'pairing_code_hash' => $this->hash($code),
            'pairing_expires_at' => now()->addMinutes((int) config('dokanprint.pairing_code_minutes')),
            'accepts' => ['document', 'photo'],
        ]);

        return ['device' => $device, 'code' => $code];
    }

    /** New code for an existing, not yet paired device. */
    public function refreshPairing(Device $device): string
    {
        $code = $this->generateCode();
        $device->forceFill([
            'pairing_code_hash' => $this->hash($code),
            'pairing_expires_at' => now()->addMinutes((int) config('dokanprint.pairing_code_minutes')),
        ])->save();

        return $code;
    }

    /**
     * Exchange a pairing code for a permanent device token. The code works once.
     *
     * @return array{device: Device, token: string}|null
     */
    public function pair(string $code, string $name, ?string $os, ?string $version): ?array
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));

        $device = Device::withoutGlobalScopes()
            ->where('pairing_code_hash', $this->hash($code))
            ->where('pairing_expires_at', '>', now())
            ->whereNull('revoked_at')
            ->first();

        if (! $device || $device->shop?->isSuspended()) {
            return null;
        }

        $token = 'dpa_'.Str::random(48);

        $device->forceFill([
            'name' => $name ?: $device->name,
            'os' => $os,
            'agent_version' => $version,
            'token_hash' => $this->hash($token),
            'pairing_code_hash' => null,
            'pairing_expires_at' => null,
            'last_seen_at' => now(),
        ])->save();

        return ['device' => $device, 'token' => $token];
    }

    public function findByToken(?string $token): ?Device
    {
        if (! $token) {
            return null;
        }

        return Device::withoutGlobalScopes()->with('shop')->where('token_hash', $this->hash($token))->first();
    }

    public function revoke(Device $device): void
    {
        $device->forceFill(['revoked_at' => now(), 'token_hash' => null, 'pairing_code_hash' => null])->save();
    }

    /**
     * The agent version on this server: what the agent-release workflow uploaded next to the
     * installer, or the admin's setting when nothing has been uploaded yet.
     */
    public function latestAgentVersion(): ?string
    {
        return $this->uploadedAgentVersion() ?? Setting::get('latest_agent_version');
    }

    /** For the download button: the version in the link keeps the CDN from serving an old file. */
    public function installerUrl(): string
    {
        $url = (string) config('dokanprint.agent_download_url');
        $version = $this->uploadedAgentVersion();

        return $version && ! str_contains($url, '?') ? $url.'?v='.$version : $url;
    }

    /** Null when no installer has been uploaded to this server (e.g. a development PC). */
    public function uploadedAgentVersion(): ?string
    {
        $file = (string) config('dokanprint.agent_manifest');
        $manifest = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return $manifest['version'] ?? null;
    }

    public function hash(string $value): string
    {
        return hash('sha256', $value);
    }

    private function generateCode(): string
    {
        $code = '';

        for ($i = 0; $i < 8; $i++) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return $code;
    }
}
