<?php

namespace App\Providers;

use App\Support\Cloudflare;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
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

        // Mails zeigen Werte aus fremdem DNS: keine Links oder Bilder daraus machen
        Markdown::withSecuredEncoding();

        // Hinter Cloudflare ist request()->ip() die Edge – daher die echte Client-Adresse
        RateLimiter::for('magic-link', fn (Request $request) => Limit::perMinute(10)->by(Cloudflare::clientIp($request)));
        RateLimiter::for('passkeys', fn (Request $request) => Limit::perMinute(6)->by($request->user()?->getAuthIdentifier() ?? Cloudflare::clientIp($request)));
        RateLimiter::for('public-ip', fn (Request $request) => Limit::perMinute(30)->by(Cloudflare::clientIp($request)));
    }
}
