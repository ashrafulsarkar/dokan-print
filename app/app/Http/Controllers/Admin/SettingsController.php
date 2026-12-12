<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SettingsRequest;
use App\Models\Setting;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Global settings (§11.2, §11.6), audited. */
class SettingsController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('admin/Settings', [
            'settings' => collect(SettingsRequest::KEYS)->mapWithKeys(fn ($k) => [$k => Setting::get($k)]),
        ]);
    }

    public function update(SettingsRequest $request, AuditLogger $audit): RedirectResponse
    {
        $before = collect(SettingsRequest::KEYS)->mapWithKeys(fn ($k) => [$k => Setting::get($k)])->all();
        $after = $request->validated() + ['referral_enabled' => $request->boolean('referral_enabled')];

        foreach (SettingsRequest::KEYS as $key) {
            if (array_key_exists($key, $after)) {
                Setting::put($key, $after[$key]);
            }
        }

        [$was, $now] = $audit->diff($before, array_intersect_key($after, $before));

        if ($now !== []) {
            $audit->log('settings.updated', null, $was, $now, $request->user());
        }

        return back();
    }
}
