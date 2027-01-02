<x-filament-panels::page>
    <form wire:submit="save">
        {{ $this->form }}

        <div style="margin-top: 1.5rem">
            <x-filament::button type="submit" wire:target="save">
                <span wire:loading.remove wire:target="save">Speichern</span>
                <span wire:loading wire:target="save">Speichert …</span>
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
