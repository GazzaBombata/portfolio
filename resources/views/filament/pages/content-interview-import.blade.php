<x-filament-panels::page>
    @if ($plan === null)
        <form wire:submit="preview">
            {{ $this->form }}

            <div class="mt-6">
                <x-filament::button type="submit" icon="heroicon-m-eye">
                    Mostra anteprima
                </x-filament::button>
            </div>
        </form>
    @else
        @if ($plan['errors'] !== [])
            <x-filament::section heading="Errori" description="Niente viene importato finché il file non è corretto. Chiedi alla chat di correggere questi punti e ricarica il file.">
                <ul class="cii-ul cii-err">
                    @foreach ($plan['errors'] as $e)
                        <li>{{ $e }}</li>
                    @endforeach
                </ul>
            </x-filament::section>
        @endif

        @if ($plan['warnings'] !== [])
            <x-filament::section heading="Da guardare">
                <ul class="cii-ul">
                    @foreach ($plan['warnings'] as $w)
                        <li>{{ $w }}</li>
                    @endforeach
                </ul>
            </x-filament::section>
        @endif

        <x-filament::section heading="Cosa verrà fatto">
            <ul class="cii-ul">
                @foreach ($plan['actions'] as $a)
                    <li>{{ $a }}</li>
                @endforeach
            </ul>
        </x-filament::section>

        <div class="cii-bar">
            @if ($plan['errors'] === [])
                <x-filament::button wire:click="confirm" icon="heroicon-m-check">
                    Conferma importazione
                </x-filament::button>
            @endif
            <x-filament::button color="gray" wire:click="resetPreview">
                Carica un altro file
            </x-filament::button>
        </div>
    @endif

    <style>
        .cii-ul { list-style: disc; padding-left: 1.25rem; font-size: .9rem; }
        .cii-ul li { margin: .25rem 0; }
        .cii-err { color: rgb(220 38 38); }
        .cii-bar { display: flex; gap: .75rem; flex-wrap: wrap; }
    </style>
</x-filament-panels::page>
