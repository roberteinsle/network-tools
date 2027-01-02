@php
    /** @var array{status: ?\App\Enums\CheckStatus, errors: int, warnings: int, checking: bool, progress: ?array{done: int, total: int}} $state */
    $state = $getState();
    $status = $state['status'];
    $color = $status?->getColor() ?? 'gray';
@endphp

<style>
    .nt-status { display: flex; align-items: center; gap: 0.75rem; --nt-status-color: var(--nt-status-light); }
    .dark .nt-status { --nt-status-color: var(--nt-status-dark); }
    .nt-status-icon { width: 2.75rem; height: 2.75rem; flex-shrink: 0; color: var(--nt-status-color); }
    .nt-status-label { font-size: 1.875rem; font-weight: 700; line-height: 1.15; color: var(--nt-status-color); }
    .nt-status-checking { display: flex; align-items: center; gap: 0.5rem; margin-top: 0.75rem; font-weight: 600; }
    .nt-status-checking svg { width: 1.25rem; height: 1.25rem; flex-shrink: 0; }
    .nt-status-progress { margin-top: 0.5rem; max-width: 24rem; font-size: 0.875rem; font-variant-numeric: tabular-nums; }
    .nt-status-bar { height: 0.5rem; margin-top: 0.375rem; border-radius: 999px; overflow: hidden; background: rgb(127 127 127 / 0.25); }
    .nt-status-bar > div { height: 100%; border-radius: inherit; background: var(--primary-600); transition: width 0.3s ease-out; }
    @media (prefers-reduced-motion: reduce) { .nt-status-bar > div { transition: none; } }
    .nt-status-counts { margin-top: 0.125rem; font-size: 1rem; }
</style>

<div class="nt-status" style="--nt-status-light: var(--{{ $color }}-700); --nt-status-dark: var(--{{ $color }}-400)">
    <x-filament::icon :icon="$status?->getIcon() ?? 'heroicon-o-clock'" class="nt-status-icon" />
    <div>
        <div class="nt-status-label">{{ $status?->getLabel() ?? 'Noch nicht geprüft' }}</div>
        @if ($status)
            <div class="nt-status-counts">{{ $state['errors'] }} Fehler · {{ $state['warnings'] }} {{ $state['warnings'] === 1 ? 'Warnung' : 'Warnungen' }}</div>
        @endif
    </div>
</div>

<div role="status">
    @if ($state['checking'])
        <div class="nt-status-checking" wire:poll.3s="refreshCheck">
            <x-filament::loading-indicator />
            <span>Prüfung läuft … Das Ergebnis erscheint hier von selbst.</span>
        </div>
    @endif
</div>

{{-- Außerhalb von role="status", damit Screenreader nicht jeden Schritt ansagen --}}
@if ($state['checking'] && $state['progress'])
    @php(['done' => $done, 'total' => $total] = $state['progress'])
    <div class="nt-status-progress">
        {{ $done }} von {{ $total }} Prüfungen erledigt
        <div class="nt-status-bar" role="progressbar" aria-label="Fortschritt der Prüfung" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $done }}">
            <div style="width: {{ $total > 0 ? round($done / $total * 100) : 0 }}%"></div>
        </div>
    </div>
@endif
