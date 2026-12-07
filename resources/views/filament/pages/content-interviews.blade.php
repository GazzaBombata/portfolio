<x-filament-panels::page>
    <p class="ci-hint">
        L'intervista si avvia dalla chat <a href="{{ \App\Filament\Pages\ContentAssistant::getUrl() }}">Editor contenuti</a>, scrivendo per esempio «facciamo l'intervista di questa settimana».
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

            <p class="ci-small">
                Spunti da Personal Ticketing: {{ $i->sources->where('kind', 'personal_ticketing')->count() }}
                @if ($i->digest_status === 'failed')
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
    </style>
</x-filament-panels::page>
