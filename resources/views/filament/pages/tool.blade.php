<x-filament-panels::page>
    <form wire:submit="lookup">
        {{ $this->form }}

        <div style="margin-top: 1rem">
            <x-filament::button type="submit" icon="heroicon-o-magnifying-glass" wire:target="lookup">
                <span wire:loading.remove wire:target="lookup">Abfragen</span>
                <span wire:loading wire:target="lookup">Frage ab …</span>
            </x-filament::button>
        </div>
    </form>

    {{-- Hier statt beim Ergebnis: Livewire führt nachgeladene Skripte nicht aus --}}
    @if ($this->getTool() === \App\Enums\DnsTool::IpInfo)
        @vite('resources/js/ip-map.js')
    @endif

    <div role="status">
        @if ($loadOnOpen)
            <div wire:init="loadOpened" wire:loading.remove wire:target="lookup" wire:key="tool-opening">
                @include('filament.pages.partials.tool-loading')
            </div>
        @endif
        <div wire:loading wire:target="lookup" wire:key="tool-loading">
            @include('filament.pages.partials.tool-loading')
        </div>
    </div>

    {{-- Das alte Ergebnis soll nicht unter einer neuen Eingabe stehen bleiben --}}
    <div wire:loading.remove wire:target="lookup" wire:key="tool-result">
        @if ($result && $result['type'] === 'ip-info')
            @include('filament.pages.partials.ip-info', ['result' => $result, 'connection' => $connection])
        @elseif ($result)
            {{ $this->resultInfolist }}
        @endif
    </div>
</x-filament-panels::page>
