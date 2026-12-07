<?php

namespace App\Http\Controllers;

use App\Models\ContentPost;
use App\Models\ContentProfile;
use App\Models\PressArticle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * La homepage, con i post dell'archivio e gli articoli firmati sulle testate.
 *
 * I post si leggono nel nome di chi possiede l'archivio, come in
 * Content\ArchiveController. A differenza dell'archivio, qui un archivio
 * spento non è un 404: la homepage resta, e la sezione dei post sparisce.
 */
class HomeController extends Controller
{
    /** Quanti post stanno in primo piano e quanti fra gli ultimi. */
    private const FEATURED = 3;

    private const LATEST = 5;

    public function __invoke(): View
    {
        return view('welcome', $this->posts());
    }

    /** @return array{featured: Collection<int, ContentPost>, latest: Collection<int, ContentPost>, total: int, articles: Collection<int, PressArticle>} */
    private function posts(): array
    {
        $vuoto = ['featured' => collect(), 'latest' => collect(), 'total' => 0, 'articles' => collect()];
        $owner = ContentProfile::archiveOwner();

        if ($owner === null) {
            return $vuoto;
        }

        // Solo per la durata della lettura: chi guarda la homepage non deve
        // risultare autenticato.
        Auth::setUser($owner);

        try {
            $posts = ContentPost::query()->published()
                ->where('is_public', true)->whereNotNull('published_at')->whereNotNull('body')
                ->with(['channels', 'metrics'])
                ->orderByDesc('published_at')
                ->get();

            $inEvidenza = $posts
                ->filter(fn (ContentPost $p): bool => $p->latestImpressions() !== null)
                ->sortByDesc(fn (ContentPost $p): int => $p->latestImpressions())
                ->take(self::FEATURED)
                ->values();

            // Gli ultimi escludono quelli già in primo piano: la stessa riga due
            // volte nella stessa sezione sembra un errore.
            $ultimi = $posts->reject(fn (ContentPost $p): bool => $inEvidenza->contains('id', $p->id))
                ->take(self::LATEST)
                ->values();

            // Le etichette dei canali si calcolano qui, finché l'utente c'è.
            foreach ($inEvidenza->concat($ultimi) as $post) {
                $post->setAttribute('channel_labels', $post->channels->whereNotNull('url')->map(fn ($c) => $c->channel->label())->unique()->implode(', '));
                $post->setAttribute('impressions', $post->latestImpressions());
            }

            return [
                'featured' => $inEvidenza,
                'latest' => $ultimi,
                'total' => $posts->count(),
                'articles' => PressArticle::query()->orderByDesc('published_at')->get(),
            ];
        } finally {
            Auth::forgetGuards();
        }
    }
}
