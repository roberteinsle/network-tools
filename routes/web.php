<?php

use App\Http\Controllers\Auth\MagicLoginController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\PublicIpController;
use Illuminate\Support\Facades\Route;

// Öffentliche IP-Info (eigene Adresse, ohne Login); das Backend liegt unter /admin
Route::get('/', PublicIpController::class)->middleware('throttle:public-ip')->name('public-ip');
Route::get('/datenschutz', PrivacyController::class)->name('privacy');

Route::middleware(['guest', 'signed', 'throttle:magic-link'])->group(function () {
    Route::get('/login/magic/{token}', [MagicLoginController::class, 'show'])->name('magic-login.show');
    Route::post('/login/magic/{token}', [MagicLoginController::class, 'store'])->name('magic-login.store');
});

// Frühere Adresse des DNS-Lookups (jetzt Werkzeug „IP“)
Route::get('/admin/dns-lookup', fn () => redirect('/admin/tools/ip'.(request()->filled('host') ? '?q='.urlencode((string) request()->query('host')) : '')));
