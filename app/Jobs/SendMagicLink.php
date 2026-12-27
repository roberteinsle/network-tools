<?php

namespace App\Jobs;

use App\Services\Auth\MagicLink;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Läuft nach der Antwort im Web-Prozess (dispatchAfterResponse), nicht in der Queue: Dort könnte
 * der Link minutenlang hinter Domain-Prüfungen warten. So verrät die Antwortzeit nicht, ob es
 * ein Konto gibt.
 */
class SendMagicLink
{
    use Dispatchable;

    public function __construct(public string $email) {}

    public function handle(MagicLink $magic): void
    {
        $magic->send($this->email);
    }
}
