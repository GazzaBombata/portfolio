<?php

use App\Content\Channel;
use App\Content\InterviewImport;
use App\Content\InterviewPackage;
use App\Content\PostStatus;
use App\Filament\Pages\ContentInterviewImport;
use App\Filament\Pages\ContentInterviews;
use App\Models\ContentInterview;
use App\Models\ContentPost;
use App\Models\ContentProfile;
use App\Models\ContentSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create(['app_authentication_secret' => 'PROVA']));

    ContentProfile::current()->update(['body' => 'Scrivo di processi e sistemi.']);

    $this->intervista = ContentInterview::create([
        'since' => '2026-12-01',
        'started_at' => now(),
        'digest_status' => 'ready',
    ]);

    $this->fonte = ContentSource::create([
        'content_interview_id' => $this->intervista->id,
        'kind' => 'personal_ticketing',
        'title' => 'Cut-over con anagrafiche sporche',
        'excerpt' => 'Pulire prima di migrare',
        'payload' => ['pillar' => 'Processi e sistemi', 'source_kind' => 'meeting', 'dossier' => "## Contesto\nIl cliente Rossi Spa migra il gestionale."],
    ]);

    $this->bozza = ContentPost::create(['title' => 'Il preventivo scomposto', 'status' => PostStatus::Draft, 'body' => 'Testo vecchio.']);
});

function ritorno(array $override = []): string
{
    return json_encode(array_merge([
        'formato' => InterviewPackage::FORMAT,
        'intervista_id' => test()->intervista->id,
        'riassunto' => 'Settimana sul cut-over.',
        'impegni' => ['Mandare le foto del convegno'],
        'idee' => [[
            'titolo' => 'Pulire prima di migrare',
            'angolo' => 'Le anagrafiche sporche costano il doppio dopo il cut-over.',
            'pilastro' => 'Processi e sistemi',
            'canale' => 'linkedin_post',
            'estratto' => 'Abbiamo passato due settimane a pulire i codici cliente.',
            'fonte_id' => test()->fonte->id,
            'bozza' => null,
        ]],
        'post' => [[
            'post_id' => test()->bozza->id,
            'stato' => 'scheduled',
            'data_prevista' => '2026-12-15 08:30',
            'testo' => 'Testo nuovo approvato.',
        ]],
    ], $override));
}

it('il pacchetto contiene istruzioni, board, schede intere e formato di ritorno', function () {
    $md = InterviewPackage::markdown($this->intervista);

    expect($md)->toContain('## Istruzioni per l\'assistente')
        ->and($md)->toContain('Scrivo di processi e sistemi.')
        ->and($md)->toContain("### Post {$this->bozza->id}: Il preventivo scomposto")
        ->and($md)->toContain("### Fonte {$this->fonte->id}: Cut-over con anagrafiche sporche")
        ->and($md)->toContain('Il cliente Rossi Spa migra il gestionale.')
        ->and($md)->toContain('"intervista_id": '.$this->intervista->id)
        ->and($md)->toContain(InterviewPackage::FORMAT);
});

it('importa idee, aggiornamenti e chiude l\'intervista', function () {
    $import = InterviewImport::plan(ritorno());

    expect($import->errors)->toBe([]);

    $import->apply();

    $idea = ContentPost::query()->where('title', 'Pulire prima di migrare')->first();
    $this->bozza->refresh();
    $this->intervista->refresh();

    expect($idea->status)->toBe(PostStatus::Idea)
        ->and($idea->content_interview_id)->toBe($this->intervista->id)
        ->and($idea->channels->first()->channel)->toBe(Channel::LinkedInPost)
        ->and($this->fonte->fresh()->content_post_id)->toBe($idea->id)
        ->and($this->bozza->status)->toBe(PostStatus::Scheduled)
        ->and($this->bozza->planned_for->format('Y-m-d H:i'))->toBe('2026-12-15 08:30')
        ->and($this->bozza->body)->toBe('Testo nuovo approvato.')
        ->and($this->intervista->finished_at)->not->toBeNull()
        ->and($this->intervista->commitments)->toBe(['Mandare le foto del convegno']);
});

it('una bozza approvata entra come Bozza', function () {
    InterviewImport::plan(ritorno(['idee' => [[
        'titolo' => 'Con testo', 'angolo' => 'Angolo', 'bozza' => 'Il testo completo del post.',
    ]], 'post' => []]))->apply();

    expect(ContentPost::query()->where('title', 'Con testo')->first())
        ->status->toBe(PostStatus::Draft)
        ->body->toBe('Il testo completo del post.');
});

it('legge il JSON anche dentro un blocco di codice', function () {
    $risposta = "Ecco il file:\n\n```json\n".ritorno()."\n```\n\nBuona giornata.";

    expect(InterviewImport::plan($risposta)->errors)->toBe([]);
});

/*
 * Il file lo scrive un modello che non vede la board: un errore blocca tutto
 * prima di toccare qualunque riga.
 */
it('un errore blocca tutto l\'import', function (array $override, string $messaggio) {
    // Gli id non ripartono da 1 fra un test e l'altro: «BOZZA» sta per il post vero.
    $override = json_decode(str_replace('"BOZZA"', (string) $this->bozza->id, json_encode($override)), true);
    $import = InterviewImport::plan(ritorno($override));

    expect($import->ok())->toBeFalse()
        ->and(implode(' ', $import->errors))->toContain($messaggio)
        ->and(fn () => $import->apply())->toThrow(LogicException::class);

    expect(ContentPost::query()->count())->toBe(1);
})->with([
    'pubblicato' => [['post' => [['post_id' => 'BOZZA', 'stato' => 'published']]], 'solo con il suo link'],
    'post inesistente' => [['post' => [['post_id' => 999, 'stato' => 'review']]], 'nessun post con numero 999'],
    'data sbagliata' => [['post' => [['post_id' => 'BOZZA', 'data_prevista' => '15/12/2026']]], 'AAAA-MM-GG HH:MM'],
    'canale inventato' => [['idee' => [['titolo' => 'X', 'angolo' => 'Y', 'canale' => 'tiktok']]], 'non esiste'],
    'formato' => [['formato' => 'altro'], 'formato'],
]);

it('programmare senza data è un errore', function () {
    $idea = ContentPost::create(['title' => 'Senza data', 'status' => PostStatus::Idea]);

    expect(implode(' ', InterviewImport::plan(ritorno(['post' => [['post_id' => $idea->id, 'stato' => 'scheduled']]]))->errors))
        ->toContain('serve una data prevista');
});

it('lo stesso file non si importa due volte', function () {
    InterviewImport::plan(ritorno())->apply();

    expect(implode(' ', InterviewImport::plan(ritorno())->errors))->toContain('già chiusa');
});

it('una fonte inventata si segnala e non si collega', function () {
    $import = InterviewImport::plan(ritorno(['idee' => [['titolo' => 'X', 'angolo' => 'Y', 'fonte_id' => 4242]], 'post' => []]));

    expect($import->ok())->toBeTrue()
        ->and(implode(' ', $import->warnings))->toContain('4242');
});

it('la pagina di importazione mostra l\'anteprima e poi importa', function () {
    Livewire::test(ContentInterviewImport::class)
        ->set('data.testo', ritorno())
        ->call('preview')
        ->assertSee('Creare l\'idea «Pulire prima di migrare»')
        ->assertSee('Conferma importazione')
        ->call('confirm')
        ->assertRedirect(ContentInterviews::getUrl());

    expect($this->intervista->fresh()->finished_at)->not->toBeNull();
});

it('la pagina Interviste scarica il pacchetto', function () {
    Livewire::test(ContentInterviews::class)
        ->assertActionVisible('scarica')
        ->callAction('scarica')
        ->assertFileDownloaded(InterviewPackage::filename($this->intervista));
});

it('il pacchetto non si scarica mentre gli spunti sono in preparazione', function () {
    $this->intervista->update(['digest_status' => 'pending']);

    Livewire::test(ContentInterviews::class)->assertActionDisabled('scarica');
});
