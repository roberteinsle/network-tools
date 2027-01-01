<?php

namespace App\Jobs;

use App\Models\Domain;
use App\Services\DomainChecker;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class CheckDomainJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public int $uniqueFor = 600;

    public function __construct(public Domain $domain, public string $trigger = 'schedule') {}

    public function uniqueId(): string
    {
        return (string) $this->domain->id;
    }

    /** Wartet oder läuft gerade eine Prüfung dieser Domain? Erkennbar an der Sperre aus ShouldBeUnique. */
    public static function isPending(Domain $domain): bool
    {
        return Cache::lock(UniqueLock::getKey(new self($domain)))->isLocked();
    }

    public function handle(DomainChecker $checker): void
    {
        $checker->run($this->domain, $this->trigger);
    }
}
