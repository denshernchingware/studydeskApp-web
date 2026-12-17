<?php

namespace App\Http\Controllers;

use App\Models\StudyResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class StudyResourcePdfPreviewController extends Controller
{
    public function __invoke(Request $request, int $resource): BinaryFileResponse
    {
        $owner = $request->user();
        abort_unless($owner instanceof User && ! $owner->isBlocked(), 403);

        $document = StudyResource::query()
            ->whereBelongsTo($owner)
            ->where('kind', 'pdf')
            ->whereKey($resource)
            ->first(['id', 'storage_path', 'original_name']);
        abort_if($document === null, 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($document->storage_path), 404);

        $name = basename(str_replace('\\', '/', $document->original_name));
        $safeName = str_replace(['%', "\r", "\n", "\0"], '', Str::ascii($name));

        $response = response()->file($disk->path($document->storage_path), [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Referrer-Policy' => 'no-referrer',
        ]);
        $response->setPrivate();

        return $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $name, $safeName ?: 'document.pdf');
    }
}
