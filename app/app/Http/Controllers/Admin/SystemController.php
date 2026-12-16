<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PhotoOutput;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PhotoPreset;
use App\Models\Setting;
use App\Services\Admin\SystemStatus;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * System (§11.6): photo presets, failed jobs with retry, last cron run. File retention,
 * announcement and agent version live on the settings page.
 */
class SystemController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(SystemStatus $status): Response
    {
        $lastCron = Setting::get('last_cron_at');

        return Inertia::render('admin/System', [
            'presets' => PhotoPreset::query()->orderBy('sort_order')->get(),
            'failedJobs' => $status->failedJobs(),
            'lastCronAt' => $lastCron,
            'cronLate' => ! $lastCron || now()->diffInMinutes(Carbon::parse($lastCron)) > 10,
            'audit' => AuditLog::query()->with('user:id,name')->latest('id')->limit(50)->get(),
        ]);
    }

    /** A new photo size. New shops get it at once; existing shops switch it on themselves. */
    public function storePreset(Request $request): RedirectResponse
    {
        $data = $this->presetData($request);
        $data += $request->validate(['subject' => ['required', 'in:face,signature']]);
        $data['slug'] = $this->presetSlug($data['name']['en']);
        $data['backgrounds'] = [$data['background'] ?? '#ffffff'];
        unset($data['background']);

        $preset = PhotoPreset::query()->create($data);
        $this->audit->log('preset.created', $preset, null, ['slug' => $preset->slug], $request->user());

        return back();
    }

    public function updatePreset(Request $request, PhotoPreset $preset): RedirectResponse
    {
        $data = $this->presetData($request);

        // The first background is the one used; the others stay as choices in the editor.
        if ($background = $data['background'] ?? null) {
            $data['backgrounds'] = array_values(array_unique([$background, ...array_slice($preset->backgrounds, 1)]));
        }
        unset($data['background']);

        $before = $preset->toArray();
        $preset->update($data);
        [$was, $now] = $this->audit->diff($before, $preset->fresh()->toArray());

        if ($now !== []) {
            $this->audit->log('preset.updated', $preset, $was, $now, $request->user());
        }

        return back();
    }

    private function presetSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'photo';
        $slug = $base;

        for ($n = 2; PhotoPreset::query()->where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    /** @return array<string, mixed> */
    private function presetData(Request $request): array
    {
        return $request->validate([
            'name.bn' => ['required', 'string', 'max:60'],
            'name.en' => ['required', 'string', 'max:60'],
            // Digital-only sizes (Teletalk) are never printed and have no size in mm.
            'width_mm' => ['nullable', 'required_unless:output,digital', 'numeric', 'min:5', 'max:300'],
            'height_mm' => ['nullable', 'required_unless:output,digital', 'numeric', 'min:5', 'max:300'],
            'width_px' => ['required', 'integer', 'min:50', 'max:6000'],
            'height_px' => ['required', 'integer', 'min:50', 'max:6000'],
            'dpi' => ['required', 'integer', 'min:72', 'max:1200'],
            'head_height_ratio' => ['required', 'numeric', 'min:0.1', 'max:0.95'],
            'eye_line_ratio' => ['required', 'numeric', 'min:0.1', 'max:0.9'],
            'max_kb' => ['nullable', 'integer', 'min:10', 'max:10000'],
            'output' => ['required', Rule::enum(PhotoOutput::class)],
            'default_copies' => ['required', 'integer', 'min:1', 'max:48'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:60000'],
            'is_active' => ['boolean'],
            'background' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
    }

    /** Run a failed job again (in this process: no shell, §3.1). */
    public function retry(Request $request, string $uuid): RedirectResponse
    {
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        $this->audit->log('job.retried', null, null, ['uuid' => $uuid], $request->user());

        return back();
    }

    public function forget(Request $request, string $uuid): RedirectResponse
    {
        Artisan::call('queue:forget', ['id' => $uuid]);

        return back();
    }
}
