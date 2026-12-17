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

it('shows only the owner’s Library documents and offers an extracted-text preview', function (): void {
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
    $this->get(StudyResourceResource::getUrl())->assertOk()->assertSee('Upload resources')
        ->assertSee('Business notes.pdf')->assertDontSee('Other student notes.docx');
    $list = Livewire::test(ListStudyResources::class)
        ->call('mountAction', 'previewText', [], ['table' => true, 'recordKey' => (string) $own->id]);
    $modal = $list->instance()->getMountedAction()?->getModalContent();
    expect($modal?->render())->toContain('Read this safe owner excerpt.')->not->toContain('Their private excerpt.');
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
