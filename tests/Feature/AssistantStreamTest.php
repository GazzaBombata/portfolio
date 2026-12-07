<?php

use App\Assistant\Runner;
use App\Assistant\Topic;
use App\Assistant\TurnStopped;
use App\Assistant\TurnStream;
use App\Filament\Pages\FinanceAssistant;
use App\Filament\Pages\HealthAssistant;
use App\Jobs\RunAssistantTurn;
use App\Models\AssistantMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
| La risposta che si scrive mentre la si guarda.
|
| Fra il worker e il browser c'è una riga di tabella: il job ci versa il testo e
| gli strumenti mentre arrivano (TurnStream), la pagina la ricarica. Qui si
| guardano le tre cose che si rompono senza farsi vedere: lo stream ricomposto
| male, uno stop che il turno non rispetta, e il messaggio scritto durante la
| risposta che sparisce.
*/

beforeEach(function () {
    $this->user = User::factory()->create(['app_authentication_secret' => 'PROVA']);
    $this->actingAs($this->user);
});

function evento(array $dati): object
{
    return json_decode(json_encode($dati));
}

/** Gli eventi di una risposta con un po' di testo e una chiamata a uno strumento. */
function eventiConStrumento(bool $argomentiInteri = true): array
{
    return [
        evento(['type' => 'message_start', 'message' => ['usage' => ['inputTokens' => 1200, 'cacheReadInputTokens' => 300, 'cacheCreationInputTokens' => 0, 'outputTokens' => 1]]]),
        evento(['type' => 'content_block_start', 'index' => 0, 'contentBlock' => ['type' => 'thinking']]),
        evento(['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'thinking_delta', 'thinking' => 'Serve ottobre.']]),
        evento(['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'signature_delta', 'signature' => 'firma']]),
        evento(['type' => 'content_block_start', 'index' => 1, 'contentBlock' => ['type' => 'text']]),
        evento(['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'text_delta', 'text' => 'Guardo i movimenti ']]),
        evento(['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'text_delta', 'text' => 'di ottobre.']]),
        evento(['type' => 'content_block_start', 'index' => 2, 'contentBlock' => ['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'cerca_movimenti']]),
        evento(['type' => 'content_block_delta', 'index' => 2, 'delta' => ['type' => 'input_json_delta', 'partialJSON' => '{"dal":"2026-10-01",']]),
        evento(['type' => 'content_block_delta', 'index' => 2, 'delta' => ['type' => 'input_json_delta', 'partialJSON' => $argomentiInteri ? '"al":"2026-10-31"}' : '"al":"2026-']]),
        evento(['type' => 'message_delta', 'delta' => ['stopReason' => 'tool_use'], 'usage' => ['outputTokens' => 85]]),
    ];
}

function ricomponi(array $eventi, ?callable $onText = null, ?callable $onToolStart = null): array
{
    $runner = new Runner('chiave-finta', 'claude-sonnet-5-5');
    $stato = ['blocks' => [], 'usage' => null, 'output' => 0, 'stopReason' => 'end_turn'];

    (new ReflectionMethod(Runner::class, 'assemble'))->invokeArgs($runner, [$eventi, &$stato, $onText, $onToolStart]);

    return [$runner, $stato];
}

it('passa il testo mentre arriva e il nome dello strumento prima dei suoi argomenti', function () {
    $visto = [];

    [$runner, $stato] = ricomponi(
        eventiConStrumento(),
        function (string $t) use (&$visto) {
            $visto[] = "testo:{$t}";
        },
        function (string $n) use (&$visto) {
            $visto[] = "strumento:{$n}";
        },
    );

    expect($visto)->toBe(['testo:Guardo i movimenti ', 'testo:di ottobre.', 'strumento:cerca_movimenti']);

    $turno = (new ReflectionMethod(Runner::class, 'turn'))->invoke($runner, $stato);

    expect($turno->text)->toBe('Guardo i movimenti di ottobre.')
        ->and($turno->stopReason)->toBe('tool_use')
        ->and($turno->toolUses)->toBe([['id' => 'tu_1', 'name' => 'cerca_movimenti', 'input' => ['dal' => '2026-10-01', 'al' => '2026-10-31']]])
        // Il ragionamento torna al giro dopo con la sua firma, o l'API rifiuta.
        ->and($turno->content[0])->toBe(['type' => 'thinking', 'thinking' => 'Serve ottobre.', 'signature' => 'firma']);
});

it('scarta una chiamata a uno strumento con gli argomenti a metà', function () {
    [$runner, $stato] = ricomponi(eventiConStrumento(argomentiInteri: false));

    $turno = (new ReflectionMethod(Runner::class, 'turn'))->invoke($runner, $stato);

    expect($turno->toolUses)->toBe([])
        ->and(collect($turno->content)->pluck('type')->all())->not->toContain('tool_use');
});

it('conta il consumo di un giro interrotto, stimando l\'output', function () {
    // Lo stop arriva prima di `message_delta`: l'input è già noto, l'output no.
    $eventi = array_slice(eventiConStrumento(), 0, 7);
    [$runner, $stato] = ricomponi($eventi);

    $uso = (new ReflectionMethod(Runner::class, 'usage'))->invoke($runner, $stato);

    expect($uso->inputTokens)->toBe(1200)
        ->and($uso->cacheReadInputTokens)->toBe(300)
        ->and($uso->outputTokens)->toBeGreaterThan(0);
});

it('chiede al modello tabelle per i dati a colonne e un blocco per i testi da incollare', function () {
    $blocchi = (new ReflectionMethod(Runner::class, 'systemBlocks'))->invoke(new Runner('x', 'y'), Topic::Health);

    // Nel blocco statico, quello in cache: non costa niente a ogni domanda.
    expect($blocchi[0]['text'])->toContain('tabella markdown')
        ->toContain('```text')
        ->and($blocchi[0])->toHaveKey('cacheControl');
});

it('versa il testo e gli strumenti nella riga mentre il turno è in corso', function () {
    $riga = AssistantMessage::create(['role' => 'assistant', 'content' => null, 'status' => 'pending']);
    $stream = new TurnStream($riga->id);

    $stream->token('Guardo ');
    $stream->tool('cerca_movimenti');

    $riga->refresh();

    expect($riga->content)->toBe('Guardo ')
        ->and($riga->steps)->toEqual([['tool' => 'cerca_movimenti', 'summary' => null, 'running' => true]]);

    $stream->steps([['tool' => 'cerca_movimenti', 'summary' => '12 movimenti']]);

    expect($riga->refresh()->steps)->toBe([['tool' => 'cerca_movimenti', 'summary' => '12 movimenti']]);
});

it('si ferma senza riscrivere sopra una risposta fermata', function () {
    $riga = AssistantMessage::create(['role' => 'assistant', 'content' => 'Ecco a metà', 'status' => 'pending']);
    $stream = new TurnStream($riga->id);

    $riga->update(['status' => 'stopped']);

    expect(fn () => $stream->tool('cerca_movimenti'))->toThrow(TurnStopped::class)
        ->and($riga->refresh()->content)->toBe('Ecco a metà');
});

it('mostra la risposta a metà, con lo strumento che sta girando', function () {
    AssistantMessage::create(['role' => 'user', 'content' => 'quanto ho speso?', 'status' => 'done']);
    AssistantMessage::create([
        'role' => 'assistant',
        'content' => 'Guardo i movimenti di ottobre.',
        'steps' => [['tool' => 'cerca_movimenti', 'summary' => null, 'running' => true]],
        'status' => 'pending',
    ]);

    $html = Livewire::test(FinanceAssistant::class)->html();

    expect($html)->toContain('Guardo i movimenti di ottobre.')
        ->toContain('is-running')
        ->toContain('ga-stream')
        ->toContain('wire:poll.750ms')
        ->not->toContain('Sto lavorando…');
});

it('non dice «sto lavorando» per sempre su un turno che nessuno ha preso', function () {
    $vecchio = AssistantMessage::create(['role' => 'assistant', 'content' => null, 'status' => 'pending']);
    AssistantMessage::query()->whereKey($vecchio->id)->update(['created_at' => now()->subMinutes(30)]);

    Livewire::test(FinanceAssistant::class)
        ->assertSee('La risposta non è arrivata')
        ->assertDontSee('Sto lavorando');
});

it('mostra una tabella come tabella, con il suo Copia, e il modello sotto la risposta', function () {
    AssistantMessage::create(['topic' => 'health', 'role' => 'user', 'content' => 'come è andata la settimana?', 'status' => 'done']);
    AssistantMessage::create([
        'topic' => 'health',
        'role' => 'assistant',
        'model' => 'claude-haiku-5-5',
        'content' => "| Giorno | Kcal |\n|---|---|\n| lunedì | 2100 |\n| martedì | 1950 |",
        'status' => 'done',
    ]);

    $html = Livewire::test(HealthAssistant::class)->html();

    expect($html)->toContain('<th>Kcal</th>')
        ->toContain('Copia tabella')
        ->toContain('window.gaCopyBlock')
        ->toContain('Copia la risposta')
        ->toContain('Haiku 5.5');
});

it('tiene in attesa il messaggio scritto durante la risposta, e lo manda quando finisce', function () {
    Queue::fake();

    AssistantMessage::create(['role' => 'user', 'content' => 'prima domanda', 'status' => 'done']);
    $inCorso = AssistantMessage::create(['role' => 'assistant', 'content' => null, 'status' => 'pending']);

    $pagina = Livewire::test(FinanceAssistant::class)
        ->set('question', 'e a settembre?')
        ->call('send')
        ->assertSet('queued', 'e a settembre?')
        ->assertSee('In attesa che finisca');

    Queue::assertNothingPushed();

    $inCorso->update(['status' => 'done', 'content' => 'Ottobre: 812 €.']);

    $pagina->call('refreshMessages')->assertSet('queued', '');

    Queue::assertPushed(RunAssistantTurn::class, fn ($job): bool => $job->question === 'e a settembre?');
    expect(AssistantMessage::query()->where('role', 'user')->pluck('content')->all())
        ->toBe(['prima domanda', 'e a settembre?']);
});

it('manda il messaggio in attesa appena si ferma il turno', function () {
    Queue::fake();

    AssistantMessage::create(['role' => 'assistant', 'content' => null, 'status' => 'pending']);

    Livewire::test(FinanceAssistant::class)
        ->set('question', 'lascia stare, dimmi il totale')
        ->call('send')
        ->call('stop')
        ->assertSet('queued', '');

    Queue::assertPushed(RunAssistantTurn::class);
});

/** Un runner che non chiama nessuno: fa quello che gli si dice. */
function runnerFinto(Closure $comportamento): Runner
{
    return new class($comportamento) extends Runner
    {
        public function __construct(private readonly Closure $comportamento)
        {
            parent::__construct('chiave-finta', 'claude-sonnet-5-5');
        }

        public function run(string $question, Topic $topic = Topic::Finance, ?callable $shouldStop = null, ?string $model = null, ?TurnStream $stream = null): array
        {
            return ($this->comportamento)($stream);
        }
    };
}

it('tiene quello che aveva scritto quando lo si ferma a metà', function () {
    $riga = AssistantMessage::create(['role' => 'assistant', 'content' => null, 'status' => 'pending']);

    $runner = runnerFinto(function (TurnStream $stream) use ($riga): array {
        $stream->token('Ad ottobre hai speso 812 €');
        AssistantMessage::query()->whereKey($riga->id)->update(['status' => 'stopped']);

        throw (new TurnStopped)->withChecked('Ad ottobre hai speso 812 €', [['tool' => 'riepilogo_spese', 'summary' => 'ottobre']]);
    });

    (new RunAssistantTurn($this->user->id, $riga->id, 'quanto ho speso?'))->handle($runner);

    $riga->refresh();

    expect($riga->status)->toBe('stopped')
        ->and($riga->content)->toBe('Ad ottobre hai speso 812 €')
        ->and($riga->steps)->toBe([['tool' => 'riepilogo_spese', 'summary' => 'ottobre']]);
});

it('non rimette «fatto» su un turno fermato nell\'ultimo istante', function () {
    $riga = AssistantMessage::create(['role' => 'assistant', 'content' => null, 'status' => 'pending']);

    // Lo stop cade dopo l'ultima scrittura dello stream: il runner arriva in
    // fondo senza accorgersene.
    $runner = runnerFinto(function () use ($riga): array {
        AssistantMessage::query()->whereKey($riga->id)->update(['status' => 'stopped']);

        return ['content' => 'Risposta intera.', 'steps' => []];
    });

    (new RunAssistantTurn($this->user->id, $riga->id, 'domanda'))->handle($runner);

    expect($riga->refresh()->status)->toBe('stopped')
        ->and($riga->content)->toBe('Risposta intera.');
});

it('chiude la risposta quando il worker muore, tenendo quello che aveva scritto', function () {
    $conTesto = AssistantMessage::create(['role' => 'assistant', 'content' => 'Mezza risposta', 'status' => 'pending']);
    $vuota = AssistantMessage::create(['role' => 'assistant', 'content' => null, 'status' => 'pending']);

    (new RunAssistantTurn($this->user->id, $conTesto->id, 'x'))->failed(new RuntimeException('timeout'));
    (new RunAssistantTurn($this->user->id, $vuota->id, 'x'))->failed(new RuntimeException('timeout'));

    expect($conTesto->refresh()->status)->toBe('stopped')
        ->and($conTesto->content)->toBe('Mezza risposta')
        ->and($vuota->refresh()->status)->toBe('failed');
});

it('non mette nel menu un modello con l\'etichetta ma senza prezzo', function () {
    config(['ai.assistant_models.claude-futuro-9' => 'Futuro 9']);

    expect(Livewire::test(FinanceAssistant::class)->get('modelOptions'))
        ->not->toHaveKey('claude-futuro-9')
        ->toHaveKey('claude-haiku-5-5');
});
