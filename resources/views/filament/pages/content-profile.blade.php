<x-filament-panels::page>
    <x-filament::section heading="Collegamenti">
        <dl class="cp-list">
            <dt>LinkedIn</dt>
            <dd>
                @if ($account = $this->linkedInAccount())
                    Collegato come <strong>{{ $account->name }}</strong>
                    @if ($account->expires_at)
                        · scade il {{ $account->expires_at->format('d/m/Y') }}
                    @endif
                    @if ($account->isExpired())
                        <x-filament::badge color="danger">scaduto</x-filament::badge>
                    @endif
                    <span class="cp-actions">
                        <x-filament::button size="xs" color="gray" tag="a" :href="route('content.linkedin.connect')">Ricollega</x-filament::button>
                        <x-filament::button size="xs" color="danger" wire:click="disconnectLinkedIn">Scollega</x-filament::button>
                    </span>
                @elseif ($this->linkedInConfigured())
                    Non collegato.
                    <x-filament::button size="xs" tag="a" :href="route('content.linkedin.connect')">Collega LinkedIn</x-filament::button>
                @else
                    Non configurato: servono LINKEDIN_CLIENT_ID e LINKEDIN_CLIENT_SECRET nell'Environment del server.
                @endif
            </dd>
            <dt>Personal Ticketing</dt>
            <dd>
                @if ($this->personalTicketingConfigured())
                    Configurato: l'intervista chiede il digest degli spunti all'avvio.
                    <span class="cp-actions">
                        <x-filament::button size="xs" color="danger" wire:click="forgetPersonalTicketingToken">Rimuovi token</x-filament::button>
                    </span>
                @else
                    Non configurato: indirizzo e token si impostano qui sotto. L'intervista funziona anche senza.
                @endif
            </dd>
        </dl>
    </x-filament::section>

    <form wire:submit="save" class="cp-form">
        {{ $this->form }}
        <div><x-filament::button type="submit">Salva</x-filament::button></div>
    </form>

    <style>
        .cp-list { display: grid; grid-template-columns: 10rem 1fr; gap: .6rem 1rem; font-size: .9rem; }
        .cp-list dt { font-weight: 600; }
        .cp-actions { display: inline-flex; gap: .4rem; margin-left: .5rem; }
        .cp-form { display: flex; flex-direction: column; gap: 1rem; }
        @media (max-width: 40rem) { .cp-list { grid-template-columns: 1fr; } }
    </style>
</x-filament-panels::page>
