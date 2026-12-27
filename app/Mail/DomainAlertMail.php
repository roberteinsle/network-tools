<?php

namespace App\Mail;

use App\Enums\CheckStatus;
use App\Enums\CheckType;
use App\Filament\Resources\Domains\DomainResource;
use App\Models\CheckRun;
use App\Models\Domain;
use App\Services\ChangeDetector;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

class DomainAlertMail extends Mailable
{
    use Queueable;

    public function __construct(
        public Domain $domain,
        public CheckRun $run,
        public array $changes,
        public bool $initial = false,
    ) {}

    public function envelope(): Envelope
    {
        $worse = collect($this->changes)->where('kind', 'worse')->count();
        $total = count($this->changes);
        $prefix = $this->run->status->emoji();

        $subject = match (true) {
            $this->initial => "Erstprüfung {$this->domain->name}: {$this->run->status->getLabel()}",
            $worse > 0 => "{$this->domain->name}: ".($worse === 1 ? '1 neues Problem' : "{$worse} neue Probleme"),
            default => "{$this->domain->name}: ".($total === 1 ? '1 Änderung' : "{$total} Änderungen"),
        };

        return new Envelope(subject: "{$prefix} {$subject}");
    }

    public function content(): Content
    {
        $changes = array_map(fn ($c) => [
            'label' => CheckType::from($c['check'])->getLabel(),
            'kind' => ChangeDetector::kindLabel($c['kind']),
            'from' => $c['from'] ? CheckStatus::from($c['from']) : null,
            'to' => CheckStatus::from($c['to']),
            'from_summary' => self::line($c['from_summary']),
            'to_summary' => self::line($c['to_summary']),
        ], $this->changes);

        $problems = $this->run->results
            ->filter(fn ($r) => $r->status->isProblem())
            ->map(fn ($r) => ['label' => $r->check->getLabel(), 'status' => $r->status, 'summary' => self::line($r->summary)])
            ->values()
            ->all();

        // Erklärt einen Gesamtstatus „Nicht prüfbar“ ohne offene Probleme
        $unknown = $this->run->results
            ->filter(fn ($r) => $r->status === CheckStatus::Unknown)
            ->map(fn ($r) => ['label' => $r->check->getLabel(), 'summary' => self::line($r->summary)])
            ->values()
            ->all();

        return new Content(markdown: 'mail.domain-alert', with: [
            'changeRows' => $changes,
            'problems' => $problems,
            'unknown' => $unknown,
            'url' => DomainResource::getUrl('view', ['record' => $this->domain], panel: 'admin'),
        ]);
    }

    /** Eine Zeile: Umbrüche in fremden DNS-Werten könnten sonst eigene Absätze oder Überschriften bilden. */
    private static function line(?string $text): string
    {
        return Str::squish((string) $text);
    }
}
