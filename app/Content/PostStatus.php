<?php

namespace App\Content;

/**
 * Gli stati di un post.
 *
 * Sei invece dei dieci della board Notion. «Da approvare» e «Da ricontrollare»
 * non hanno mai voluto dire cose diverse, e nemmeno «Pronto» e «Programmato»:
 * due nomi per la stessa cosa fanno solo discutere su dove mettere una scheda.
 */
enum PostStatus: string
{
    case Idea = 'idea';
    case Draft = 'draft';
    case Review = 'review';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Discarded = 'discarded';

    public function label(): string
    {
        return match ($this) {
            self::Idea => 'Idea',
            self::Draft => 'Bozza',
            self::Review => 'In revisione',
            self::Scheduled => 'Programmato',
            self::Published => 'Pubblicato',
            self::Discarded => 'Scartato',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Idea => 'gray',
            self::Draft => 'info',
            self::Review => 'warning',
            self::Scheduled => 'primary',
            self::Published => 'success',
            self::Discarded => 'danger',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s): array => [$s->value => $s->label()])->all();
    }

    /**
     * Lo stato della board Notion tradotto in quello di qui.
     *
     * «Asset Created» era lo stato dei pubblicati: «Posted» non è mai stato
     * usato. Una scheda senza stato è un'idea se non ha un link, un post
     * pubblicato se ce l'ha.
     */
    public static function fromNotion(?string $notion, bool $hasUrl): self
    {
        return match (trim((string) $notion)) {
            'Backlog' => self::Idea,
            'Draft' => self::Draft,
            'To approve', 'To double-check' => self::Review,
            'Ready to post', 'Scheduled' => self::Scheduled,
            'Posted', 'Asset Created' => self::Published,
            'Archive', 'Garage' => self::Discarded,
            default => $hasUrl ? self::Published : self::Idea,
        };
    }
}
