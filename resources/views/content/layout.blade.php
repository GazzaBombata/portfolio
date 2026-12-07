<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Giorgio Giotto</title>
    <meta name="description" content="@yield('description')">
    <meta property="og:title" content="@yield('title')">
    <meta property="og:description" content="@yield('description')">
    <meta property="og:type" content="article">
    @hasSection('image')
        <meta property="og:image" content="@yield('image')">
    @endif
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/icons/icon-32.png" type="image/png" sizes="32x32">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <meta name="theme-color" content="#1a5490">
    {{-- CSS scritto qui e non con Tailwind: le classi nuove richiederebbero
         una build degli asset, che su questo server non si fa (vedi docs/deploy.md). --}}
    <style>
        :root { --bg: #f6f4f1; --ink: #1c1c1a; --soft: #3d3d3a; --mute: #8a8a84; --accent: #1a5490; --line: rgb(0 0 0 / .08); }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--ink); font: 17px/1.6 ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; -webkit-font-smoothing: antialiased; }
        .wrap { max-width: 46rem; margin: 0 auto; padding: 0 1.5rem; }
        header.top { padding: 3rem 0 1.5rem; display: flex; justify-content: space-between; align-items: baseline; gap: 1rem; flex-wrap: wrap; }
        header.top a { color: var(--ink); text-decoration: none; font-weight: 700; }
        header.top nav a { font-weight: 400; color: var(--mute); margin-left: 1rem; font-size: .9rem; }
        header.top nav a:hover, a.more:hover { color: var(--accent); }
        h1 { font-size: 2rem; line-height: 1.2; letter-spacing: -.01em; margin: 1rem 0 .5rem; }
        h2 { font-size: 1.1rem; margin: 2.5rem 0 .75rem; color: var(--soft); text-transform: capitalize; }
        .lead { color: var(--soft); margin: 0 0 1.5rem; }
        .featured { display: grid; grid-template-columns: repeat(auto-fill, minmax(13rem, 1fr)); gap: .75rem; }
        .card { display: block; background: white; border: 1px solid var(--line); border-radius: .75rem; padding: 1rem; color: inherit; text-decoration: none; }
        .card:hover { border-color: var(--accent); }
        .card strong { display: block; line-height: 1.3; }
        .meta { color: var(--mute); font-size: .85rem; }
        ul.list { list-style: none; padding: 0; margin: 0; }
        ul.list li { padding: .6rem 0; border-bottom: 1px solid var(--line); display: flex; justify-content: space-between; gap: 1rem; }
        ul.list a { color: var(--ink); text-decoration: none; }
        ul.list a:hover { color: var(--accent); }
        article.post { white-space: pre-line; color: var(--soft); }
        img.post-image { display: block; max-width: 100%; height: auto; margin: 1.5rem 0 0; border-radius: .75rem; border: 1px solid var(--line); }
        .card img { display: block; width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .5rem; margin-bottom: .75rem; }
        .links a { color: var(--accent); margin-right: 1rem; }
        footer { padding: 3rem 0; color: var(--mute); font-size: .85rem; }
        @media (max-width: 30rem) { body { font-size: 16px; } ul.list li { flex-direction: column; gap: 0; } }
    </style>
</head>
<body>
<div class="wrap">
    <header class="top">
        <a href="/">Giorgio Giotto</a>
        <nav>
            <a href="{{ route('content.archive') }}">Post</a>
            <a href="https://pmitlogisticatrasporti.substack.com/" rel="noopener">Newsletter</a>
            <a href="https://www.linkedin.com/in/giorgiogiotto/" rel="noopener">LinkedIn</a>
        </nav>
    </header>
    @yield('content')
    <footer>Giorgio Giotto · IT Project Manager · Founder di G8 Labs</footer>
</div>
</body>
</html>
