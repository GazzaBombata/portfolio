<x-filament-panels::page>
    @php($target = \App\Models\ContentProfile::current()->weekly_target)
    <div class="cc-nav">
        <x-filament::button color="gray" size="sm" wire:click="shift(-4)">Indietro</x-filament::button>
        <x-filament::button color="gray" size="sm" wire:click="$set('offset', 0)">Oggi</x-filament::button>
        <x-filament::button color="gray" size="sm" wire:click="shift(4)">Avanti</x-filament::button>
    </div>

    <div class="cc-grid">
        @foreach (['Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab', 'Dom'] as $g)
            <div class="cc-head">{{ $g }}</div>
        @endforeach
        <div class="cc-head">Uscite</div>

        @foreach ($this->weeks() as $week)
            @foreach ($week['days'] as $day)
                <div @class(['cc-day', 'cc-today' => $day['date']->isToday()])>
                    <div class="cc-date">{{ $day['date']->format('d/m') }}</div>
                    @foreach ($day['posts'] as $post)
                        <a href="{{ $this->editUrl($post) }}" class="cc-post cc-{{ $post->status->value }}" title="{{ $post->title }}">
                            {{ \Illuminate\Support\Str::limit($post->title, 40) }}
                        </a>
                    @endforeach
                </div>
            @endforeach
            <div @class(['cc-total', 'cc-low' => $week['count'] < $target && $week['start']->endOfWeek()->isFuture()])>
                {{ $week['count'] }}
            </div>
        @endforeach
    </div>

    <p class="cc-legend">
        <span class="cc-post cc-published">Pubblicato</span>
        <span class="cc-post cc-scheduled">Programmato</span>
        <span class="cc-post cc-review">In revisione</span>
        <span class="cc-post cc-draft">Bozza</span>
        Le settimane future sotto le {{ $target }} uscite sono evidenziate.
    </p>

    <style>
        .cc-nav { display: flex; gap: .5rem; }
        .cc-grid { display: grid; grid-template-columns: repeat(7, minmax(6.5rem, 1fr)) 4.5rem; gap: 1px; background: rgb(0 0 0 / .08); border-radius: .6rem; overflow: hidden; overflow-x: auto; }
        .cc-head { background: rgb(249 250 251); font-size: .75rem; font-weight: 600; padding: .35rem .5rem; }
        .cc-day, .cc-total { background: white; min-height: 5.5rem; padding: .35rem; display: flex; flex-direction: column; gap: .25rem; }
        .dark .cc-head { background: rgb(255 255 255 / .06); }
        .dark .cc-day, .dark .cc-total { background: rgb(24 24 27); }
        .cc-today { outline: 2px solid var(--primary-500); outline-offset: -2px; }
        .cc-date { font-size: .7rem; opacity: .55; }
        .cc-total { align-items: center; justify-content: center; font-weight: 600; }
        .cc-low { background: rgb(254 243 199); color: rgb(146 64 14); }
        .cc-post { display: inline-block; font-size: .72rem; line-height: 1.25; padding: .15rem .35rem; border-radius: .35rem; border-left: 3px solid; }
        .cc-published { border-color: rgb(22 163 74); background: rgb(22 163 74 / .08); }
        .cc-scheduled { border-color: var(--primary-500); background: color-mix(in oklab, var(--primary-500) 8%, transparent); }
        .cc-review { border-color: rgb(217 119 6); background: rgb(217 119 6 / .08); }
        .cc-draft { border-color: rgb(37 99 235); background: rgb(37 99 235 / .08); }
        .cc-legend { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; font-size: .8rem; opacity: .8; }
    </style>
</x-filament-panels::page>
