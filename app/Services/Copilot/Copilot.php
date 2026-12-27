<?php

namespace App\Services\Copilot;

use App\Models\AiModel;
use App\Services\Ai\AiException;
use App\Services\Ai\AiProviderRegistry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/** Holt Empfehlungen zu Prüfergebnissen beim gewählten KI-Modell; gleiche Anfragen kommen aus dem Cache. */
class Copilot
{
    public const CACHE_DAYS = 7;

    /** Höchstens so viele Anfragen an KI-Anbieter in 24 Stunden (alle Benutzer zusammen, ohne Antworten aus dem Cache). */
    public const MAX_PER_DAY = 100;

    private const LIMIT_KEY = 'copilot-requests:day';

    public function __construct(private readonly AiProviderRegistry $providers) {}

    /** @param list<array> $results */
    public function recommend(AiModel $model, string $domain, array $results, ?string $check = null, bool $fresh = false, array $context = []): string
    {
        $system = CopilotPrompt::system();
        $prompt = CopilotPrompt::user($domain, $results, $check, $context);
        $key = 'copilot:'.hash('sha256', implode('|', [$model->id, $model->provider->value, $model->model, $model->updated_at, $system, $prompt]));

        if (! $fresh && ($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        if (RateLimiter::tooManyAttempts(self::LIMIT_KEY, self::MAX_PER_DAY)) {
            throw new AiException('Tageslimit von '.self::MAX_PER_DAY.' KI-Anfragen erreicht – bitte später erneut versuchen.');
        }
        RateLimiter::hit(self::LIMIT_KEY, 86400);

        $answer = $this->providers->complete($model, $system, $prompt);
        Cache::put($key, $answer, now()->addDays(self::CACHE_DAYS));

        return $answer;
    }
}
