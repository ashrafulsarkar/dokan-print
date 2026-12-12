<?php

use App\Models\Setting;
use App\Services\Billing\SubscriptionService;
use App\Services\Maintenance\FilePruner;
use App\Services\Printing\PrintService;
use Illuminate\Support\Facades\Schedule;

/*
| Scheduler (§3.1-2): only Schedule::call() / Schedule::job() — never Schedule::command(),
| which spawns a process with proc_open and may be disabled on shared hosting.
| Cron runs `artisan schedule:run` every minute.
*/

// Heartbeat for the doctor command and the admin "last cron" warning (§11.6).
Schedule::call(fn () => Setting::put('last_cron_at', now()->toIso8601String()))
    ->everyMinute()->name('cron-heartbeat');

// Jobs claimed >2 minutes ago go back to the queue (§13.1).
Schedule::call(fn () => app(PrintService::class)->requeueStale())
    ->everyMinute()->name('requeue-stale-print-jobs')->withoutOverlapping();

// File auto-delete (§15): hourly.
Schedule::call(fn () => app(FilePruner::class)->run())
    ->hourly()->name('files-prune')->withoutOverlapping();

// Subscription status and renewal reminders (§10.1, §10.4). Reminders are sent once each.
Schedule::call(fn () => app(SubscriptionService::class)->tick())
    ->hourly()->name('billing-tick')->withoutOverlapping();
