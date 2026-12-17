<?php

namespace App\Http\Controllers;

use App\Models\StudyResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudyResourceDownloadController extends Controller
{
    public function __invoke(Request $request, int $resource): StreamedResponse
    {
        $owner = $request->user();
        abort_unless($owner instanceof User && ! $owner->isBlocked(), 403);
        $document = StudyResource::query()->where('user_id', $owner->id)->findOrFail($resource);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($document->storage_path), 404);

        return $disk->download($document->storage_path, basename(str_replace('\\', '/', $document->original_name)), [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
