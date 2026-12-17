<?php

use App\Filament\Resources\StudyLibrary\Pages\ListStudyResources;
use App\Filament\Resources\StudyLibrary\StudyResourceResource;
use App\Models\StudyResource;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('shows only the owner’s Library documents and opens PDFs in the dedicated reader', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $own = StudyResource::query()->forceCreate([
        'user_id' => $owner->id, 'original_name' => 'Business notes.pdf', 'storage_path' => 'study-library/1/business.pdf',
        'kind' => 'pdf', 'size_bytes' => 256, 'extraction_status' => 'ready', 'extracted_text' => 'Read this safe owner excerpt.',
    ]);
    StudyResource::query()->forceCreate([
        'user_id' => $other->id, 'original_name' => 'Other student notes.docx', 'storage_path' => 'study-library/2/notes.docx',
        'kind' => 'docx', 'size_bytes' => 256, 'extraction_status' => 'ready', 'extracted_text' => 'Their private excerpt.',
    ]);

    $this->actingAs($owner)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    $word = StudyResource::query()->forceCreate([
        'user_id' => $owner->id, 'original_name' => 'Accounting notes.docx', 'storage_path' => 'study-library/1/notes.docx',
        'kind' => 'docx', 'size_bytes' => 29000, 'extraction_status' => 'no_text', 'extracted_text' => null,
    ]);
    $response = $this->get(StudyResourceResource::getUrl())->assertOk()->assertSee('Upload resources')
        ->assertSee('Search documents')->assertSee('Business notes.pdf')->assertSee('Accounting notes.docx')
        ->assertSee('data-study-pdf-preview', false)->assertSee('data-study-pdf-meta', false)
        ->assertSee(route('study-library.pdf-preview', $own->id))->assertSee('29 kB')
        ->assertSee('Open PDF')->assertDontSee('Preview text')
        ->assertSee(StudyResourceResource::getUrl('read', ['record' => $own->id]))
        ->assertDontSee(StudyResourceResource::getUrl('read', ['record' => $word->id]))->assertSee('--cols-xl: repeat(4, minmax(0, 1fr))', false)
        ->assertDontSee('Other student notes.docx')->assertDontSee('Read this safe owner excerpt.');
    expect(substr_count($response->getContent(), 'data-study-pdf-preview='))->toBe(1);
    $list = Livewire::test(ListStudyResources::class)
        ->searchTable('Accounting')->assertCanSeeTableRecords([$word])->assertCanNotSeeTableRecords([$own])
        ->searchTable('Other student')->assertCountTableRecords(0)
        ->searchTable('');
    expect($list->instance()->getTable()->getContentGrid())->toMatchArray(['default' => 1, 'sm' => 2, 'lg' => 3, 'xl' => 4]);
    $pdfReader = StudyResourceResource::getUrl('read', ['record' => $own->id]);
    $this->get($pdfReader)->assertOk()->assertSee('Business notes.pdf')->assertSee('Back to Library')
        ->assertSee('Download original')->assertSee(route('study-library.download', $own->id))
        ->assertSee('data-study-pdf-reader-canvas', false)->assertSee('data-study-pdf-reader-next', false)
        ->assertDontSee('Read this safe owner excerpt.');
    $this->get(StudyResourceResource::getUrl('read', ['record' => $word->id]))->assertNotFound();
    $this->actingAs($other)->get($pdfReader)->assertNotFound();
});

it('downloads the original only for its active owner', function (): void {
    Storage::fake('local');
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $path = 'study-library/'.$owner->id.'/notes.pdf';
    Storage::disk('local')->put($path, 'Private study file');
    $resource = StudyResource::query()->forceCreate([
        'user_id' => $owner->id, 'original_name' => 'Notes.pdf', 'storage_path' => $path,
        'kind' => 'pdf', 'size_bytes' => 18, 'extraction_status' => 'ready', 'extracted_text' => 'Private study file',
    ]);
    $url = route('study-library.download', ['resource' => $resource->id]);

    $this->get($url)->assertForbidden();
    $this->actingAs($other)->get($url)->assertNotFound();
    $this->actingAs($owner)->get($url)->assertOk()->assertDownload('Notes.pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('uploads a PDF and a Word document together through the Library form', function (): void {
    Storage::fake('local');
    $owner = User::factory()->create();
    $this->actingAs($owner)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    $docx = libraryDocx('<w:p><w:r><w:t>Inventory is an asset.</w:t></w:r></w:p>');
    Livewire::test(ListStudyResources::class)
        ->mountAction('uploadDocuments')->fillForm(['documents' => [libraryPdf(true), $docx]])
        ->callMountedAction()->assertHasNoFormErrors();

    $saved = StudyResource::query()->where('user_id', $owner->id)->get();
    expect($saved)->toHaveCount(2);
    expect($saved->pluck('extraction_status')->unique()->all())->toBe(['ready']);
});
