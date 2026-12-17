@php
    $resource = $getRecord();
    $pdf = $resource->kind === 'pdf';
    $previewUrl = $pdf ? route('study-library.pdf-preview', ['resource' => $resource->id]) : null;
    $readerUrl = $pdf ? \App\Filament\Resources\StudyLibrary\StudyResourceResource::getUrl('read', ['record' => $resource->id]) : null;
    $downloadUrl = route('study-library.download', ['resource' => $resource->id]);
    [$status, $color] = match ($resource->extraction_status) {
        'ready' => ['Ready for quizzes', 'success'],
        'no_text' => ['No readable text', 'warning'],
        default => ['Could not extract', 'danger'],
    };
    $size = $resource->size_bytes;
    $sizeLabel = match (true) {
        $size >= 1_000_000 => rtrim(rtrim(number_format($size / 1_000_000, 1, '.', ''), '0'), '.').' MB',
        $size >= 1000 => rtrim(rtrim(number_format($size / 1000, 1, '.', ''), '0'), '.').' kB',
        default => $size.' B',
    };
@endphp

<article class="sd-library-card" @if ($pdf) data-study-pdf-card @endif>
    <a
        href="{{ $readerUrl ?? $downloadUrl }}"
        class="sd-library-artwork"
        aria-label="{{ ($pdf ? 'Open PDF: ' : 'Download Word document: ').$resource->original_name }}"
    >
        <span data-study-pdf-placeholder class="sd-library-placeholder" aria-hidden="true">
            <x-filament::icon :icon="$pdf ? 'heroicon-o-document' : 'heroicon-o-document-text'" />
            <span>{{ strtoupper($resource->kind) }}</span>
        </span>
        @if ($pdf)
            <canvas data-study-pdf-preview="{{ $previewUrl }}" hidden aria-hidden="true"></canvas>
        @endif
    </a>

    <div class="sd-library-caption">
        <a href="{{ $readerUrl ?? $downloadUrl }}" class="sd-library-name" title="{{ $resource->original_name }}">
            {{ $resource->original_name }}
        </a>
        <div class="sd-library-meta">
            @if ($pdf)<span data-study-pdf-meta hidden></span>@endif
            <span>{{ $sizeLabel }} &bull; {{ strtoupper($resource->kind) }}</span>
        </div>
        <div class="sd-library-subject">
            <span>{{ $resource->subject?->name ?? 'Unassigned' }}</span>
            <x-filament::badge :color="$color" :tooltip="$resource->extraction_error">{{ $status }}</x-filament::badge>
        </div>
    </div>
</article>
