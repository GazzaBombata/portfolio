<x-filament-panels::page>
    @php($target = \App\Models\ContentProfile::current()->weekly_target)
    <div class="cb-weeks">
        @foreach ($this->weeks() as $w)
            <span @class(['cb-week', 'cb-week--low' => $w['count'] < $target])>
                Settimana dal {{ $w['label'] }}: <strong>{{ $w['count'] }}</strong> uscite
            </span>
        @endforeach
    </div>

    <div class="cb-board">
        @foreach ($this->columns() as $status => $posts)
            @php($s = \App\Content\PostStatus::from($status))
            <section class="cb-col">
                <header class="cb-col-head">
                    <x-filament::badge :color="$s->color()">{{ $s->label() }}</x-filament::badge>
                    <span class="cb-count">{{ $posts->count() }}</span>
                </header>
                @forelse ($posts as $post)
                    <article class="cb-card" wire:key="post-{{ $post->id }}">
                        <a href="{{ $this->editUrl($post) }}" class="cb-title">{{ $post->title }}</a>
                        <div class="cb-meta">
                            @if ($post->published_at ?? $post->planned_for)
                                {{ ($post->published_at ?? $post->planned_for)->format('d/m H:i') }}
                            @else
                                senza data
                            @endif
                            @foreach ($post->channels as $c)
                                · {{ $c->channel->label() }}
                            @endforeach
                        </div>
                        @if ($s !== \App\Content\PostStatus::Published)
                            <select class="cb-move" aria-label="Sposta in" wire:change="move({{ $post->id }}, $event.target.value)">
                                <option value="">Sposta in…</option>
                                @foreach (\App\Content\PostStatus::cases() as $altro)
                                    @if ($altro !== $s && $altro !== \App\Content\PostStatus::Published)
                                        <option value="{{ $altro->value }}">{{ $altro->label() }}</option>
                                    @endif
                                @endforeach
                            </select>
                        @endif
                    </article>
                @empty
                    <p class="cb-empty">Nessun post</p>
                @endforelse
            </section>
        @endforeach
    </div>

    <style>
        .cb-weeks { display: flex; flex-wrap: wrap; gap: .5rem; }
        .cb-week { font-size: .85rem; padding: .25rem .6rem; border-radius: .5rem; background: var(--gray-100); }
        .cb-week--low { background: rgb(254 243 199); color: rgb(146 64 14); }
        .dark .cb-week { background: rgb(255 255 255 / .06); }
        .dark .cb-week--low { background: rgb(146 64 14 / .35); color: rgb(254 243 199); }
        .cb-board { display: grid; grid-template-columns: repeat(5, minmax(14rem, 1fr)); gap: 1rem; overflow-x: auto; padding-bottom: .5rem; }
        .cb-col { display: flex; flex-direction: column; gap: .5rem; min-width: 14rem; }
        .cb-col-head { display: flex; align-items: center; justify-content: space-between; }
        .cb-count { font-size: .8rem; opacity: .6; }
        .cb-card { border: 1px solid rgb(0 0 0 / .08); border-radius: .6rem; padding: .6rem .7rem; background: white; display: flex; flex-direction: column; gap: .35rem; }
        .dark .cb-card { background: rgb(255 255 255 / .04); border-color: rgb(255 255 255 / .1); }
        .cb-title { font-weight: 600; font-size: .9rem; line-height: 1.3; }
        .cb-title:hover { text-decoration: underline; }
        .cb-meta { font-size: .75rem; opacity: .65; }
        .cb-move { font-size: .75rem; border-radius: .4rem; border: 1px solid rgb(0 0 0 / .12); padding: .15rem .3rem; background: transparent; }
        .cb-empty { font-size: .8rem; opacity: .5; }
        @media (max-width: 40rem) { .cb-board { grid-template-columns: repeat(5, 80vw); } }
    </style>
</x-filament-panels::page>
