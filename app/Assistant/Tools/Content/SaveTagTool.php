<?php

namespace App\Assistant\Tools\Content;

use App\Assistant\ChangesSomething;
use App\Assistant\Tool;
use App\Assistant\ToolResult;
use App\Models\ContentTag;

class SaveTagTool implements ChangesSomething, Tool
{
    public function name(): string
    {
        return 'salva_tag';
    }

    public function description(): string
    {
        return 'Aggiunge o corregge una voce della rubrica dei tag di LinkedIn. Se esiste già una voce con lo stesso testo dopo la chiocciola la aggiorna. L\'identificativo non lo puoi cercare né dedurre: deve dartelo la persona.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'nel_testo' => ['type' => 'string', 'description' => 'Come si scrive nel post dopo la chiocciola, per esempio «Stefano Brambilla»'],
                'nome_linkedin' => ['type' => ['string', 'null'], 'description' => 'Il nome esatto su LinkedIn, se diverso da nel_testo'],
                'identificativo' => ['type' => 'string', 'description' => 'L\'urn incollato dalla persona (urn:li:fsd_profile:…, urn:li:person:…, urn:li:organization:…) o il numero di un\'azienda'],
                'link' => ['type' => ['string', 'null'], 'description' => 'Link al profilo o alla pagina'],
                'note' => ['type' => ['string', 'null'], 'description' => 'Chi è, in poche parole'],
            ],
            'required' => ['nel_testo', 'identificativo'],
        ];
    }

    public function run(array $input): ToolResult
    {
        $handle = ltrim(trim((string) $input['nel_testo']), '@');
        $urn = ContentTag::normalizeUrn((string) $input['identificativo']);

        if ($handle === '') {
            return ToolResult::error('Manca il testo da scrivere dopo la chiocciola.');
        }

        if ($urn === null) {
            return ToolResult::error('Identificativo non riconosciuto: «'.$input['identificativo'].'». Serve un urn di persona (fsd_profile o person) o di azienda, o il numero di un\'azienda. Chiedilo alla persona: non indovinarlo.');
        }

        $tag = ContentTag::query()->whereRaw('lower(handle) = ?', [mb_strtolower($handle)])->first() ?? new ContentTag;
        $nuovo = ! $tag->exists;

        $tag->fill(array_filter([
            // Maiuscole e minuscole non contano per trovare il tag: correggendo una
            // voce si tiene la grafia con cui era stata scritta.
            'handle' => $nuovo ? $handle : $tag->handle,
            'linkedin_name' => filled($input['nome_linkedin'] ?? null) ? trim($input['nome_linkedin']) : ($tag->linkedin_name ?? $handle),
            'urn' => $urn,
            'profile_url' => $input['link'] ?? null,
            'notes' => $input['note'] ?? null,
        ], fn ($v) => $v !== null))->save();

        return ToolResult::ok(($nuovo ? 'Aggiunta' : 'Aggiornata')." la voce @{$tag->handle} → {$tag->linkedin_name} ({$tag->urn}).", '@'.$tag->handle);
    }
}
