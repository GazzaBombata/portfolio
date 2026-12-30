<?php

use App\Assistant\Tools\Content\CreateIdeaTool;
use App\Assistant\Tools\Content\FinishInterviewTool;
use App\Assistant\Tools\Content\SaveDraftTool;
use App\Assistant\Tools\Content\SaveTagTool;
use App\Assistant\Tools\Content\StartInterviewTool;
use App\Assistant\Tools\Content\TagDirectoryTool;
use App\Assistant\Tools\Content\UpdatePostTool;
use App\Assistant\Topic;
use App\Content\Channel;
use App\Content\ContentPrompt;
use App\Content\LinkedIn;
use App\Content\Mentions;
use App\Content\MetricsImport;
use App\Content\NotionExport;
use App\Content\PersonalTicketing;
use App\Content\PostCheck;
use App\Content\PostStatus;
use App\Content\PublicBody;
use App\Filament\Pages\ContentAssistant;
use App\Filament\Pages\ContentBoard;
use App\Filament\Pages\ContentCalendar;
use App\Filament\Pages\ContentInterviews;
use App\Filament\Pages\ContentProfilePage;
use App\Filament\Resources\ContentPosts\Pages\EditContentPost;
use App\Filament\Resources\ContentPosts\Pages\ListContentPosts;
use App\Filament\Resources\ContentTags\Pages\ManageContentTags;
use App\Filament\Resources\PressArticles\Pages\ManagePressArticles;
use App\Jobs\FetchDigestJob;
use App\Jobs\PublishToLinkedInJob;
use App\Models\ContentAccount;
use App\Models\ContentInterview;
use App\Models\ContentMetric;
use App\Models\ContentPost;
use App\Models\ContentProfile;
use App\Models\ContentProfileVersion;
use App\Models\ContentSource;
use App\Models\ContentTag;
use App\Models\PressArticle;
use App\Models\User;
use App\Notifications\ContentCadenceReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    config([
        'content.disk' => 'local',
    ]);

    $this->user = User::factory()->create(['email' => 'giorgio@example.test', 'app_authentication_secret' => 'PROVA']);
    $this->actingAs($this->user);

    ContentProfile::current()->update(['personal_ticketing_url' => 'https://pt.test', 'personal_ticketing_token' => 'segreto']);
});

function contentPost(array $attrs = []): ContentPost
{
    return ContentPost::create(array_merge(['title' => 'Un post', 'status' => PostStatus::Idea], $attrs));
}

it('traduce gli stati della board Notion', function (?string $notion, bool $url, PostStatus $atteso) {
    expect(PostStatus::fromNotion($notion, $url))->toBe($atteso);
})->with([
    ['Asset Created', true, PostStatus::Published],
    ['To double-check', false, PostStatus::Review],
    ['Ready to post', false, PostStatus::Scheduled],
    ['Garage', false, PostStatus::Discarded],
    ['', true, PostStatus::Published],
    ['', false, PostStatus::Idea],
]);

it('riconosce il canale dal link', function () {
    expect(Channel::fromUrl('https://lnkd.in/p/abc'))->toBe(Channel::LinkedInPost)
        ->and(Channel::fromUrl('https://www.linkedin.com/pulse/titolo'))->toBe(Channel::LinkedInArticle)
        ->and(Channel::fromUrl('https://substack.com/@giorgiog8/note/c-1'))->toBe(Channel::SubstackNote)
        ->and(Channel::fromUrl('https://x.substack.com/p/titolo'))->toBe(Channel::SubstackNewsletter);
});

it('importa l\'export di Notion e si può rilanciare senza duplicare', function () {
    $root = sys_get_temp_dir().'/notion-'.uniqid();
    mkdir("{$root}/Content Pipeline", 0777, true);
    mkdir("{$root}/Allegati/2026-04-17 - Esselunga", 0777, true);
    mkdir("{$root}/Pagine", 0777, true);

    file_put_contents("{$root}/Allegati/2026-04-17 - Esselunga/foto (1).png", 'png');
    file_put_contents("{$root}/Content Pipeline/2026-04-17 - Esselunga.md", <<<'MD'
    ---
    Live URL: [https://lnkd.in/p/abc](https://lnkd.in/p/abc)
    Date: 2026-04-17
    Content Kind: Image + Text
    Platform: LinkedIn 💼
    Status: Asset Created
    Name: Learning by doing - Esselunga
    ---

    # Learning by doing - Esselunga

    In Esselunga le metriche contavano.

    # Image

    [IMAGE: foto (1).png](../Allegati/2026-04-17%20-%20Esselunga/foto%20(1).png)
    MD);
    file_put_contents("{$root}/Content Pipeline/0000-senza-data - Idea.md", "---\nStatus: \nName: Idea senza data\n---\n\n# Idea senza data\n\nappunti");
    file_put_contents("{$root}/Pagine/Profilo editoriale di Giorgio.md", "# 👷 Profilo editoriale di Giorgio\n\nTono concreto.");
    file_put_contents("{$root}/Pagine/Analisi profilo di Giorgio - aprile-ottobre2026.md", <<<'MD'
    ## Top 5 post per impressioni

    | **Post** | **Data** | **Impressioni** |
    |---|---|---|
    | [Learning by doing - Esselunga](../Content%20Pipeline/2026-04-17%20-%20Esselunga.md) | 17.4.26 | 5.188 |
    MD);

    $esito = app(NotionExport::class)->import($root);
    app(NotionExport::class)->import($root);

    $pubblicato = ContentPost::query()->firstWhere('notion_key', '2026-04-17 - Esselunga');

    expect($esito['posts'])->toBe(2)
        ->and(ContentPost::query()->count())->toBe(2)
        ->and($pubblicato->status)->toBe(PostStatus::Published)
        ->and($pubblicato->body)->toBe('In Esselunga le metriche contavano.')
        ->and($pubblicato->attachments)->toHaveCount(1)
        ->and($pubblicato->is_reference)->toBeTrue()
        ->and($pubblicato->latestImpressions())->toBe(5188)
        ->and($pubblicato->channel(Channel::LinkedInPost)->url)->toBe('https://lnkd.in/p/abc')
        ->and(ContentPost::query()->firstWhere('notion_key', '0000-senza-data - Idea')->status)->toBe(PostStatus::Idea)
        ->and(ContentProfile::current()->body)->toStartWith('# Profilo editoriale');

    Storage::disk('local')->assertExists($pubblicato->attachments[0]);
});

it('i post di una persona non si vedono dall\'altra', function () {
    contentPost(['title' => 'Mio']);

    $altro = User::factory()->create();
    Auth::setUser($altro);

    expect(ContentPost::query()->count())->toBe(0);
});

it('l\'intervista chiede il digest a Personal Ticketing e lo salva come fonti', function () {
    Http::fake([
        'pt.test/api/content-digests' => Http::response(['id' => 7, 'status' => 'pending'], 202),
        'pt.test/api/content-digests/7' => Http::sequence()
            ->push(['id' => 7, 'status' => 'pending', 'items' => []])
            ->push(['id' => 7, 'status' => 'ready', 'since' => '2026-11-21', 'until' => '2026-11-28', 'items' => [
                ['theme' => 'Cut-over con anagrafiche sporche', 'angle' => 'Pulire prima di migrare', 'dossier' => "## Contesto\nIl cliente Rossi migra il gestionale.", 'pillar' => 'Processi e sistemi', 'source_kind' => 'meeting', 'event_date' => null],
            ], 'error' => null]),
    ]);

    contentPost(['title' => 'In revisione', 'status' => PostStatus::Review]);

    $risultato = app(StartInterviewTool::class)->run([]);

    expect($risultato->isError)->toBeFalse()
        ->and($risultato->content)->toContain('Cut-over con anagrafiche sporche')
        ->and($risultato->content)->toContain('In revisione')
        ->and(ContentInterview::query()->first()->digest_status)->toBe('ready')
        ->and(ContentSource::query()->where('kind', 'personal_ticketing')->count())->toBe(1);

    Http::assertSent(fn ($r) => $r->url() === 'https://pt.test/api/content-digests'
        && $r->hasHeader('Authorization', 'Bearer segreto')
        && $r['pillars'] === ContentProfile::DEFAULT_PILLARS
        && $r['recent_posts'] === ['In revisione']);

    // La scheda arriva con lo spunto e resta nel contesto dell'intervista.
    expect(ContentSource::query()->first()->payload['dossier'])->toContain('Il cliente Rossi')
        ->and(ContentPrompt::context())->toContain('Il cliente Rossi migra il gestionale');

    // Il risultato dello strumento non resta nello storico: gli spunti devono
    // tornare dal contesto a ogni turno, finché l'intervista è aperta.
    expect(ContentPrompt::context())->toContain('Intervista in corso')
        ->and(ContentPrompt::context())->toContain('Cut-over con anagrafiche sporche — Pulire prima di migrare');

    app(FinishInterviewTool::class)->run(['riassunto' => 'Fatta', 'impegni' => []]);

    expect(ContentPrompt::context())->not->toContain('Intervista in corso');
});

it('il digest salta le fonti già diventate card e ricorda la fonte dei nuovi spunti', function () {
    Http::fake([
        'pt.test/api/content-digests' => Http::response(['id' => 8, 'status' => 'pending'], 202),
        'pt.test/api/content-digests/8' => Http::response(['id' => 8, 'status' => 'ready', 'until' => '2026-12-11', 'items' => [
            ['theme' => 'Un tema nuovo', 'angle' => 'Angolo', 'dossier' => null, 'pillar' => null, 'source_kind' => 'meeting', 'source_ref' => 'session:700', 'event_date' => null],
        ], 'error' => null]),
    ]);

    $card = contentPost(['title' => 'Card della notte', 'status' => PostStatus::Idea]);
    ContentSource::create(['content_post_id' => $card->id, 'kind' => 'personal_ticketing', 'reference' => 'session:686']);
    $scartata = contentPost(['title' => 'Scartata', 'status' => PostStatus::Discarded]);
    ContentSource::create(['content_post_id' => $scartata->id, 'kind' => 'personal_ticketing', 'reference' => 'ticket:5']);

    app(StartInterviewTool::class)->run([]);

    Http::assertSent(fn ($r) => $r->url() === 'https://pt.test/api/content-digests' && $r['exclude'] === ['session:686']);
    expect(ContentSource::query()->whereNull('content_post_id')->sole()->reference)->toBe('session:700');
});

it('l\'intervista prosegue anche se Personal Ticketing non risponde', function () {
    Http::fake(['pt.test/*' => Http::response([], 403)]);

    $risultato = app(StartInterviewTool::class)->run([]);

    expect($risultato->isError)->toBeFalse()
        ->and($risultato->content)->toContain('non disponibili')
        ->and(ContentInterview::query()->first()->digest_error)->toContain('content:read');
});

it('il periodo dell\'intervista parte dalla precedente', function () {
    ContentProfile::current()->update(['personal_ticketing_url' => null]);

    ContentInterview::create(['since' => now()->subDays(20), 'started_at' => now()->subDays(12), 'finished_at' => now()->subDays(12), 'commitments' => ['Mandare la foto della fiera']]);

    $risultato = app(StartInterviewTool::class)->run([]);
    $nuova = ContentInterview::query()->latest('id')->first();

    expect($nuova->since->toDateString())->toBe(now()->subDays(12)->toDateString())
        ->and($risultato->content)->toContain('Mandare la foto della fiera');
});

it('dall\'intervista nascono idee, bozze e impegni', function () {
    ContentProfile::current()->update(['personal_ticketing_url' => null]);
    app(StartInterviewTool::class)->run([]);

    app(CreateIdeaTool::class)->run(['titolo' => 'Il magazzino senza manuali', 'angolo' => 'Mappare i processi prima di cambiarli', 'canale' => 'linkedin_post', 'estratto' => 'Ero il più giovane del reparto']);
    $idea = ContentPost::query()->firstOrFail();

    expect($idea->status)->toBe(PostStatus::Idea)
        ->and($idea->content_interview_id)->not->toBeNull()
        ->and($idea->sources()->first()->excerpt)->toBe('Ero il più giovane del reparto');

    app(SaveDraftTool::class)->run(['post_id' => $idea->id, 'testo' => 'Testo della bozza.']);
    expect($idea->fresh()->status)->toBe(PostStatus::Draft)->and($idea->fresh()->body)->toBe('Testo della bozza.');

    app(FinishInterviewTool::class)->run(['riassunto' => 'Una storia da Esselunga.', 'impegni' => ['Recuperare la foto']]);
    expect(ContentInterview::query()->first()->commitments)->toBe(['Recuperare la foto']);
});

it('l\'assistente non può segnare un post come pubblicato né programmarlo senza data', function () {
    $p = contentPost(['status' => PostStatus::Review]);

    expect(app(UpdatePostTool::class)->run(['post_id' => $p->id, 'stato' => 'published'])->isError)->toBeTrue()
        ->and(app(UpdatePostTool::class)->run(['post_id' => $p->id, 'stato' => 'scheduled'])->isError)->toBeTrue()
        ->and(app(UpdatePostTool::class)->run(['post_id' => $p->id, 'stato' => 'scheduled', 'data_prevista' => '2026-12-02 09:00'])->isError)->toBeFalse()
        ->and($p->fresh()->status)->toBe(PostStatus::Scheduled);
});

it('pubblica su LinkedIn e registra il link', function () {
    ContentAccount::create(['provider' => 'linkedin', 'external_id' => 'abc', 'name' => 'Giorgio', 'access_token' => 't', 'expires_at' => now()->addMonth()]);
    $p = contentPost(['status' => PostStatus::Scheduled, 'body' => 'Un testo (con parentesi) e un_trattino.']);

    Http::fake(['api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:123'])]);

    app(LinkedIn::class)->publish($p);

    Http::assertSent(fn ($r) => $r['author'] === 'urn:li:person:abc'
        && $r['commentary'] === 'Un testo \(con parentesi\) e un\_trattino.'
        && $r->hasHeader('LinkedIn-Version'));

    expect($p->fresh()->status)->toBe(PostStatus::Published)
        ->and($p->fresh()->channel(Channel::LinkedInPost)->url)->toBe('https://www.linkedin.com/feed/update/urn:li:share:123/');
});

it('un errore di LinkedIn resta scritto sul canale', function () {
    ContentAccount::create(['provider' => 'linkedin', 'external_id' => 'abc', 'access_token' => 't']);
    $p = contentPost(['body' => 'Testo']);
    Http::fake(['api.linkedin.com/*' => Http::response(['message' => 'Token scaduto'], 401)]);

    expect(fn () => app(LinkedIn::class)->publish($p))->toThrow(RuntimeException::class);
    expect($p->fresh()->channel(Channel::LinkedInPost)->last_error)->toContain('Token scaduto')
        ->and($p->fresh()->status)->toBe(PostStatus::Idea);
});

it('pubblica solo i programmati con la pubblicazione automatica', function () {
    ContentAccount::create(['provider' => 'linkedin', 'external_id' => 'abc', 'access_token' => 't']);
    $si = contentPost(['title' => 'Sì', 'status' => PostStatus::Scheduled, 'body' => 'A', 'planned_for' => now()->subMinute()]);
    $si->channels()->create(['channel' => Channel::LinkedInPost, 'auto_publish' => true]);
    $no = contentPost(['title' => 'No', 'status' => PostStatus::Scheduled, 'body' => 'B', 'planned_for' => now()->subMinute()]);
    $no->channels()->create(['channel' => Channel::LinkedInPost, 'auto_publish' => false]);

    Http::fake(['api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:9'])]);

    $this->artisan('content:publish-due')->assertSuccessful();
    $this->actingAs($this->user);

    expect($si->fresh()->status)->toBe(PostStatus::Published)
        ->and($no->fresh()->status)->toBe(PostStatus::Scheduled);
    Http::assertSentCount(1);
});

it('pubblica su LinkedIn il video allegato, caricato a pezzi', function () {
    ContentAccount::create(['provider' => 'linkedin', 'external_id' => 'abc', 'access_token' => 't', 'expires_at' => now()->addMonth()]);
    Storage::disk('local')->put('content/x/CTA.mp4', str_repeat('v', 10));
    $p = contentPost(['status' => PostStatus::Review, 'body' => 'Testo', 'attachments' => ['content/x/note.pdf', 'content/x/CTA.mp4']]);
    Storage::disk('local')->put('content/x/note.pdf', 'pdf');

    Http::fake([
        'api.linkedin.com/rest/videos?action=initializeUpload' => Http::response(['value' => [
            'video' => 'urn:li:video:V1',
            'uploadToken' => '',
            'uploadInstructions' => [
                ['uploadUrl' => 'https://upload.test/1', 'firstByte' => 0, 'lastByte' => 5],
                ['uploadUrl' => 'https://upload.test/2', 'firstByte' => 6, 'lastByte' => 9],
            ],
        ]]),
        'upload.test/1' => Http::response('', 200, ['ETag' => '"e1"']),
        'upload.test/2' => Http::response('', 200, ['ETag' => '"e2"']),
        'api.linkedin.com/rest/videos?action=finalizeUpload' => Http::response('', 200),
        'api.linkedin.com/rest/videos/*' => Http::sequence()->push(['status' => 'PROCESSING'])->push(['status' => 'AVAILABLE']),
        'api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:7']),
    ]);
    Sleep::fake();

    app(LinkedIn::class)->publish($p);

    Http::assertSent(fn ($r) => $r->url() === 'https://upload.test/2' && $r->body() === 'vvvv');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'finalizeUpload') && $r['finalizeUploadRequest']['uploadedPartIds'] === ['e1', 'e2']);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/rest/posts') && $r['content']['media']['id'] === 'urn:li:video:V1');
    expect($p->fresh()->status)->toBe(PostStatus::Published);
});

it('un video che LinkedIn non elabora non pubblica il post', function () {
    ContentAccount::create(['provider' => 'linkedin', 'external_id' => 'abc', 'access_token' => 't']);
    Storage::disk('local')->put('content/x/CTA.mp4', 'video');
    $p = contentPost(['body' => 'Testo', 'attachments' => ['content/x/CTA.mp4']]);

    Http::fake([
        'api.linkedin.com/rest/videos?action=initializeUpload' => Http::response(['value' => ['video' => 'urn:li:video:V1', 'uploadInstructions' => [['uploadUrl' => 'https://upload.test/1', 'firstByte' => 0, 'lastByte' => 4]]]]),
        'upload.test/*' => Http::response('', 200, ['ETag' => 'e1']),
        'api.linkedin.com/rest/videos?action=finalizeUpload' => Http::response('', 200),
        'api.linkedin.com/rest/videos/*' => Http::response(['status' => 'PROCESSING_FAILED']),
    ]);

    expect(fn () => app(LinkedIn::class)->publish($p))->toThrow(RuntimeException::class, 'elaborare il video');
    Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/rest/posts'));
    expect($p->fresh()->status)->toBe(PostStatus::Idea);
});

it('«Pubblica ora» con un video passa dalla coda e dice cosa esce', function () {
    Queue::fake();
    ContentAccount::create(['provider' => 'linkedin', 'external_id' => 'abc', 'access_token' => 't', 'expires_at' => now()->addMonth()]);
    Storage::disk('local')->put('content/x/CTA.mp4', 'video');
    $p = contentPost(['status' => PostStatus::Review, 'body' => 'Testo', 'attachments' => ['content/x/CTA.mp4']]);

    Livewire::test(EditContentPost::class, ['record' => $p->getRouteKey()])
        ->assertActionVisible('pubblicaLinkedIn')
        ->callAction('pubblicaLinkedIn');

    Queue::assertPushed(PublishToLinkedInJob::class, fn ($job) => $job->postId === $p->id);
    expect($p->fresh()->status)->toBe(PostStatus::Review);
});

it('gli allegati salvati si vedono nel post, il video con il suo lettore', function () {
    Storage::disk('local')->put('content/x/CTA.mp4', 'video');
    $p = contentPost(['body' => 'Testo', 'attachments' => ['content/x/CTA.mp4', 'content/x/perso.png']]);

    Livewire::test(EditContentPost::class, ['record' => $p->getRouteKey()])
        ->assertSeeHtml('<video controls')
        ->assertSee('CTA.mp4')
        ->assertSee('perso.png: file non trovato sul disco.');
});

it('alla pubblicazione le chiocciole in rubrica diventano tag veri', function () {
    ContentAccount::create(['provider' => 'linkedin', 'external_id' => 'abc', 'access_token' => 't', 'expires_at' => now()->addMonth()]);
    ContentTag::create(['handle' => 'Fedespedi', 'linkedin_name' => 'Fedespedi', 'urn' => 'urn:li:organization:123']);
    ContentTag::create(['handle' => 'Stefano Brambilla', 'linkedin_name' => 'Stefano Brambilla', 'urn' => 'urn:li:person:ACoAAB']);
    ContentTag::create(['handle' => 'Stefano', 'linkedin_name' => 'Stefano Rossi', 'urn' => 'urn:li:person:XYZ']);
    $p = contentPost(['status' => PostStatus::Review, 'body' => 'Con @fedespedi e @Stefano Brambilla, segretario (scrivimi a giorgio@esempio.it).']);

    Http::fake(['api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:5'])]);

    app(LinkedIn::class)->publish($p);

    Http::assertSent(fn ($r) => $r['commentary'] === 'Con @[Fedespedi](urn:li:organization:123) e @[Stefano Brambilla](urn:li:person:ACoAAB), segretario \(scrivimi a giorgio\@esempio.it\).');
});

it('un tag senza voce in rubrica ferma la pubblicazione prima di caricare il video', function () {
    ContentAccount::create(['provider' => 'linkedin', 'external_id' => 'abc', 'access_token' => 't', 'expires_at' => now()->addMonth()]);
    Storage::disk('local')->put('content/x/CTA.mp4', 'video');
    ContentTag::create(['handle' => 'Fedespedi', 'linkedin_name' => 'Fedespedi', 'urn' => 'urn:li:organization:123']);
    $p = contentPost(['body' => 'Ne abbiamo parlato fra @Fedespedi e @Assiterminal con @Marco Costantini, commissione Digital.', 'attachments' => ['content/x/CTA.mp4']]);
    Http::fake();

    expect(fn () => app(LinkedIn::class)->publish($p))->toThrow(RuntimeException::class, '@Assiterminal, @Marco Costantini');
    Http::assertNothingSent();
    expect($p->fresh()->channel(Channel::LinkedInPost)->last_error)->toContain('Rubrica dei tag')
        ->and(collect(PostCheck::run($p->body))->pluck('message')->implode(' '))->toContain('@Assiterminal');
});

it('l\'identificativo copiato da LinkedIn si riconduce al formato dell\'API', function (string $copiato, ?string $atteso) {
    expect(ContentTag::normalizeUrn($copiato))->toBe($atteso);
})->with([
    ['urn:li:fsd_profile:ACoAAB-x_1', 'urn:li:person:ACoAAB-x_1'],
    ['urn:li:person:abc123', 'urn:li:person:abc123'],
    ['urn:li:fsd_company:2414183', 'urn:li:organization:2414183'],
    [' 2414183 ', 'urn:li:organization:2414183'],
    ['https://www.linkedin.com/in/qualcuno', null],
]);

it('l\'assistente legge e scrive la rubrica dei tag, e dice cosa manca in un post', function () {
    $p = contentPost(['body' => 'Con @Fedespedi e @Assiterminal.']);

    $salva = app(SaveTagTool::class);
    expect($salva->run(['nel_testo' => '@Fedespedi', 'identificativo' => 'https://linkedin.com/company/fedespedi'])->isError)->toBeTrue()
        ->and($salva->run(['nel_testo' => '@Fedespedi', 'identificativo' => 'urn:li:fsd_company:123'])->content)->toContain('Aggiunta')
        ->and($salva->run(['nel_testo' => 'fedespedi', 'identificativo' => '456', 'note' => 'Federazione'])->content)->toContain('Aggiornata');

    expect(ContentTag::query()->count())->toBe(1)
        ->and(ContentTag::query()->first()->urn)->toBe('urn:li:organization:456');

    $elenco = app(TagDirectoryTool::class)->run(['post_id' => $p->id])->content;
    expect($elenco)->toContain('@Fedespedi → Fedespedi (urn:li:organization:456)')->toContain('mancano @Assiterminal');
});

it('la rubrica dei tag di una persona non vale per l\'altra', function () {
    ContentTag::create(['handle' => 'Fedespedi', 'linkedin_name' => 'Fedespedi', 'urn' => 'urn:li:organization:123']);
    $this->actingAs(User::factory()->create());

    expect(Mentions::render('@Fedespedi')['missing'])->toBe(['@Fedespedi']);
});

it('la rubrica dei tag si gestisce dal pannello', function () {
    Livewire::test(ManageContentTags::class)
        ->callAction('create', ['handle' => '@Assiterminal', 'linkedin_name' => 'Assiterminal', 'urn' => 'urn:li:fsd_company:77'])
        ->assertHasNoActionErrors();

    expect(ContentTag::query()->first())->handle->toBe('Assiterminal')->urn->toBe('urn:li:organization:77');

    Livewire::test(ManageContentTags::class)
        ->callAction('create', ['handle' => 'Altro', 'linkedin_name' => 'Altro', 'urn' => 'non so'])
        ->assertHasActionErrors(['urn']);
});

it('importa le statistiche da CSV abbinandole al link', function () {
    $p = contentPost(['status' => PostStatus::Published]);
    $p->channels()->create(['channel' => Channel::LinkedInPost, 'url' => 'https://lnkd.in/p/abc']);

    $csv = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($csv, "Link;Impressioni;Reazioni;Commenti;Data\nhttps://lnkd.in/p/abc;1.234;40;3;20/11/2026\nhttps://lnkd.in/p/altro;5;1;0;20/11/2026\n");

    $esito = app(MetricsImport::class)->import($csv);

    expect($esito['imported'])->toBe(1)
        ->and($esito['unmatched'])->toBe(['https://lnkd.in/p/altro'])
        ->and($p->fresh()->latestImpressions())->toBe(1234)
        ->and(ContentMetric::query()->first()->source)->toBe('csv')
        ->and(ContentMetric::query()->first()->measured_on->isToday())->toBeTrue();
});

/**
 * Un XLSX minimo con la stessa forma dell'export di LinkedIn: un primo foglio
 * di riepilogo e un foglio «TOP POSTS» con due tabelle affiancate.
 *
 * @param  array<int, array<int, string>>  $righe
 */
function linkedinXlsx(array $righe): string
{
    $cella = fn (string $v, int $c, int $r): string => '<c r="'.chr(65 + $c).$r.'" t="inlineStr"><is><t>'.htmlspecialchars($v).'</t></is></c>';
    $foglio = fn (array $rows): string => '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
        .implode('', array_map(fn (array $row, int $i): string => '<row r="'.($i + 1).'">'.implode('', array_map(fn ($v, $c) => $v === '' ? '' : $cella($v, $c, $i + 1), $row, array_keys($row))).'</row>', $rows, array_keys($rows)))
        .'</sheetData></worksheet>';

    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets><sheet name="DISCOVERY" sheetId="1"/><sheet name="TOP POSTS" sheetId="2"/></sheets></workbook>');
    $zip->addFromString('xl/worksheets/sheet1.xml', $foglio([['Overall Performance', '11/01/2026 - 11/28/2026'], ['Impressions', '12000']]));
    $zip->addFromString('xl/worksheets/sheet2.xml', $foglio($righe));
    $zip->close();

    return $path;
}

it('legge l\'export XLSX di LinkedIn così com\'è, con le due tabelle affiancate', function () {
    $lungo = contentPost(['title' => 'Con link lungo', 'status' => PostStatus::Published, 'published_at' => '2026-11-10 09:00']);
    $lungo->channels()->create(['channel' => Channel::LinkedInPost, 'url' => 'https://www.linkedin.com/feed/update/urn:li:activity:111']);

    // Nella board c'è il link breve: si abbina per data, ed è l'unico post di quel giorno.
    $breve = contentPost(['title' => 'Con link breve', 'status' => PostStatus::Published, 'published_at' => '2026-11-18 08:30']);
    $breve->channels()->create(['channel' => Channel::LinkedInPost, 'url' => 'https://lnkd.in/p/xyz']);

    $xlsx = linkedinXlsx([
        ['Maximum of 50 posts available to include in this list'],
        ['Post URL', 'Post publish date', 'Engagements', '', 'Post URL', 'Post publish date', 'Impressions'],
        ['https://www.linkedin.com/feed/update/urn:li:activity:111', '11/10/2026', '87', '', 'https://www.linkedin.com/feed/update/urn:li:activity:222', '11/18/2026', '4,210'],
        ['https://www.linkedin.com/feed/update/urn:li:activity:222', '11/18/2026', '55', '', 'https://www.linkedin.com/feed/update/urn:li:activity:111', '11/10/2026', '3,005'],
        ['https://www.linkedin.com/feed/update/urn:li:activity:999', '11/02/2026', '3', '', '', '', ''],
    ]);

    $esito = app(MetricsImport::class)->import($xlsx);

    expect($esito['imported'])->toBe(2)
        ->and($esito['unmatched'])->toBe(['https://www.linkedin.com/feed/update/urn:li:activity:999'])
        ->and($lungo->fresh()->latestImpressions())->toBe(3005)
        ->and($lungo->fresh()->latestInteractions())->toBe(87)
        ->and($breve->fresh()->latestImpressions())->toBe(4210)
        // Il link lungo prende il posto di quello breve: la prossima volta si abbina per link.
        ->and($breve->fresh()->channel(Channel::LinkedInPost)->url)->toBe('https://www.linkedin.com/feed/update/urn:li:activity:222')
        ->and(ContentMetric::query()->first()->source)->toBe('linkedin');
});

it('non abbina per data se quel giorno sono usciti due post', function () {
    foreach (['Primo', 'Secondo'] as $t) {
        contentPost(['title' => $t, 'status' => PostStatus::Published, 'published_at' => '2026-11-18 09:00'])
            ->channels()->create(['channel' => Channel::LinkedInPost, 'url' => 'https://lnkd.in/p/'.$t]);
    }

    $xlsx = linkedinXlsx([
        ['Post URL', 'Post publish date', 'Impressions'],
        ['https://www.linkedin.com/feed/update/urn:li:activity:222', '11/18/2026', '100'],
    ]);

    expect(app(MetricsImport::class)->import($xlsx)['imported'])->toBe(0);
});

it('il controllo delle bozze conta quello che stile-testi vieta', function () {
    $pulito = "Ho passato tre settimane in un magazzino senza manuali.\n\n".str_repeat('Ogni processo aveva una persona che lo conosceva a memoria e nessuno che lo avesse scritto. ', 10);
    expect(PostCheck::run($pulito))->toBe([]);

    $brutto = "Il gancio\nsu tre\nrighe.\n\nUn approccio fondamentale — davvero. Non è un gestionale, è un modo di lavorare. Commenta qui sotto! #a #b #c #d https://esempio.it";
    $livelli = collect(PostCheck::run($brutto))->pluck('level', 'message');

    expect($livelli->filter(fn ($l) => $l === 'error')->keys()->implode(' '))->toContain('commentare')->toContain('trattin')
        ->and($livelli->keys()->implode(' '))->toContain('righe')->toContain('fondamentale')->toContain('contrapposizione')
        ->toContain('hashtag')->toContain('link')->toContain('parole');
});

it('il controllo segnala un testo spezzato in frasi da poche parole', function () {
    $spezzato = "Prima ho guardato i controlli.\nVerificare le schede.\nControllare i lotti.\nSeguire le spedizioni.\n\nSono attività ripetitive.\nLe può fare l'AI.\n\nPer ora non sostituisce nessuno.\nDà più margine al team.\nEvita altre assunzioni.";
    $raccontato = str_repeat('Prima di proporre qualcosa ho guardato quali erano i controlli che facevano ogni giorno, perché volevo capire quanto tempo ci passavano davvero. ', 8);

    expect(collect(PostCheck::run($spezzato))->pluck('message')->implode(' '))->toContain('in media')
        ->and(collect(PostCheck::run($raccontato))->pluck('message')->implode(' '))->not->toContain('in media');
});

it('salva_bozza restituisce il controllo del testo all\'assistente', function () {
    $p = contentPost();

    $risultato = app(SaveDraftTool::class)->run(['post_id' => $p->id, 'testo' => 'Breve — troppo. Commenta!']);

    expect($risultato->content)->toContain('DA CORREGGERE')
        ->and($risultato->summary)->toContain('2 da correggere');
});

it('conta per le impressioni solo l\'ultima lettura di ogni canale', function () {
    $p = contentPost(['status' => PostStatus::Published]);
    $p->metrics()->create(['channel' => Channel::LinkedInPost, 'measured_on' => '2026-11-01', 'impressions' => 100]);
    $p->metrics()->create(['channel' => Channel::LinkedInPost, 'measured_on' => '2026-11-10', 'impressions' => 300]);

    expect($p->fresh()->latestImpressions())->toBe(300);
});

it('l\'archivio pubblico mostra i pubblicati, i più letti in alto, e niente del resto', function () {
    ContentProfile::current()->update(['public_archive' => true]);
    $letto = contentPost(['title' => 'Il più letto', 'status' => PostStatus::Published, 'published_at' => now()->subDays(3), 'body' => 'Testo pubblico']);
    $letto->metrics()->create(['channel' => Channel::LinkedInPost, 'measured_on' => now(), 'impressions' => 5000]);
    contentPost(['title' => 'Bozza segreta', 'status' => PostStatus::Draft, 'body' => 'x']);
    contentPost(['title' => 'Nascosto', 'status' => PostStatus::Published, 'published_at' => now(), 'body' => 'x', 'is_public' => false]);

    Auth::logout();

    $this->get('/contenuti')->assertOk()
        ->assertSee('I più letti')->assertSee('Il più letto')->assertSee('5.000 impressioni')
        ->assertDontSee('Bozza segreta')->assertDontSee('Nascosto');

    $this->get('/contenuti/'.$letto->slug)->assertOk()->assertSee('Testo pubblico');
    $this->get('/contenuti/bozza-segreta')->assertNotFound();

    expect(Auth::check())->toBeFalse();
});

it('l\'archivio pubblico mostra il testo uscito e non il materiale di lavoro', function () {
    ContentProfile::current()->update(['public_archive' => true]);
    $post = contentPost([
        'title' => 'Con appunti', 'status' => PostStatus::Published, 'published_at' => now(),
        'body' => "appunto iniziale\n# Headline\nTitolo alternativo\n# Copy\n\nTesto uscito\n\n## Sottotitolo\n\nSeconda parte\n\n### spunti\n\nnota riservata\n\n# Primo commento\n\nlink",
    ]);

    Auth::logout();

    $this->get('/contenuti/'.$post->slug)->assertOk()
        ->assertSee('Testo uscito')->assertSee('Sottotitolo')->assertSee('Seconda parte')
        ->assertDontSee('# Copy')->assertDontSee('appunto iniziale')->assertDontSee('Titolo alternativo')
        ->assertDontSee('spunti')->assertDontSee('nota riservata')->assertDontSee('Primo commento');

    // Nel pannello il post resta intero.
    expect($post->fresh()->body)->toContain('nota riservata');
});

it('riconosce il testo pubblico anche nei post senza la sezione Copy', function (string $body, string $atteso) {
    expect(PublicBody::from($body))->toBe($atteso);
})->with([
    'solo testo' => ["Uno spunto nel testo.\n\n# Un titolo\n\nFine", "Uno spunto nel testo.\n\n# Un titolo\n\nFine"],
    'spunto in coda' => ["Testo\n\n### Spunto\n\nappunto", 'Testo'],
    'versione' => ["# Versione 1\n\nTesto", 'Testo'],
    'vuoto' => ['', ''],
]);

it('la homepage mostra i più letti e gli ultimi post dell\'archivio', function () {
    ContentProfile::current()->update(['public_archive' => true]);
    $letto = contentPost(['title' => 'Il più letto', 'status' => PostStatus::Published, 'published_at' => now()->subDays(5), 'body' => 'x']);
    $letto->metrics()->create(['channel' => Channel::LinkedInPost, 'measured_on' => now(), 'impressions' => 5000]);
    contentPost(['title' => 'Uscito ieri', 'status' => PostStatus::Published, 'published_at' => now()->subDay(), 'body' => 'x']);
    contentPost(['title' => 'Bozza segreta', 'status' => PostStatus::Draft, 'body' => 'x']);

    Auth::logout();

    $this->get('/')->assertOk()
        ->assertSee('I più letti')->assertSee('Il più letto')->assertSee('5.000 impressioni')
        ->assertSee('Gli ultimi')->assertSee('Uscito ieri')
        ->assertSee('Tutti i post (2)')
        ->assertDontSee('Bozza segreta');

    expect(Auth::check())->toBeFalse();
});

it('l\'archivio mostra le immagini dei post pubblici e nient\'altro', function () {
    ContentProfile::current()->update(['public_archive' => true]);
    Storage::disk('local')->put('content/a/foto.png', 'png');
    Storage::disk('local')->put('content/a/deck.pdf', 'pdf');
    Storage::disk('local')->put('content/b/segreta.png', 'png');

    $post = contentPost(['title' => 'Con foto', 'status' => PostStatus::Published, 'published_at' => now(), 'body' => 'x', 'attachments' => ['content/a/deck.pdf', 'content/a/foto.png']]);
    $bozza = contentPost(['title' => 'Bozza', 'status' => PostStatus::Draft, 'body' => 'x', 'attachments' => ['content/b/segreta.png']]);

    Auth::logout();

    $this->get('/contenuti/'.$post->slug)->assertOk()
        ->assertSee(route('content.archive.image', [$post->slug, 0]))
        ->assertSee('og:image', false);

    $this->get(route('content.archive.image', [$post->slug, 0]))->assertOk()->assertHeader('Cache-Control', 'max-age=604800, public');
    // Il PDF non è fra le immagini, quindi l'indice 1 non esiste.
    $this->get(route('content.archive.image', [$post->slug, 1]))->assertNotFound();
    $this->get(route('content.archive.image', [$bozza->slug, 0]))->assertNotFound();
});

it('la homepage elenca gli articoli sulle testate, dal più recente', function () {
    ContentProfile::current()->update(['public_archive' => true]);
    PressArticle::create(['title' => 'Articolo di aprile', 'outlet' => 'Agenda Digitale', 'url' => 'https://example.test/a', 'published_at' => '2026-04-07', 'coauthors' => 'Simone Ianniello']);
    PressArticle::create(['title' => 'Articolo di novembre', 'outlet' => 'Agenda Digitale', 'url' => 'https://example.test/b', 'published_at' => '2026-11-20']);

    Livewire::test(ManagePressArticles::class)->assertSuccessful()->assertSee('Articolo di aprile');

    Auth::logout();

    $this->get('/')->assertOk()
        ->assertSeeInOrder(['I miei post', 'I miei articoli', 'Articolo di novembre', 'Articolo di aprile', 'La mia esperienza'])
        ->assertSee('con Simone Ianniello');
});

it('senza archivio pubblico la homepage resta e i post spariscono', function () {
    contentPost(['title' => 'Uscito ieri', 'status' => PostStatus::Published, 'published_at' => now()->subDay(), 'body' => 'x']);
    Auth::logout();

    $this->get('/')->assertOk()->assertSee('Giorgio Giotto')->assertDontSee('Uscito ieri')->assertDontSee('Tutti i post');
});

it('senza la spunta sul profilo l\'archivio non esiste', function () {
    Auth::logout();
    $this->get('/contenuti')->assertNotFound();
});

it('le impostazioni si salvano dal profilo e il token non torna nel browser', function () {
    Livewire::test(ContentProfilePage::class)
        ->assertSet('data.personal_ticketing_token', null)
        ->set('data.substack_feed_url', 'https://esempio.substack.com/feed')
        ->set('data.weekly_target', 3)
        ->set('data.public_archive', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('data.personal_ticketing_token', null);

    $profilo = ContentProfile::current()->fresh();

    expect($profilo->substack_feed_url)->toBe('https://esempio.substack.com/feed')
        ->and($profilo->weekly_target)->toBe(3)
        ->and($profilo->public_archive)->toBeTrue()
        // Lasciato vuoto, il token salvato resta.
        ->and($profilo->personal_ticketing_token)->toBe('segreto')
        ->and(ContentProfile::archiveOwner()?->is($this->user))->toBeTrue();

    $grezzo = DB::table('content_profiles')->where('id', $profilo->id)->value('personal_ticketing_token');
    expect($grezzo)->not->toContain('segreto');
});

it('l\'archivio pubblico può essere di una persona sola', function () {
    ContentProfile::current()->update(['public_archive' => true]);

    $this->actingAs(User::factory()->create());

    Livewire::test(ContentProfilePage::class)
        ->set('data.public_archive', true)
        ->call('save')
        ->assertHasErrors(['data.public_archive']);

    expect(ContentProfile::archiveOwner()?->is($this->user))->toBeTrue();
});

it('il token di Personal Ticketing di una persona non vale per un\'altra', function () {
    Http::fake();

    $this->actingAs(User::factory()->create());
    $risultato = app(StartInterviewTool::class)->run([]);

    Http::assertNothingSent();
    expect($risultato->isError)->toBeFalse()
        ->and(ContentInterview::query()->first()->digest_status)->toBe('skipped');
});

it('il feed Substack si legge per ogni persona che l\'ha impostato', function () {
    Http::fake(['esempio.substack.com/*' => Http::response('<rss><channel></channel></rss>')]);
    ContentProfile::current()->update(['substack_feed_url' => 'https://esempio.substack.com/feed']);
    Auth::logout();

    $this->artisan('content:sync-substack')->assertSuccessful()->expectsOutputToContain('giorgio@example.test');
    Http::assertSent(fn ($r) => $r->url() === 'https://esempio.substack.com/feed');
});

it('il promemoria parte solo se la settimana prossima è sotto l\'obiettivo', function () {
    Notification::fake();
    contentPost(['status' => PostStatus::Scheduled, 'planned_for' => now()->startOfWeek()->addWeek()->addDay()]);

    $this->artisan('content:remind-cadence')->assertSuccessful();
    Notification::assertSentTo($this->user, ContentCadenceReminder::class);

    Notification::fake();
    $this->actingAs($this->user);
    contentPost(['status' => PostStatus::Scheduled, 'planned_for' => now()->startOfWeek()->addWeek()->addDays(3)]);

    $this->artisan('content:remind-cadence')->assertSuccessful();
    Notification::assertNothingSent();
});

it('il profilo conserva la versione precedente', function () {
    $profilo = ContentProfile::current();
    $profilo->update(['body' => 'prima']);
    $profilo->update(['body' => 'dopo']);

    expect(ContentProfileVersion::query()->pluck('body')->all())->toContain('prima');
});

it('apre le pagine del modulo', function () {
    $p = contentPost(['status' => PostStatus::Review, 'planned_for' => now()]);

    Livewire::test(ContentBoard::class)->assertSuccessful()->assertSee($p->title);
    Livewire::test(ContentCalendar::class)->assertSuccessful()->assertSee($p->title);
    Livewire::test(ContentInterviews::class)->assertSuccessful();
    Livewire::test(ContentProfilePage::class)->assertSuccessful();
    Livewire::test(ListContentPosts::class)->assertSuccessful()->assertSee($p->title);
    Livewire::test(EditContentPost::class, ['record' => $p->getRouteKey()])->assertSuccessful();
});

it('dalla board non si pubblica spostando una carta', function () {
    $p = contentPost(['status' => PostStatus::Review]);

    Livewire::test(ContentBoard::class)->call('move', $p->id, 'published');
    expect($p->fresh()->status)->toBe(PostStatus::Review);

    Livewire::test(ContentBoard::class)->call('move', $p->id, 'scheduled');
    expect($p->fresh()->status)->toBe(PostStatus::Scheduled);
});

it('la chat dei contenuti porta solo i suoi strumenti e il profilo editoriale', function () {
    Livewire::test(ContentAssistant::class)->assertSuccessful()->assertSee('intervista di questa settimana');

    $nomi = collect(Topic::Content->tools())->map->name();

    expect($nomi)->toContain('avvia_intervista', 'salva_bozza', 'post_di_riferimento')
        ->and($nomi)->not->toContain('registra_pasto', 'cerca_movimenti')
        ->and($nomi->duplicates())->toBeEmpty()
        ->and(Topic::Content->staticPrompt())->toContain('UNA domanda alla volta');
});

it('la scheda del post mostra il controllo del testo', function () {
    $p = contentPost(['body' => 'Un testo breve — con un trattino.']);

    Livewire::test(EditContentPost::class, ['record' => $p->getRouteKey()])
        ->assertSuccessful()
        ->assertSee('Controllo del testo')
        ->assertSee('Da correggere');
});

it('l\'intervista parte subito e gli spunti arrivano quando le schede sono pronte', function () {
    Queue::fake();
    Http::fake([
        'pt.test/api/content-digests' => Http::response(['id' => 9, 'status' => 'pending'], 202),
        'pt.test/api/content-digests/9' => Http::sequence()
            ->push(['id' => 9, 'status' => 'pending', 'items' => []])
            ->push(['id' => 9, 'status' => 'ready', 'items' => [
                ['theme' => 'Preventivi scomposti', 'angle' => 'Separare le voci', 'dossier' => '## Contesto', 'pillar' => null, 'source_kind' => 'meeting', 'event_date' => null],
            ]]),
    ]);

    $risultato = app(StartInterviewTool::class)->run([]);
    $intervista = ContentInterview::query()->first();

    expect($risultato->content)->toContain('in preparazione')
        ->and($intervista->digest_status)->toBe('pending')
        ->and($intervista->digest_id)->toBe(9)
        ->and(ContentPrompt::context())->toContain('in preparazione');
    Queue::assertPushed(FetchDigestJob::class);

    // Primo giro: non è pronto, il job si rimette in coda.
    (new FetchDigestJob($this->user->id, $intervista->id))->handle(app(PersonalTicketing::class));
    Queue::assertPushed(FetchDigestJob::class, fn (FetchDigestJob $j): bool => $j->attempt === 2);
    expect($intervista->fresh()->digest_status)->toBe('pending');

    // Secondo giro: pronto, gli spunti entrano fra le fonti.
    (new FetchDigestJob($this->user->id, $intervista->id, 2))->handle(app(PersonalTicketing::class));
    expect($intervista->fresh()->digest_status)->toBe('ready')
        ->and(ContentSource::query()->where('kind', 'personal_ticketing')->value('title'))->toBe('Preventivi scomposti')
        ->and(auth()->id())->toBe($this->user->id);
});

it('il ritiro del digest si arrende dopo mezz\'ora', function () {
    Queue::fake();
    Http::fake(['pt.test/*' => Http::response(['id' => 9, 'status' => 'pending', 'items' => []])]);
    $intervista = ContentInterview::create(['since' => now()->subDays(7), 'started_at' => now(), 'digest_status' => 'pending', 'digest_id' => 9]);

    (new FetchDigestJob($this->user->id, $intervista->id, FetchDigestJob::MAX_ATTEMPTS))->handle(app(PersonalTicketing::class));

    expect($intervista->fresh()->digest_status)->toBe('failed');
    Queue::assertNothingPushed();
});
