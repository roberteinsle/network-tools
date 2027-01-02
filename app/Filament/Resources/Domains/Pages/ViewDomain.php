<?php

namespace App\Filament\Resources\Domains\Pages;

use App\Filament\Resources\Domains\DomainResource;
use App\Jobs\CheckDomainJob;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Livewire\Attributes\Locked;

class ViewDomain extends ViewRecord
{
    public const CHECK_FINISHED = 'domain-check-finished';

    protected static string $resource = DomainResource::class;

    /** Eine Prüfung wartet oder läuft; die Seite fragt dann regelmäßig nach (refreshCheck). */
    #[Locked]
    public bool $checking = false;

    /** @var array{done: int, total: int}|null Fortschritt der laufenden Prüfung, null solange sie noch wartet */
    #[Locked]
    public ?array $progress = null;

    /** Letzter Prüflauf vor der laufenden Prüfung, um danach ein neues Ergebnis zu erkennen. */
    #[Locked]
    public ?int $previousRunId = null;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        // Auch nach dem Anlegen, nach Neuladen und bei geplanten Prüfungen
        $this->previousRunId = $this->latestRunId();
        $this->checking = CheckDomainJob::isPending($this->record);
        $this->progress = $this->checking ? CheckDomainJob::progress($this->record) : null;
    }

    public function startCheck(): void
    {
        // Läuft schon eine Prüfung, wird auf sie gewartet: dispatch() tut dann nichts
        $this->previousRunId = $this->latestRunId();
        $this->checking = true;
        CheckDomainJob::dispatch($this->record, 'manual');
        $this->progress = CheckDomainJob::progress($this->record);
    }

    public function refreshCheck(): void
    {
        if (! $this->checking) {
            return;
        }
        if (CheckDomainJob::isPending($this->record)) {
            $progress = CheckDomainJob::progress($this->record);
            if ($progress === $this->progress) {
                $this->skipRender();
            }
            $this->progress = $progress;

            return;
        }

        $this->checking = false;
        $this->progress = null;
        $this->record->refresh();

        // Beim Öffnen der Seite kann der Lauf schon gespeichert sein, während die Alarm-Mail noch rausgeht
        $justChecked = $this->record->last_checked_at?->gt(now()->subMinute()) ?? false;
        if ($this->latestRunId() === $this->previousRunId && ! $justChecked) {
            Notification::make()
                ->title('Prüfung ohne Ergebnis beendet')
                ->body('Bitte später noch einmal versuchen. Bleibt es dabei, hilft das Protokoll des Workers.')
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        $this->dispatch(self::CHECK_FINISHED);
        Notification::make()
            ->title('Prüfung abgeschlossen')
            ->body('Status: '.$this->record->last_status->getLabel())
            ->success()
            ->send();
    }

    private function latestRunId(): ?int
    {
        return $this->record->checkRuns()->max('id');
    }

    protected function getHeaderActions(): array
    {
        return [
            DomainResource::checkNowAction()
                ->color('primary')
                ->label(fn () => $this->checking ? 'Prüfung läuft …' : 'Jetzt prüfen')
                ->disabled(fn () => $this->checking)
                ->action(fn () => $this->startCheck()),
            EditAction::make()->color('gray'),
        ];
    }
}
