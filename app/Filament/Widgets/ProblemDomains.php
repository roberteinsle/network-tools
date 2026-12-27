<?php

namespace App\Filament\Widgets;

use App\Enums\CheckStatus;
use App\Filament\Resources\Domains\DomainResource;
use App\Models\Domain;
use Closure;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Query\Builder as QueryBuilder;

class ProblemDomains extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Domains mit Problemen';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Domain::query()
                ->active()
                ->whereIn('last_status', [CheckStatus::Error, CheckStatus::Warning])
                ->with(['customer', 'latestRun.results'])
                ->select('domains.*')
                ->selectSub(self::countInLatestRun(CheckStatus::Error), 'error_count')
                ->selectSub(self::countInLatestRun(CheckStatus::Warning), 'warning_count')
                ->orderByDesc('error_count')
                ->orderByDesc('warning_count')
                ->orderBy('name'))
            ->description('Rangfolge: zuerst die meisten Fehler, dann die meisten Warnungen – oben anfangen.')
            ->paginated([10, 25])
            ->emptyStateHeading('Alles in Ordnung')
            ->emptyStateDescription('Keine aktive Domain hat Warnungen oder Fehler.')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->recordUrl(fn (Domain $record) => DomainResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('rank')->label('#')->rowIndex(),
                TextColumn::make('name')->label('Domain')->weight('medium')->color('primary'),
                TextColumn::make('customer.name')->label('Kunde')->placeholder('–'),
                TextColumn::make('last_status')->label('Status')->badge(),
                TextColumn::make('error_count')->label('Fehler')->numeric()->color('danger'),
                TextColumn::make('warning_count')->label('Warnungen')->numeric()->color('warning'),
                TextColumn::make('problems')
                    ->label('Befunde')
                    ->state(fn (Domain $record) => $record->latestRun?->results
                        ->filter(fn ($r) => $r->status->isProblem())
                        ->sortByDesc(fn ($r) => $r->status->severity())
                        ->map(fn ($r) => $r->check->getLabel().': '.$r->summary)
                        ->values()
                        ->all() ?? [])
                    ->listWithLineBreaks()
                    ->limitList(3)
                    ->expandableLimitedList()
                    ->wrap(),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Öffnen')
                    ->url(fn (Domain $record) => DomainResource::getUrl('view', ['record' => $record])),
            ]);
    }

    /** Anzahl der Ergebnisse mit diesem Status im letzten Lauf der Domain (wie latestRun: höchste ID). */
    private static function countInLatestRun(CheckStatus $status): Closure
    {
        return fn (QueryBuilder $q) => $q->from('check_results')
            ->selectRaw('count(*)')
            ->where('check_results.status', $status->value)
            ->whereColumn('check_results.domain_id', 'domains.id')
            ->where('check_results.check_run_id', fn (QueryBuilder $run) => $run->from('check_runs')
                ->selectRaw('max(id)')
                ->whereColumn('check_runs.domain_id', 'domains.id'));
    }
}
