<?php

namespace App\Providers;

use App\Services\Channels\Sms\BulkSmsBdGateway;
use App\Services\Channels\Sms\SmsGateway;
use App\Support\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One "current shop" per request (dashboard user, device or public page).
        $this->app->scoped(CurrentShop::class);
        $this->app->bind(SmsGateway::class, BulkSmsBdGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimits();
    }

    /** §13.1 / §15 limits. */
    protected function configureRateLimits(): void
    {
        RateLimiter::for('agent-pair', fn (Request $r) => Limit::perMinute(5)->by($r->ip()));
        RateLimiter::for('agent', fn (Request $r) => Limit::perMinute(240)->by((string) $r->bearerToken() ?: $r->ip()));
        // Chunks: a 50 MB file is 25 chunks; new uploads are limited to 20/min/IP separately.
        RateLimiter::for('customer-chunks', fn (Request $r) => Limit::perMinute(300)->by($r->ip()));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Printed QR codes and posters carry absolute links: always build them on the
        // site's own address (APP_URL), whichever host or proxy the request came through.
        if (app()->isProduction() && ($root = (string) config('app.url')) !== '') {
            URL::forceRootUrl($root);
            if (str_starts_with($root, 'https://')) {
                URL::forceScheme('https');
            }
        }

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
