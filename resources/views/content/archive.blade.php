@extends('content.layout')

@section('title', 'Post e newsletter')
@section('description', 'I post pubblicati su LinkedIn e Substack sulla digitalizzazione di logistica e trasporti.')

@section('content')
    <h1>Post e newsletter</h1>
    <p class="lead">Quello che ho pubblicato su LinkedIn e nella newsletter sulla digitalizzazione di logistica e trasporti: {{ $total }} post.</p>

    @if ($featured->isNotEmpty())
        <h2>I più letti</h2>
        <div class="featured">
            @foreach ($featured as $post)
                <a class="card" href="{{ route('content.archive.show', $post->slug) }}">
                    @if ($post->images() !== [])
                        <img src="{{ route('content.archive.image', [$post->slug, 0]) }}" alt="" loading="lazy">
                    @endif
                    <strong>{{ $post->title }}</strong>
                    <span class="meta">{{ $post->published_at->format('d/m/Y') }} · {{ number_format($post->latestImpressions(), 0, ',', '.') }} impressioni</span>
                </a>
            @endforeach
        </div>
    @endif

    @foreach ($byMonth as $mese => $posts)
        <h2>{{ $mese }}</h2>
        <ul class="list">
            @foreach ($posts as $post)
                <li>
                    <a href="{{ route('content.archive.show', $post->slug) }}">{{ $post->title }}</a>
                    <span class="meta">{{ $post->published_at->format('d/m') }} · {{ $post->channels->whereNotNull('url')->map(fn ($c) => $c->channel->label())->implode(', ') }}</span>
                </li>
            @endforeach
        </ul>
    @endforeach
@endsection
