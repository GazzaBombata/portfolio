<?php

namespace App\Content;

use App\Models\ContentPost;
use App\Models\ContentPostChannel;
use App\Models\ContentProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;

/**
 * Abbina le uscite della newsletter Substack ai post della board.
 *
 * Substack non ha un'API per pubblicare, ma il feed RSS è pubblico: da lì si
 * ricavano link e data senza doverli copiare a mano. L'abbinamento è per
 * titolo, perché il titolo della newsletter è quasi sempre quello della
 * scheda; quello che non si abbina si elenca, non si indovina.
 */
class SubstackFeed
{
    /** @return array{matched: array<int, string>, unmatched: array<int, string>} */
    public function sync(): array
    {
        $feed = ContentProfile::current()->substack_feed_url;

        if (blank($feed)) {
            throw new RuntimeException('Manca l\'indirizzo del feed Substack nel Profilo editoriale.');
        }

        $risposta = Http::timeout(20)->get($feed);

        if (! $risposta->successful()) {
            throw new RuntimeException('Il feed di Substack ha risposto '.$risposta->status().'.');
        }

        $xml = new SimpleXMLElement($risposta->body());
        $esito = ['matched' => [], 'unmatched' => []];

        foreach ($xml->channel->item as $item) {
            $titolo = trim((string) $item->title);
            $link = trim((string) $item->link);
            $data = CarbonImmutable::parse((string) $item->pubDate);

            $gia = ContentPostChannel::query()->where('channel', Channel::SubstackNewsletter)->where('url', $link)->exists();

            if ($gia) {
                continue;
            }

            $post = $this->match($titolo);

            if ($post === null) {
                $esito['unmatched'][] = $titolo;

                continue;
            }

            $post->channels()->updateOrCreate(['channel' => Channel::SubstackNewsletter], [
                'user_id' => $post->user_id,
                'url' => $link,
                'published_at' => $data,
            ]);

            if ($post->status !== PostStatus::Published) {
                $post->update(['status' => PostStatus::Published, 'published_at' => $post->published_at ?? $data]);
            }

            $esito['matched'][] = $titolo;
        }

        return $esito;
    }

    private function match(string $titolo): ?ContentPost
    {
        $chiave = Str::slug($titolo);

        $candidati = ContentPost::query()
            ->where(fn ($q) => $q->whereHas('channels', fn ($c) => $c->where('channel', Channel::SubstackNewsletter)->whereNull('url'))
                ->orWhereIn('status', [PostStatus::Review, PostStatus::Scheduled]))
            ->get();

        return $candidati->first(fn (ContentPost $p): bool => Str::slug($p->title) === $chiave)
            ?? $candidati->first(function (ContentPost $p) use ($chiave): bool {
                similar_text(Str::slug($p->title), $chiave, $percento);

                return $percento >= 80;
            });
    }
}
