<?php

use App\Models\StudyResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function previewTestResource(User $owner, string $kind = 'pdf', bool $present = true): StudyResource
{
    $contents = "%PDF-1.4\n%%EOF\n";
    $path = 'study-resources/'.$owner->id.'/fixture.'.$kind;
    if ($present) {
        Storage::disk('local')->put($path, $contents);
    }

    return StudyResource::query()->create([
        'user_id' => $owner->id,
        'original_name' => 'synthetic.'.$kind,
        'storage_path' => $path,
        'kind' => $kind,
        'size_bytes' => strlen($contents),
        'extraction_status' => 'no_text',
    ]);
}

it('serves a private inline PDF safely only to its owner', function (): void {
    Storage::fake('local');
    $owner = User::factory()->create();
    $document = previewTestResource($owner);
    $url = route('study-library.pdf-preview', ['resource' => $document->id]);

    $this->get($url)->assertForbidden();
    $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
    $response = $this->actingAs($owner)->get($url);
    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('Content-Disposition'))->toStartWith('inline;')
        ->and($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
    expect($response->baseResponse->getFile()->getPathname())->toBe(Storage::disk('local')->path($document->storage_path));
});

it('handles PDF.js range reads while rejecting non-PDF and missing originals', function (): void {
    Storage::fake('local');
    $owner = User::factory()->create();
    $pdf = previewTestResource($owner);
    $docx = previewTestResource($owner, 'docx');

    $this->actingAs($owner)->get(route('study-library.pdf-preview', $pdf), ['Range' => 'bytes=0-4'])
        ->assertStatus(206)
        ->assertHeader('Content-Range', 'bytes 0-4/'.$pdf->size_bytes);
    $this->get(route('study-library.pdf-preview', $docx))->assertNotFound();
    Storage::disk('local')->delete($pdf->storage_path);
    $this->get(route('study-library.pdf-preview', $pdf))->assertNotFound();
});
