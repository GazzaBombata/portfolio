<?php

use App\Content\PostStatus;
use App\Mcp\Servers\PortfolioServer;
use App\Mcp\Tools\CreateIdeaCardTool;
use App\Mcp\Tools\ReadProfileTool;
use App\Mcp\Tools\UsedSourcesTool;
use App\Models\ContentPost;
use App\Models\ContentProfile;
use App\Models\ContentSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

function mcpCall(?string $token, string $method, array $params = []): TestResponse
{
    return test()->withHeaders(array_filter([
        'Authorization' => $token ? "Bearer {$token}" : null,
        'Accept' => 'application/json, text/event-stream',
    ]))->postJson('/mcp/portfolio', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params]);
}

it('refuses a request without the token, and lets the right one in', function () {
    $user = User::factory()->create();
    Auth::setUser($user);
    $token = ContentProfile::current()->issueMcpToken();
    Auth::forgetGuards();

    mcpCall(null, 'tools/list')->assertStatus(401);
    mcpCall('pf_sbagliato', 'tools/list')->assertStatus(401);

    $tools = collect(mcpCall($token, 'tools/list')->assertOk()->json('result.tools'));

    expect($tools->pluck('name')->all())->toContain('read-profile', 'search-posts', 'create-idea-card', 'list-used-sources')
        ->and($tools->firstWhere('name', 'read-profile')['annotations']['readOnlyHint'] ?? null)->toBeTrue()
        ->and($tools->firstWhere('name', 'create-idea-card')['annotations']['readOnlyHint'] ?? false)->toBeFalse();
});

it('opens only the content of who owns the token', function () {
    $giorgio = User::factory()->create();
    $altro = User::factory()->create();

    Auth::setUser($altro);
    ContentProfile::current()->update(['body' => 'Profilo dell\'altra persona']);
    Auth::setUser($giorgio);
    ContentProfile::current()->update(['body' => 'Scrivo di processi']);
    $token = ContentProfile::current()->issueMcpToken();
    Auth::forgetGuards();

    $text = mcpCall($token, 'tools/call', ['name' => 'read-profile', 'arguments' => (object) []])
        ->assertOk()->json('result.content.0.text');

    expect($text)->toContain('Scrivo di processi')->not->toContain('altra persona');
});

it('makes an idea card with its source, once per source', function () {
    $user = User::factory()->create();

    PortfolioServer::actingAs($user)->tool(CreateIdeaCardTool::class, [
        'title' => 'Il preventivo che nessuno legge',
        'angle' => 'Un episodio della riunione di ieri.',
        'context' => 'Il cliente ha detto che il PDF non lo apre nessuno.',
        'source_ref' => 'session:686',
        'source_title' => 'Call con il fornitore',
    ])->assertOk()->assertSee('colonna Idea');

    Auth::setUser($user);
    $post = ContentPost::query()->sole();
    expect($post->status)->toBe(PostStatus::Idea)
        ->and(ContentSource::query()->sole()->only(['kind', 'reference', 'content_post_id']))
        ->toBe(['kind' => 'personal_ticketing', 'reference' => 'session:686', 'content_post_id' => $post->id]);

    PortfolioServer::actingAs($user)->tool(CreateIdeaCardTool::class, [
        'title' => 'Di nuovo', 'angle' => 'Uguale.', 'source_ref' => 'session:686',
    ])->assertHasErrors();

    PortfolioServer::actingAs($user)->tool(UsedSourcesTool::class, [])->assertSee('session:686');
});

it('refuses a source that is not a meeting or a ticket', function () {
    PortfolioServer::actingAs(User::factory()->create())->tool(CreateIdeaCardTool::class, [
        'title' => 'X', 'angle' => 'Y', 'source_ref' => 'https://example.com',
    ])->assertHasErrors();
});

it('reads the profile through the server', function () {
    $user = User::factory()->create();
    Auth::setUser($user);
    ContentProfile::current()->update(['body' => 'Tono asciutto']);

    PortfolioServer::actingAs($user)->tool(ReadProfileTool::class, [])->assertOk()->assertSee('Tono asciutto');
});
