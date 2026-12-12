<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Admin\AdminMetrics;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** `/admin` (§11.1). */
class AdminDashboardController extends Controller
{
    public function index(AdminMetrics $metrics): Response
    {
        $lastCron = Setting::get('last_cron_at');

        return Inertia::render('admin/Dashboard', [
            'metrics' => $metrics->summary(),
            'lastCronAt' => $lastCron,
            'cronLate' => ! $lastCron || now()->diffInMinutes(Carbon::parse($lastCron)) > 10,
        ]);
    }
}
