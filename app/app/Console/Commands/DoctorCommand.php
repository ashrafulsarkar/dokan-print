<?php

namespace App\Console\Commands;

use App\Models\Setting;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Shared-hosting health check (§18-9): PHP version, extensions, public/sig writable,
 * last cron run, disk space, and whether shell functions are (not) needed.
 */
#[Signature('dokanprint:doctor')]
#[Description('Check that this server can run DokanPrint (PHP, extensions, signal dir, cron, disk)')]
class DoctorCommand extends Command
{
    private bool $failed = false;

    public function handle(): int
    {
        $this->line('<options=bold>DokanPrint doctor</>');

        $this->check('PHP >= 8.3', version_compare(PHP_VERSION, '8.3.0', '>='), PHP_VERSION);

        foreach (['pdo_mysql', 'mbstring', 'gd', 'fileinfo', 'zip'] as $ext) {
            $this->check("ext-{$ext}", extension_loaded($ext), extension_loaded($ext) ? 'loaded' : 'missing', $ext !== 'pdo_mysql' || config('database.default') === 'mysql');
        }

        $sig = (string) config('dokanprint.signal_dir');
        if (! is_dir($sig)) {
            @mkdir($sig, 0755, true);
        }
        $probe = $sig.'/.doctor-'.bin2hex(random_bytes(3));
        $writable = @file_put_contents($probe, '{"v":0}') !== false;
        @unlink($probe);
        $this->check('signal dir writable', $writable, $sig);
        $this->check('signal .htaccess (no-store)', is_file($sig.'/.htaccess'), is_file($sig.'/.htaccess') ? 'present' : 'missing', required: false);

        try {
            DB::connection()->getPdo();
            $this->check('database connection', true, config('database.default'));
        } catch (\Throwable $e) {
            $this->check('database connection', false, $e->getMessage());
        }

        $last = rescue(fn () => Setting::get('last_cron_at'), null, false);
        $ago = $last ? Carbon::parse($last)->diffForHumans() : 'never';
        $this->check('cron (schedule:run) ran in the last 5 minutes', $last && Carbon::parse($last)->gt(now()->subMinutes(5)), $ago);

        $free = @disk_free_space(storage_path());
        $this->check('free disk space > 1 GB', $free !== false && $free > 1024 ** 3, $free !== false ? round($free / 1024 ** 3, 2).' GB' : 'unknown', required: false);

        $this->check('storage writable', is_writable(storage_path('app')), storage_path('app'));
        $this->check('queue driver is database or sync', in_array(config('queue.default'), ['database', 'sync'], true), config('queue.default'), required: false);
        $this->check('APP_DEBUG off in production', ! (app()->isProduction() && config('app.debug')), config('app.debug') ? 'on' : 'off');

        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        $this->line('  <fg=gray>info</> shell functions disabled: '.(array_intersect(['exec', 'shell_exec', 'proc_open'], $disabled) ? 'yes' : 'no').' (DokanPrint does not need them)');

        $this->newLine();
        $this->line($this->failed ? '<fg=red>Some required checks failed.</>' : '<fg=green>All required checks passed.</>');

        return $this->failed ? self::FAILURE : self::SUCCESS;
    }

    private function check(string $label, bool $ok, string $detail = '', bool $required = true): void
    {
        $mark = $ok ? '<fg=green>✔</>' : ($required ? '<fg=red>✘</>' : '<fg=yellow>!</>');
        $this->line("  {$mark} {$label} <fg=gray>{$detail}</>");

        if (! $ok && $required) {
            $this->failed = true;
        }
    }
}
