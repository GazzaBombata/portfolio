@extends('content.layout')

@section('title', $post->title)
@section('description', \Illuminate\Support\Str::limit(strip_tags($post->publicBody()), 155))

@if ($post->images() !== [])
    @section('image', route('content.archive.image', [$post->slug, 0]))
@endif

@section('content')
    <p class="meta"><a class="more" href="{{ route('content.archive') }}" style="color: inherit">Tutti i post</a> · {{ $post->published_at->format('d/m/Y') }}</p>
    <h1>{{ $post->title }}</h1>
    <article class="post">{{ $post->publicBody() }}</article>

    @foreach ($post->images() as $i => $path)
        <img class="post-image" src="{{ route('content.archive.image', [$post->slug, $i]) }}" alt="" loading="lazy">
    @endforeach

    @if ($post->channels->whereNotNull('url')->isNotEmpty())
        <p class="links">
            @foreach ($post->channels->whereNotNull('url') as $c)
                <a href="{{ $c->url }}" rel="noopener">Leggi su {{ $c->channel->label() }}</a>
            @endforeach
        </p>
    @endif
@endsection
