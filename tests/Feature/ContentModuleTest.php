<?php

use App\Assistant\Tools\Content\CreateIdeaTool;
use App\Assistant\Tools\Content\FinishInterviewTool;
use App\Assistant\Tools\Content\SaveDraftTool;
use App\Assistant\Tools\Content\StartInterviewTool;
use App\Assistant\Tools\Content\UpdatePostTool;
use App\Assistant\Topic;
use App\Content\Channel;
use App\Content\LinkedIn;
use App\Content\MetricsCsv;
use App\Content\NotionExport;
use App\Content\PostStatus;
use App\Filament\Pages\ContentAssistant;
use App\Filament\Pages\ContentBoard;
use App\Filament\Pages\ContentCalendar;
use App\Filament\Pages\ContentInterviews;
use App\Filament\Pages\ContentProfilePage;
use App\Filament\Resources\ContentPosts\Pages\EditContentPost;
use App\Filament\Resources\ContentPosts\Pages\ListContentPosts;
use App\Models\ContentAccount;
use App\Models\ContentInterview;
use App\Models\ContentMetric;
use App\Models\ContentPost;
use App\Models\ContentProfile;
use App\Models\ContentProfileVersion;
use App\Models\ContentSource;
use App\Models\User;
use App\Notifications\ContentCadenceReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    config([
        'content.disk' => 'local',
        'content.personal_ticketing.url' => 'https://pt.test',
        'content.personal_ticketing.token' => 'segreto',
        'content.personal_ticketing.poll_every' => 0,
        'content.personal_ticketing.poll_for' => 5,
    ]);

    $this->user = User::factory()->create(['email' => 'giorgio@example.test', 'app_authentication_secret' => 'PROVA']);
    $this->actingAs($this->user);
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
                ['theme' => 'Cut-over con anagrafiche sporche', 'angle' => 'Pulire prima di migrare', 'pillar' => 'Processi e sistemi', 'source_kind' => 'meeting', 'event_date' => null],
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
        && $r['pillars'] === ContentProfile::DEFAULT_PILLARS);
});

it('l\'intervista prosegue anche se Personal Ticketing non risponde', function () {
    Http::fake(['pt.test/*' => Http::response([], 403)]);

    $risultato = app(StartInterviewTool::class)->run([]);

    expect($risultato->isError)->toBeFalse()
        ->and($risultato->content)->toContain('non disponibili')
        ->and(ContentInterview::query()->first()->digest_error)->toContain('content:read');
});

it('il periodo dell\'intervista parte dalla precedente', function () {
    config(['content.personal_ticketing.url' => null]);

    ContentInterview::create(['since' => now()->subDays(20), 'started_at' => now()->subDays(12), 'finished_at' => now()->subDays(12), 'commitments' => ['Mandare la foto della fiera']]);

    $risultato = app(StartInterviewTool::class)->run([]);
    $nuova = ContentInterview::query()->latest('id')->first();

    expect($nuova->since->toDateString())->toBe(now()->subDays(12)->toDateString())
        ->and($risultato->content)->toContain('Mandare la foto della fiera');
});

it('dall\'intervista nascono idee, bozze e impegni', function () {
    config(['content.personal_ticketing.url' => null]);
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

it('importa le statistiche da CSV abbinandole al link', function () {
    $p = contentPost(['status' => PostStatus::Published]);
    $p->channels()->create(['channel' => Channel::LinkedInPost, 'url' => 'https://lnkd.in/p/abc']);

    $csv = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($csv, "Link;Impressioni;Reazioni;Commenti;Data\nhttps://lnkd.in/p/abc;1.234;40;3;20/11/2026\nhttps://lnkd.in/p/altro;5;1;0;20/11/2026\n");

    $esito = app(MetricsCsv::class)->import($csv);

    expect($esito['imported'])->toBe(1)
        ->and($esito['unmatched'])->toBe(['https://lnkd.in/p/altro'])
        ->and($p->fresh()->latestImpressions())->toBe(1234)
        ->and(ContentMetric::query()->first()->measured_on->toDateString())->toBe('2026-11-20');
});

it('conta per le impressioni solo l\'ultima lettura di ogni canale', function () {
    $p = contentPost(['status' => PostStatus::Published]);
    $p->metrics()->create(['channel' => Channel::LinkedInPost, 'measured_on' => '2026-11-01', 'impressions' => 100]);
    $p->metrics()->create(['channel' => Channel::LinkedInPost, 'measured_on' => '2026-11-10', 'impressions' => 300]);

    expect($p->fresh()->latestImpressions())->toBe(300);
});

it('l\'archivio pubblico mostra i pubblicati, i più letti in alto, e niente del resto', function () {
    config(['content.archive_owner_email' => 'giorgio@example.test']);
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

it('senza proprietario configurato l\'archivio non esiste', function () {
    config(['content.archive_owner_email' => null]);
    $this->get('/contenuti')->assertNotFound();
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
