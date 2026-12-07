<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\ContentPost;
use App\Models\ContentProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * L'archivio pubblico dei post: in alto quelli con più impressioni, sotto tutti.
 *
 * Le pagine pubbliche non hanno un utente, e i post si leggono solo nel nome
 * di qualcuno: l'archivio impersona chi lo possiede (la spunta «Archivio
 * pubblico» nel Profilo editoriale) per la durata della richiesta, con lo
 * stesso filtro che vale nel pannello.
 */
class ArchiveController extends Controller
{
    public function index(): Response
    {
        return $this->asOwner(function (): View {
            $posts = $this->published()->with(['channels', 'metrics'])->orderByDesc('published_at')->get();

            $inEvidenza = $posts
                ->filter(fn (ContentPost $p): bool => $p->latestImpressions() !== null)
                ->sortByDesc(fn (ContentPost $p): int => $p->latestImpressions())
                ->take(ContentProfile::current()->archive_featured)
                ->values();

            return view('content.archive', [
                'featured' => $inEvidenza,
                'byMonth' => $posts->groupBy(fn (ContentPost $p): string => $p->published_at->translatedFormat('F Y')),
                'total' => $posts->count(),
            ]);
        });
    }

    public function show(string $slug): Response
    {
        return $this->asOwner(fn (): View => view('content.post', [
            'post' => $this->published()->with('channels')->where('slug', $slug)->firstOrFail(),
        ]));
    }

    private function published(): Builder
    {
        return ContentPost::query()->published()->where('is_public', true)->whereNotNull('published_at')->whereNotNull('body');
    }

    /** @param callable(): View $render */
    private function asOwner(callable $render): Response
    {
        $owner = ContentProfile::archiveOwner();

        abort_if($owner === null, 404);

        // Si imposta solo per questa richiesta e si toglie subito: la pagina è
        // pubblica, e chi la guarda non deve risultare autenticato.
        Auth::setUser($owner);

        try {
            // Si rende qui dentro: fuori, senza utente, le relazioni non caricate tornerebbero vuote.
            return response($render()->render());
        } finally {
            Auth::forgetGuards();
        }
    }
}
