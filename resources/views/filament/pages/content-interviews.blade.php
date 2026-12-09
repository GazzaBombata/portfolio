<x-filament-panels::page>
    @if ($this->openInterview()?->digest_status === 'pending')
        <div wire:poll.20s></div>
    @endif

    <p class="ci-hint">
        L'intervista si fa in due modi. Dalla chat <a href="{{ \App\Filament\Pages\ContentAssistant::getUrl() }}">Editor contenuti</a>, scrivendo per esempio «facciamo l'intervista di questa settimana». Oppure fuori dal sito: «Prepara intervista esterna», poi «Scarica pacchetto» e caricalo su ChatGPT o Claude; a fine intervista la chat crea un file JSON da riportare con «Importa risultato».
    </p>

    @forelse ($this->interviews() as $i)
        <x-filament::section :heading="'Intervista del '.$i->started_at->format('d/m/Y')" :description="'Periodo dal '.$i->since->format('d/m/Y').($i->finished_at ? '' : ' · ancora aperta')">
            @if ($i->summary)
                <p>{{ $i->summary }}</p>
            @endif

            @if ($i->commitments)
                <h4 class="ci-h">Impegni</h4>
                <ul class="ci-ul">
                    @foreach ($i->commitments as $c)
                        <li>{{ $c }}</li>
                    @endforeach
                </ul>
            @endif

            <h4 class="ci-h">Idee nate ({{ $i->posts->count() }})</h4>
            <ul class="ci-ul">
                @foreach ($i->posts as $p)
                    <li><a href="{{ \App\Filament\Resources\ContentPosts\ContentPostResource::getUrl('edit', ['record' => $p]) }}">{{ $p->title }}</a> · {{ $p->status->label() }}</li>
                @endforeach
            </ul>

            @php($spunti = $i->sources->where('kind', 'personal_ticketing'))
            @if ($spunti->isNotEmpty())
                <h4 class="ci-h">Spunti da Personal Ticketing ({{ $spunti->count() }})</h4>
                @foreach ($spunti as $s)
                    <details class="ci-spunto">
                        <summary>
                            <strong>{{ $s->title }}</strong>
                            @if (filled($s->payload['pillar'] ?? null))
                                <span class="ci-small">· {{ $s->payload['pillar'] }}</span>
                            @endif
                        </summary>
                        @if ($s->excerpt)
                            <p class="ci-tesi">{{ $s->excerpt }}</p>
                        @endif
                        @if (filled($s->payload['dossier'] ?? null))
                            {{-- Scritta dal modello in Personal Ticketing: l'HTML si mostra come testo. --}}
                            <div class="ci-scheda">{!! \Illuminate\Support\Str::markdown((string) $s->payload['dossier'], ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}</div>
                        @else
                            <p class="ci-small">Scheda non disponibile.</p>
                        @endif
                    </details>
                @endforeach
            @endif

            <p class="ci-small">
                Spunti da Personal Ticketing: {{ $spunti->count() }}
                @if ($i->digest_status === 'pending')
                    · in preparazione, arrivano fra qualche minuto
                @elseif ($i->digest_status === 'failed')
                    · digest non riuscito: {{ $i->digest_error }}
                @elseif ($i->digest_status === 'skipped')
                    · non configurato
                @endif
            </p>
        </x-filament::section>
    @empty
        <x-filament::section>Nessuna intervista ancora.</x-filament::section>
    @endforelse

    <style>
        .ci-hint { font-size: .9rem; opacity: .8; }
        .ci-hint a, .ci-ul a { text-decoration: underline; }
        .ci-h { font-weight: 600; font-size: .85rem; margin-top: .75rem; }
        .ci-ul { list-style: disc; padding-left: 1.25rem; font-size: .9rem; }
        .ci-small { font-size: .8rem; opacity: .65; margin-top: .75rem; }
        .ci-spunto { border-top: 1px solid rgb(0 0 0 / .08); padding: .5rem 0; font-size: .9rem; }
        .ci-spunto summary { cursor: pointer; }
        .ci-tesi { margin: .5rem 0; font-style: italic; }
        .ci-scheda { overflow-wrap: anywhere; }
        .ci-scheda h2 { font-weight: 600; font-size: .9rem; margin-top: .75rem; }
        .ci-scheda ul { list-style: disc; padding-left: 1.25rem; }
        .ci-scheda p { margin: .35rem 0; }
    </style>
</x-filament-panels::page>
