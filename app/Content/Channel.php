<?php

namespace App\Content;

/** Dove esce un post. Sono i quattro canali davvero usati con Scaling Tales. */
enum Channel: string
{
    case LinkedInPost = 'linkedin_post';
    case LinkedInArticle = 'linkedin_article';
    case SubstackNewsletter = 'substack_newsletter';
    case SubstackNote = 'substack_note';

    public function label(): string
    {
        return match ($this) {
            self::LinkedInPost => 'LinkedIn post',
            self::LinkedInArticle => 'LinkedIn articolo',
            self::SubstackNewsletter => 'Substack newsletter',
            self::SubstackNote => 'Substack Notes',
        };
    }

    /** Solo i post LinkedIn hanno un'API pubblica per pubblicare. */
    public function canAutoPublish(): bool
    {
        return $this === self::LinkedInPost;
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c): array => [$c->value => $c->label()])->all();
    }

    public static function fromNotion(string $platform): ?self
    {
        $p = mb_strtolower($platform);

        return match (true) {
            str_contains($p, 'linkedin article') => self::LinkedInArticle,
            str_contains($p, 'linkedin') => self::LinkedInPost,
            str_contains($p, 'substack notes') => self::SubstackNote,
            str_contains($p, 'substack') => self::SubstackNewsletter,
            default => null,
        };
    }

    /** Il canale di un link già pubblicato, quando la scheda non lo dice. */
    public static function fromUrl(string $url): ?self
    {
        return match (true) {
            str_contains($url, '/pulse/') => self::LinkedInArticle,
            str_contains($url, 'linkedin.com'), str_contains($url, 'lnkd.in') => self::LinkedInPost,
            str_contains($url, 'substack.com/@') && str_contains($url, '/note/') => self::SubstackNote,
            str_contains($url, 'substack.com') => self::SubstackNewsletter,
            default => null,
        };
    }
}
