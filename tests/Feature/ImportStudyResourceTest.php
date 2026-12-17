<?php

use App\Actions\ImportStudyResource;
use App\Models\StudyResource;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('local');
});

function libraryDocx(string $content, string $before = ''): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'docx');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
    $zip->addFromString('word/document.xml', $before.'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$content.'</w:body></w:document>');
    $zip->close();

    try {
        return UploadedFile::fake()->createWithContent('notes.docx', file_get_contents($path));
    } finally {
        unlink($path);
    }
}

function libraryPdf(bool $withText): UploadedFile
{
    $stream = $withText ? 'BT /F1 12 Tf 50 250 Td (Opportunity cost) Tj ET' : 'q 10 10 20 20 re f Q';
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 300] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
    ];
    $pdf = "%PDF-1.4\n";
    $xref = "0000000000 65535 f \n";
    foreach ($objects as $index => $object) {
        $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
        $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
    }
    $start = strlen($pdf);
    $pdf .= "xref\n0 6\n".$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$start."\n%%EOF\n";

    return UploadedFile::fake()->createWithContent('notes.pdf', $pdf);
}

it('imports PDF text privately and keeps no-text PDFs for download', function (): void {
    $user = User::factory()->create();
    $action = app(ImportStudyResource::class);
    $resource = $action->handle($user, libraryPdf(true));
    $scan = $action->handle($user, libraryPdf(false));

    expect($resource->extraction_status)->toBe('ready')
        ->and($resource->extracted_text)->toContain('Opportunity cost')
        ->and($resource->storage_path)->toStartWith("study-resources/{$user->id}/")
        ->and($resource->toArray())->not->toHaveKeys(['extracted_text', 'storage_path'])
        ->and($scan->extraction_status)->toBe('no_text')
        ->and($scan->extracted_text)->toBeNull()
        ->and($scan->extraction_error)->toContain('selectable text');

    Storage::disk('local')->assertExists([$resource->storage_path, $scan->storage_path]);
});

it('extracts nested DOCX paragraphs and validates subject ownership', function (): void {
    $subject = Subject::factory()->create();
    $docx = libraryDocx('<w:p><w:r><w:t>Economic</w:t><w:t xml:space="preserve"> cost</w:t></w:r></w:p><w:tbl><w:tr><w:tc><w:p><w:r><w:t>Example</w:t></w:r></w:p></w:tc></w:tr></w:tbl>');
    $action = app(ImportStudyResource::class);

    expect(fn () => $action->handle(User::factory()->create(), $docx, $subject->id))->toThrow(ValidationException::class);
    $resource = $action->handle($subject->user, $docx, $subject->id);

    expect($resource->extracted_text)->toBe("Economic cost\nExample")
        ->and($resource->subject->is($subject))->toBeTrue();
});

it('rejects disguised, corrupt, oversized and unsafe documents without saving anything', function (): void {
    $user = User::factory()->create();
    $action = app(ImportStudyResource::class);
    $files = [
        UploadedFile::fake()->createWithContent('fake.pdf', '%PDF-1.4 nope %%EOF'),
        UploadedFile::fake()->createWithContent('fake.docx', 'not a zip'),
        UploadedFile::fake()->createWithContent('fake.exe', '%PDF-1.4'),
        UploadedFile::fake()->create('large.pdf', 10241),
        libraryDocx('<w:p><w:r><w:t>&local;</w:t></w:r></w:p>', '<!DOCTYPE w:document [<!ENTITY local SYSTEM "file:///nowhere">]>'),
    ];

    foreach ($files as $file) {
        expect(fn () => $action->handle($user, $file))->toThrow(ValidationException::class);
    }

    expect(StudyResource::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('lets only the owner delete the database record and original', function (): void {
    $user = User::factory()->create();
    $action = app(ImportStudyResource::class);
    $resource = $action->handle($user, libraryPdf(true));

    expect(fn () => $action->delete(User::factory()->create(), $resource))->toThrow(AuthorizationException::class);
    Storage::disk('local')->assertExists($resource->storage_path);

    $action->delete($user, $resource);
    Storage::disk('local')->assertMissing($resource->storage_path);
    expect(StudyResource::count())->toBe(0);
});
