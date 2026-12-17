<?php

namespace App\Actions;

use App\Models\StudyResource;
use App\Models\Subject;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

class ImportStudyResource
{
    public const MAX_KILOBYTES = 10240;

    private const MAX_XML_BYTES = 5 * 1024 * 1024;

    private const MAX_TEXT_BYTES = 500_000;

    private const WORD_NAMESPACES = [
        'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
        'http://purl.oclc.org/ooxml/wordprocessingml/main',
    ];

    public function handle(User $user, UploadedFile $file, ?int $subjectId = null): StudyResource
    {
        if ($subjectId !== null && ! Subject::query()->whereKey($subjectId)->where('user_id', $user->getKey())->exists()) {
            throw ValidationException::withMessages(['subject_id' => 'Choose a subject from your own StudyDesk account.']);
        }

        if (! $file->isValid() || ! $file->getSize() || $file->getSize() > self::MAX_KILOBYTES * 1024) {
            throw ValidationException::withMessages(['file' => 'Choose a nonempty file no larger than 10 MB.']);
        }

        $kind = strtolower($file->getClientOriginalExtension());
        if (! in_array($kind, ['pdf', 'docx'], true)) {
            throw ValidationException::withMessages(['file' => 'Only PDF and DOCX files are supported.']);
        }

        try {
            $text = $kind === 'pdf' ? $this->pdf($file->getPathname()) : $this->docx($file->getPathname());
            $text = $this->clean($text);
        } catch (Throwable) {
            // Parser errors may include document content. Keep it out of exceptions and logs.
            throw ValidationException::withMessages(['file' => 'This document could not be read. Make sure it is a valid, unlocked '.$kind.' file and try again.']);
        }

        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = mb_substr(str_replace(["\r", "\n", "\0"], '', mb_scrub($name, 'UTF-8')), 0, 255);
        $directory = 'study-resources/'.$user->getKey();
        $path = Storage::disk('local')->putFileAs($directory, $file, Str::uuid().'.'.$kind, ['visibility' => 'private']);

        if ($path === false) {
            throw ValidationException::withMessages(['file' => 'The document could not be saved. Please try again.']);
        }

        try {
            return StudyResource::query()->create([
                'user_id' => $user->getKey(),
                'subject_id' => $subjectId,
                'original_name' => $name ?: 'document.'.$kind,
                'storage_path' => $path,
                'kind' => $kind,
                'size_bytes' => $file->getSize(),
                'extracted_text' => $text !== '' ? $text : null,
                'extraction_status' => $text !== '' ? 'ready' : 'no_text',
                'extraction_error' => $text !== '' ? null : ($kind === 'pdf'
                    ? 'No selectable text was found. For scanned PDFs, upload a text-based version to use it in quizzes.'
                    : 'No readable text was found. Upload a DOCX that contains text to use it in quizzes.'),
            ]);
        } catch (Throwable) {
            Storage::disk('local')->delete($path);

            throw new RuntimeException('The study resource could not be saved.');
        }
    }

    public function delete(User $user, StudyResource $resource): void
    {
        if ((string) $resource->user_id !== (string) $user->getKey()) {
            throw new AuthorizationException;
        }

        $disk = Storage::disk('local');
        if ($disk->exists($resource->storage_path) && ! $disk->delete($resource->storage_path)) {
            throw new RuntimeException('The original document could not be removed.');
        }

        $resource->delete();
    }

    private function pdf(string $path): string
    {
        $contents = file_get_contents($path, length: self::MAX_KILOBYTES * 1024 + 1);
        if ($contents === false || strlen($contents) > self::MAX_KILOBYTES * 1024
            || ! str_starts_with($contents, '%PDF-') || ! str_contains(substr($contents, -4096), '%%EOF')) {
            throw new RuntimeException('Invalid PDF structure.');
        }

        $config = new Config;
        $config->setRetainImageContent(false);
        $config->setDecodeMemoryLimit(8 * 1024 * 1024);
        $pages = (new Parser(config: $config))->parseContent($contents)->getPages();
        if ($pages === []) {
            throw new RuntimeException('No PDF page tree.');
        }

        $text = '';
        foreach ($pages as $page) {
            $text .= $page->getText()."\n";
            if (strlen($text) >= self::MAX_TEXT_BYTES) {
                break;
            }
        }

        return $text;
    }

    private function docx(string $path): string
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('Invalid DOCX package.');
        }

        try {
            $types = $this->xml($zip, '[Content_Types].xml', 262_144);
            $xpath = new DOMXPath($types);
            $xpath->registerNamespace('ct', 'http://schemas.openxmlformats.org/package/2006/content-types');
            if ($xpath->query('/ct:Types/ct:Override[@PartName="/word/document.xml" and @ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"]')->length !== 1) {
                throw new RuntimeException('Not a Word DOCX package.');
            }

            $document = $this->xml($zip, 'word/document.xml', self::MAX_XML_BYTES);
        } finally {
            $zip->close();
        }

        $namespace = $document->documentElement?->namespaceURI;
        if (! in_array($namespace, self::WORD_NAMESPACES, true)) {
            throw new RuntimeException('Invalid Word XML namespace.');
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', $namespace);
        if ($xpath->query('/w:document/w:body')->length !== 1) {
            throw new RuntimeException('Invalid Word document body.');
        }

        $text = '';
        foreach ($xpath->query('/w:document/w:body//w:p') as $paragraph) {
            foreach ($xpath->query('.//w:t | .//w:tab | .//w:br', $paragraph) as $node) {
                $text .= match ($node->localName) {
                    'tab' => "\t",
                    'br' => "\n",
                    default => $node->textContent,
                };
                if (strlen($text) >= self::MAX_TEXT_BYTES) {
                    return $text;
                }
            }
            $text .= "\n";
        }

        return $text;
    }

    private function xml(ZipArchive $zip, string $entry, int $limit): DOMDocument
    {
        $stat = $zip->statName($entry);
        if ($stat === false || $stat['size'] < 1 || $stat['size'] > $limit) {
            throw new RuntimeException('Missing or oversized DOCX XML.');
        }

        $xml = $zip->getFromIndex($stat['index'], $limit + 1);
        if ($xml === false || strlen($xml) !== $stat['size'] || strlen($xml) > $limit) {
            throw new RuntimeException('Unreadable DOCX XML.');
        }

        $document = new DOMDocument;
        $document->resolveExternals = false;
        $document->substituteEntities = false;
        if (! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | (defined('LIBXML_NO_XXE') ? LIBXML_NO_XXE : 0))
            || $document->doctype !== null) {
            throw new RuntimeException('Unsafe or invalid DOCX XML.');
        }

        return $document;
    }

    private function clean(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        $text = preg_replace('/[^\P{C}\t\r\n]/u', '', $text) ?? '';
        $text = preg_replace('/\R/u', "\n", $text) ?? '';

        return trim(mb_strcut($text, 0, self::MAX_TEXT_BYTES, 'UTF-8'));
    }
}
