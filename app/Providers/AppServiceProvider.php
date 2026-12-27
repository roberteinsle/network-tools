<?php

namespace App\Providers;

use App\Support\Cloudflare;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
            // Links (vor allem Anmeldelinks) immer mit APP_URL, nie mit dem Host der Anfrage
            URL::forceRootUrl((string) config('app.url'));
        }

        // Hinter Cloudflare ist request()->ip() die Edge – daher die echte Client-Adresse
        RateLimiter::for('magic-link', fn (Request $request) => Limit::perMinute(10)->by(Cloudflare::clientIp($request)));
        RateLimiter::for('public-ip', fn (Request $request) => Limit::perMinute(30)->by(Cloudflare::clientIp($request)));
    }
}
