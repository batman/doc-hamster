<?php

declare(strict_types=1);

use App\Domain\Assistant\DuplicateFinder;
use App\Domain\Assistant\Proposal;
use App\Domain\Banking\BankAccount;
use App\Domain\Banking\Transaction;
use App\Domain\Banking\TransactionMatch;
use App\Domain\Documents\Document;
use App\Domain\Documents\DocumentFile;
use App\Domain\Documents\Folder;
use App\Domain\Log\LogEntry;
use App\Domain\Org\CurrentOrg;
use App\Domain\Org\Membership;
use App\Domain\Org\RoleRight;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
| D-040: an assistant connects by clicks – only while the owner keeps the door open with at least one ticked right; it
| registers itself, a person allows it on the consent page, the code needs its PKCE verifier and works once, the MCP
| address speaks with the token, it changes nothing itself but files proposals the owner takes over, a refresh replaces
| both tokens, closing the door disconnects it.
*/
uses(RefreshDatabase::class)->group('db');

const CALLBACK = 'https://assistant.example.com/callback';

beforeEach(function (): void {
    Storage::fake('local');
    $this->owner = Membership::factory()->owner()->create();
    app(CurrentOrg::class)->set($this->owner);
    $account = BankAccount::query()->create(['name' => 'Giro', 'currency' => 'EUR']);
    $this->booking = Transaction::query()->create(['bank_account_id' => $account->id, 'booking_date' => '2026-11-02', 'amount_minor' => -5400,
        'currency' => 'EUR', 'counterparty' => 'Muster GmbH', 'fingerprint' => Str::random(24)]);
    $this->document = Document::query()->create(['uploaded_by' => $this->owner->user_id, 'title' => 'rechnung.pdf']);
});

function challengeOf(string $verifier): string
{
    return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
}

/** Registers the assistant, allows it on the consent page and returns its client id and the code. */
function allowAssistant(Membership $member, string $verifier): array
{
    app('auth')->forgetGuards();
    $clientId = test()->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [CALLBACK], 'token_endpoint_auth_method' => 'none'])
        ->assertCreated()->json('client_id');
    $ask = ['response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => CALLBACK, 'state' => 'xyz',
        'code_challenge' => challengeOf($verifier), 'code_challenge_method' => 'S256'];
    test()->actingAs($member->user)->get('/oauth/authorize?'.http_build_query($ask))->assertOk()->assertSee('„Claude“ möchte auf docHamster zugreifen');
    $page = test()->post('/oauth/authorize', [...$ask, 'decision' => 'allow'])->assertOk()->getContent();
    preg_match('/code=([A-Za-z0-9]+)/', $page, $match);
    expect($page)->toContain('state=xyz')->and($match)->not->toBeEmpty();
    app('auth')->forgetGuards();

    return [$clientId, $match[1]];
}

function mcp(string $token, string $method, array $params = []): array
{
    return test()->withToken($token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params])->assertOk()->json();
}

it('stays closed until the owner opens it, and only the owner may', function (): void {
    $this->get('/.well-known/oauth-authorization-server')->assertNotFound();
    $this->postJson('/oauth/register', ['redirect_uris' => [CALLBACK]])->assertNotFound();

    $member = Membership::factory()->create(['org_id' => $this->owner->org_id]);
    $this->actingAs($member->user)->get('/settings/assistant')->assertForbidden();
    // Nothing ticked: "An" stays closed.
    $this->actingAs($this->owner->user)->postJson('/settings/assistant', ['on' => '1'])->assertOk();
    $this->get('/.well-known/oauth-authorization-server')->assertNotFound();
    $this->actingAs($this->owner->user)->postJson('/settings/assistant', ['on' => '1', 'rights' => ['read']])->assertOk();

    $this->get('/.well-known/oauth-authorization-server')->assertOk()
        ->assertJson(['token_endpoint' => route('oauth.token'), 'code_challenge_methods_supported' => ['S256']]);
    $this->get('/.well-known/oauth-protected-resource/mcp')->assertOk()->assertJson(['resource' => route('mcp')]);
});

it('connects by consent with PKCE, files a proposal the owner takes over, refreshes, and closing disconnects', function (): void {
    $this->actingAs($this->owner->user)->postJson('/settings/assistant', ['on' => '1', 'rights' => ['read', 'link']])->assertOk();
    $verifier = Str::random(64);
    [$clientId, $code] = allowAssistant($this->owner, $verifier);

    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'])->assertUnauthorized()
        ->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="'.route('oauth.resource', ['path' => 'mcp']).'"');
    $exchange = ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => CALLBACK, 'client_id' => $clientId];
    $this->post('/oauth/token', [...$exchange, 'code_verifier' => Str::random(64)])->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
    // A wrong verifier used the code up: the next one comes from a fresh consent.
    [$clientId, $code] = allowAssistant($this->owner, $verifier);
    $exchange = [...$exchange, 'client_id' => $clientId, 'code' => $code];
    $tokens = $this->post('/oauth/token', [...$exchange, 'code_verifier' => $verifier])->assertOk()->json();
    expect($tokens)->toMatchArray(['token_type' => 'Bearer', 'expires_in' => 3600]);
    $this->post('/oauth/token', [...$exchange, 'code_verifier' => $verifier])->assertStatus(400);

    expect(mcp($tokens['access_token'], 'initialize', ['protocolVersion' => '2025-06-18'])['result']['protocolVersion'])->toBe('2025-06-18')
        ->and(array_column(mcp($tokens['access_token'], 'tools/list')['result']['tools'], 'name'))->toContain('list_transactions', 'propose_link')->not->toContain('propose_delete');
    $filed = mcp($tokens['access_token'], 'tools/call', ['name' => 'propose_link', 'arguments' => ['transaction_id' => $this->booking->id, 'document_id' => $this->document->id, 'reason' => 'Betrag passt.']]);
    expect($filed['result']['isError'])->toBeFalse();
    app(CurrentOrg::class)->set($this->owner);
    expect(TransactionMatch::query()->count())->toBe(0);
    $proposal = Proposal::query()->firstOrFail();
    expect($proposal->status)->toBe('open')->and($proposal->reason)->toBe('Betrag passt.');
    // Filed twice: still one.
    mcp($tokens['access_token'], 'tools/call', ['name' => 'propose_link', 'arguments' => ['transaction_id' => $this->booking->id, 'document_id' => $this->document->id, 'reason' => 'x']]);
    expect(Proposal::query()->count())->toBe(1);
    $this->actingAs($this->owner->user)->get('/proposals')->assertOk()->assertSee('Betrag passt.');
    $this->post("/proposals/{$proposal->id}/accept")->assertRedirect('/proposals');
    expect(TransactionMatch::query()->where('transaction_id', $this->booking->id)->value('state'))->toBe(TransactionMatch::CONFIRMED)
        ->and($proposal->fresh()->status)->toBe('accepted');
    app('auth')->forgetGuards();

    $fresh = $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId])->assertOk()->json();
    $this->withToken($tokens['access_token'])->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();
    expect(mcp($fresh['access_token'], 'ping'))->toHaveKey('result');

    app('auth')->forgetGuards();
    $this->actingAs($this->owner->user)->postJson('/settings/assistant', ['on' => '0'])->assertOk();
    app('auth')->forgetGuards();
    $this->withToken($fresh['access_token'])->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();
    $this->get('/.well-known/oauth-authorization-server')->assertNotFound();
});

it('offers only what the owner ticked', function (): void {
    $this->actingAs($this->owner->user)->postJson('/settings/assistant', ['on' => '1', 'rights' => ['read']])->assertOk();
    $verifier = Str::random(64);
    [$clientId, $code] = allowAssistant($this->owner, $verifier);
    $token = $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => CALLBACK,
        'client_id' => $clientId, 'code_verifier' => $verifier])->assertOk()->json('access_token');

    $open = mcp($token, 'tools/call', ['name' => 'list_transactions', 'arguments' => ['status' => 'open']]);
    expect($open['result']['isError'])->toBeFalse()->and($open['result']['content'][0]['text'])->toContain($this->booking->id);
    expect(array_column(mcp($token, 'tools/list')['result']['tools'], 'name'))->not->toContain('propose_link');
    $refused = mcp($token, 'tools/call', ['name' => 'propose_link', 'arguments' => ['transaction_id' => $this->booking->id, 'document_id' => $this->document->id, 'reason' => 'x']]);
    expect($refused['result']['isError'])->toBeTrue()->and($refused['result']['content'][0]['text'])->toContain('nicht angehakt');
});

it('shows a page picture with its right and straightens a photo by proposal, keeping the original (stage 2)', function (): void {
    // A synthetic photo: grey, 400 x 300.
    $image = imagecreatetruecolor(400, 300);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 200, 200));
    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();
    Storage::disk('local')->put('photo.jpg', $jpeg);
    $file = DocumentFile::query()->create(['org_id' => $this->owner->org_id, 'document_id' => $this->document->id, 'path' => 'photo.jpg', 'mime' => 'image/jpeg',
        'size' => strlen($jpeg), 'sha256' => hash('sha256', $jpeg), 'page_no' => 1, 'kind' => 'original']);

    $this->actingAs($this->owner->user)->postJson('/settings/assistant', ['on' => '1', 'rights' => ['read', 'images', 'straighten']])->assertOk();
    $verifier = Str::random(64);
    [$clientId, $code] = allowAssistant($this->owner, $verifier);
    $token = $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => CALLBACK,
        'client_id' => $clientId, 'code_verifier' => $verifier])->assertOk()->json('access_token');

    $look = mcp($token, 'tools/call', ['name' => 'get_page_image', 'arguments' => ['document_id' => $this->document->id]]);
    expect($look['result']['content'][0])->toMatchArray(['type' => 'image', 'mimeType' => 'image/jpeg'])
        ->and(bin2hex(substr((string) base64_decode($look['result']['content'][0]['data'], true), 0, 2)))->toBe('ffd8');
    $filed = mcp($token, 'tools/call', ['name' => 'propose_straighten', 'arguments' => ['document_id' => $this->document->id,
        'angle' => 4, 'cx' => 0.5, 'cy' => 0.5, 'w' => 0.6, 'h' => 0.8, 'reason' => 'Um 4° schief, breiter Rand.']]);
    expect($filed['result']['isError'])->toBeFalse();

    app(CurrentOrg::class)->set($this->owner);
    $proposal = Proposal::query()->where('kind', Proposal::STRAIGHTEN)->firstOrFail();
    $this->actingAs($this->owner->user)->get("/proposals/{$proposal->id}/preview/after")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->post("/proposals/{$proposal->id}/accept")->assertRedirect('/proposals');

    $file->refresh();
    expect($proposal->fresh()->status)->toBe('accepted')->and($file->path)->not->toBe('photo.jpg')
        ->and(Document::query()->withTrashed()->where('original_of', $this->document->id)->exists())->toBeTrue();
    $size = getimagesizefromstring((string) Storage::disk('local')->get($file->path));
    // 0.6 x 400 wide and 0.8 x 300 high, cut out of the turned picture.
    expect($size[0])->toBe(240)->and($size[1])->toBe(240);
});

it('lets a role with "Vorschläge bearbeiten" handle proposals with its own rights only (A57)', function (): void {
    $proposal = Proposal::query()->create(['kind' => Proposal::LINK, 'payload' => ['document_id' => $this->document->id, 'transaction_id' => $this->booking->id],
        'fingerprint' => str_repeat('a', 64), 'status' => Proposal::OPEN, 'reason' => 'Betrag passt.']);
    $plain = Membership::factory()->withRights(RoleRight::ViewAll)->create(['org_id' => $this->owner->org_id]);
    $this->actingAs($plain->user)->get('/proposals')->assertForbidden();

    $staff = Membership::factory()->withRights(RoleRight::ViewAll, RoleRight::Proposals)->create(['org_id' => $this->owner->org_id]);
    $this->actingAs($staff->user)->get('/proposals')->assertOk()->assertSee('Betrag passt.');
    // The Einstellungen tile "Assistenten" (settings/assistant) leads them to the Vorschläge, never to the door page.
    $this->get('/settings/assistant')->assertRedirect('/proposals');
    $this->get('/settings')->assertOk()->assertSee(route('proposals.index'), false);
    $this->post('/settings/assistant', ['on' => '1'])->assertForbidden();
    // Linking needs "Bank": the click fails with the reason, nothing is linked.
    $this->post("/proposals/{$proposal->id}/accept")->assertRedirect('/proposals');
    expect($proposal->fresh()->status)->toBe('failed')->and(TransactionMatch::query()->count())->toBe(0);
});

it('reads the Logbuch without private folders and proposes a new folder with its documents (points 32, 33)', function (): void {
    $private = Folder::query()->create(['name' => 'Privat', 'is_private' => true]);
    $hidden = Document::query()->create(['uploaded_by' => $this->owner->user_id, 'title' => 'ausweis.jpg', 'folder_id' => $private->id]);
    LogEntry::write('general', 'warning', 'Hochgeladen nach „Posteingang“: 2 fertig', 'document.upload_batch', body: "Hochgeladen:\n- a.pdf");
    LogEntry::write('general', 'event', 'Privat hochgeladen', 'document.uploaded', documentId: $hidden->id);

    $this->actingAs($this->owner->user)->postJson('/settings/assistant', ['on' => '1', 'rights' => ['read', 'log', 'folders']])->assertOk();
    $verifier = Str::random(64);
    [$clientId, $code] = allowAssistant($this->owner, $verifier);
    $token = $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => CALLBACK,
        'client_id' => $clientId, 'code_verifier' => $verifier])->assertOk()->json('access_token');

    $log = json_decode(mcp($token, 'tools/call', ['name' => 'read_log', 'arguments' => ['book' => 'general']])['result']['content'][0]['text'], true);
    expect(array_column($log['data'], 'text'))->toContain('Hochgeladen nach „Posteingang“: 2 fertig')->not->toContain('Privat hochgeladen')
        ->and(collect($log['data'])->firstWhere('event', 'document.upload_batch')['body'])->toContain('a.pdf');

    $taken = mcp($token, 'tools/call', ['name' => 'propose_folder_create', 'arguments' => ['name' => 'Versicherungen', 'document_ids' => [$this->document->id], 'reason' => 'Zwei Policen.']]);
    expect($taken['result']['isError'])->toBeFalse();
    $refused = mcp($token, 'tools/call', ['name' => 'propose_folder_create', 'arguments' => ['name' => 'X', 'document_ids' => [$hidden->id], 'reason' => 'x']]);
    expect($refused['result']['isError'])->toBeTrue();

    $proposal = Proposal::query()->where('kind', Proposal::FOLDER_CREATE)->firstOrFail();
    app('auth')->forgetGuards();
    $this->actingAs($this->owner->user)->post("/proposals/{$proposal->id}/accept")->assertRedirect();
    $folder = Folder::query()->where('name', 'Versicherungen')->firstOrFail();
    expect($this->document->refresh()->folder_id)->toBe($folder->id);

    // A name that is taken on the same level is refused (any case).
    Folder::query()->create(['name' => 'Verträge']);
    $again = mcp($token, 'tools/call', ['name' => 'propose_folder_rename', 'arguments' => ['folder_id' => $folder->id, 'name' => 'VERTRÄGE', 'reason' => 'x']]);
    expect($again['result']['isError'])->toBeTrue();
});

/** Connects an assistant with these rights and returns its token. */
function assistantToken(Membership $owner, array $rights): string
{
    test()->actingAs($owner->user)->postJson('/settings/assistant', ['on' => '1', 'rights' => $rights])->assertOk();
    $verifier = Str::random(64);
    [$clientId, $code] = allowAssistant($owner, $verifier);

    return test()->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => CALLBACK,
        'client_id' => $clientId, 'code_verifier' => $verifier])->assertOk()->json('access_token');
}

it('uploads into the Posteingang only with the right, never twice, and asks before bringing a file back from the Papierkorb (point 45)', function (): void {
    $folder = Folder::query()->create(['name' => 'Belege Café']);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $upload = static fn (string $token, string $content, string $mime = 'image/png'): array => mcp($token, 'tools/call', ['name' => 'upload_document', 'arguments' => [
        'filename' => 'beleg.png', 'content' => $content, 'mime_type' => $mime, 'title' => 'Muster Café', 'folder' => 'belege café', 'date' => '2026-11-03',
        'reason' => 'E-Mail von Muster Café, Betreff Beleg, 03.11.2026', 'sure' => true]])['result'];

    // Without the right: not offered, refused.
    $reader = assistantToken($this->owner, ['read']);
    expect(array_column(mcp($reader, 'tools/list')['result']['tools'], 'name'))->not->toContain('upload_document');
    expect($upload($reader, base64_encode($png))['content'][0]['text'])->toContain('nicht angehakt');

    $token = assistantToken($this->owner, ['read', 'upload']);
    expect(json_decode(mcp($token, 'tools/call', ['name' => 'whoami', 'arguments' => []])['result']['content'][0]['text'], true)['rights'])->toContain('upload');

    // Too large, not Base64, wrong type: a clear answer, nothing stored.
    expect($upload($token, str_repeat('A', 28_000_000))['content'][0]['text'])->toContain('zu groß')
        ->and($upload($token, base64_encode('Nur ein Text.'), 'application/pdf')['content'][0]['text'])->toContain('Dateityp')
        ->and($upload($token, '%%%')['content'][0]['text'])->toContain('Base64');
    expect(Document::query()->count())->toBe(1);

    // Stored in the Posteingang, source "Assistent"; folder and date wait as proposals.
    $first = $upload($token, base64_encode($png));
    $answer = json_decode($first['content'][0]['text'], true);
    $document = Document::query()->findOrFail($answer['document_id']);
    expect($first['isError'])->toBeFalse()->and($answer['new'])->toBeTrue()
        ->and($document->folder_id)->toBeNull()->and($document->source)->toBe('assistant')->and($document->title)->toBe('Muster Café')
        ->and($document->note)->toContain('E-Mail von Muster Café')
        ->and(Proposal::query()->where('kind', Proposal::MOVE)->value('payload'))->toMatchArray(['document_id' => $document->id, 'folder_id' => $folder->id])
        ->and(Proposal::query()->where('kind', Proposal::CORRECT)->value('payload'))->toMatchArray(['property' => 'invoice_date', 'value' => '2026-11-03']);
    $this->actingAs($this->owner->user)->get('/inbox?source=assistant')->assertOk()->assertSee('Muster Café');

    // The same file again: nothing new, the answer names the document.
    $again = json_decode($upload($token, base64_encode($png))['content'][0]['text'], true);
    expect($again['new'])->toBeFalse()->and($again['document_id'])->toBe($document->id)->and(Document::query()->count())->toBe(2);

    // In the Papierkorb: the person decides – a proposal brings it back into the Posteingang.
    $document->update(['folder_id' => $folder->id]);
    $document->delete();
    $back = json_decode($upload($token, base64_encode($png))['content'][0]['text'], true);
    $proposal = Proposal::query()->findOrFail($back['proposal_id']);
    expect($proposal->kind)->toBe(Proposal::RESTORE)->and(Document::query()->count())->toBe(1);
    $this->actingAs($this->owner->user)->get('/proposals')->assertOk()->assertSee('Aus dem Papierkorb zurückholen?');
    $this->post("/proposals/{$proposal->id}/accept")->assertRedirect('/proposals');
    expect($document->fresh()->trashed())->toBeFalse()->and($document->fresh()->folder_id)->toBeNull();
});

it('files a duplicate pair once whichever side is checked, lets Claude withdraw it and shows fingerprint, source and upload day (points 49-55)', function (): void {
    $older = $this->document;
    $older->forceFill(['created_at' => now()->subDay(), 'ocr_status' => 'done'])->save();
    $newer = Document::query()->create(['uploaded_by' => $this->owner->user_id, 'title' => 'DataWindow', 'original_name' => 'rechnung-kopie.pdf', 'in_print_tray' => true]);
    foreach ([$older, $newer] as $document) {
        DocumentFile::query()->create(['document_id' => $document->id, 'path' => 'x/'.$document->id.'.pdf', 'mime' => 'application/pdf', 'size' => 10, 'sha256' => str_repeat('a', 64)]);
    }
    $finder = app(DuplicateFinder::class);
    $finder->check($newer->id);
    $finder->check($older->id);
    $proposal = Proposal::query()->sole();
    expect($proposal->payload)->toBe(['keep_id' => $older->id, 'remove_id' => $newer->id]);

    // Claude names the pair the other way round: the one proposal comes back.
    $token = assistantToken($this->owner, ['read', 'cleanup']);
    $call = static fn (string $name, array $args): array => json_decode(mcp($token, 'tools/call', ['name' => $name, 'arguments' => $args])['result']['content'][0]['text'], true);
    expect($call('propose_duplicate', ['keep_id' => $newer->id, 'remove_id' => $older->id, 'reason' => 'Gleiche Datei.'])['proposal_id'])->toBe($proposal->id);

    $listed = collect($call('list_documents', ['uploaded_from' => now()->format('Y-m-d'), 'uploaded_to' => now()->format('Y-m-d')])['data']);
    expect($listed->pluck('id')->all())->toBe([$newer->id])
        ->and($listed[0])->toMatchArray(['source' => 'printer', 'original_name' => 'rechnung-kopie.pdf', 'text_recognition' => 'none', 'fingerprints' => [str_repeat('a', 64)]]);

    // docHamster's own proposal may be withdrawn; it is not filed again.
    expect($call('withdraw_proposal', ['id' => $proposal->id])['message'])->toBe('Withdrawn.');
    $finder->check($newer->id);
    expect(Proposal::query()->where('status', Proposal::OPEN)->count())->toBe(0)
        ->and(LogEntry::query()->where('event', 'assistant.proposal_withdrawn')->exists())->toBeTrue();
});

it('reads the Papierkorb and its documents, read only (point 62)', function (): void {
    $this->document->delete();
    $token = assistantToken($this->owner, ['read']);
    $call = static fn (string $name, array $args): array => json_decode(mcp($token, 'tools/call', ['name' => $name, 'arguments' => $args])['result']['content'][0]['text'], true);

    $trash = $call('list_trash', []);
    expect(array_column($trash['data'], 'id'))->toBe([$this->document->id])->and($trash['data'][0]['in_trash'])->toBeTrue()
        ->and(array_column($call('list_documents', [])['data'], 'id'))->not->toContain($this->document->id)
        ->and($call('get_document', ['id' => $this->document->id]))->toHaveKey('deleted');
});
