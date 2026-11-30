<?php

declare(strict_types=1);

use App\Domain\Documents\Document;
use App\Domain\Org\Membership;
use App\Domain\Org\OrgScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
| Points 58-61: the Papierkorb shows who deleted a document, switches list/icons, opens a document read-only with
| download and restore; a full path as title becomes the file name.
*/
uses(RefreshDatabase::class)->group('db');

it('shows a deleted document read-only with its download, who deleted it and the chosen view', function (): void {
    Storage::fake('local');
    $owner = Membership::factory()->owner()->create();
    $this->actingAs($owner->user);
    $this->post('/documents', ['file' => UploadedFile::fake()->image('C:\Users\Max\Scans\registration certificate.jpg')]);
    $document = Document::query()->withoutGlobalScope(OrgScope::class)->sole();
    expect($document->title)->toBe('registration certificate.jpg');

    $this->post("/documents/{$document->id}/delete")->assertRedirect();
    $this->get('/documents/trash')->assertOk()->assertSee('registration certificate.jpg')->assertSee('von '.$owner->user->display_name)
        ->assertSee(route('documents.trash.show', [$document->id, 'view' => 'list']), false);

    $this->post('/documents/trash/view', ['view' => 'large'])->assertRedirect(route('documents.trash', ['view' => 'large']));
    $this->get('/documents/trash')->assertOk()->assertSee('view-tiles view-large', false);

    $file = $document->files()->sole();
    $this->get("/documents/trash/{$document->id}")->assertOk()->assertSee(__('documents.trash_detail.readonly'))
        ->assertSee(route('documents.download', $file->id), false)->assertSee(route('documents.restore', $document->id), false);
    $this->get(route('documents.download', $file->id))->assertOk();
});
