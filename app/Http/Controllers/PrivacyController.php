<?php

namespace App\Http\Controllers;

use App\Models\AiModel;
use App\Models\AppSetting;
use Symfony\Component\HttpFoundation\Response;

/**
 * Öffentliche Datenschutzerklärung (/datenschutz). Der Text beschreibt, was die App tut; die Angaben
 * zum Betreiber kommen aus den Einstellungen. Fehlen sie, gibt es die Seite nicht (404) und keine Links.
 * Neue Dienste, die personenbezogene Daten erhalten, gehören in resources/views/public/privacy.blade.php.
 */
class PrivacyController extends Controller
{
    public function __invoke(): Response
    {
        $settings = AppSetting::current();
        abort_unless($settings->privacyConfigured(), 404);

        return response()
            ->view('public.privacy', [
                'settings' => $settings,
                'aiProviders' => AiModel::query()->active()->get()
                    ->map(fn (AiModel $model) => $model->provider->shortLabel())
                    ->unique()->sort()->values()->all(),
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
