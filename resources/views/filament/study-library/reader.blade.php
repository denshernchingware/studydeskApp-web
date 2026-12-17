<x-filament-panels::page>
    @vite('resources/js/study-pdf-preview.js')

    <x-filament::section :heading="$resource->original_name">
        <div data-study-pdf-reader="{{ route('study-library.pdf-preview', ['resource' => $resource->id]) }}" class="sd-library-reader">
            <div class="sd-library-reader-tools">
                <x-filament::link :href="\App\Filament\Resources\StudyLibrary\StudyResourceResource::getUrl('index')" icon="heroicon-o-arrow-left">
                    Back to Library
                </x-filament::link>
                <div class="sd-library-reader-controls" aria-label="PDF controls" role="group">
                    <button type="button" class="sd-library-reader-button" data-study-pdf-reader-prev disabled aria-label="Previous page">Previous</button>
                    <span data-study-pdf-reader-status role="status" aria-live="polite">Loading PDF&hellip;</span>
                    <button type="button" class="sd-library-reader-button" data-study-pdf-reader-next disabled aria-label="Next page">Next</button>
                    <button type="button" class="sd-library-reader-button" data-study-pdf-reader-zoom-out disabled aria-label="Zoom out">&minus;</button>
                    <button type="button" class="sd-library-reader-button" data-study-pdf-reader-zoom-in disabled aria-label="Zoom in">+</button>
                </div>
                <x-filament::link :href="route('study-library.download', ['resource' => $resource->id])" icon="heroicon-o-arrow-down-tray">
                    Download original
                </x-filament::link>
            </div>
            <div class="sd-library-reader-sheet" data-study-pdf-reader-viewport>
                <canvas data-study-pdf-reader-canvas hidden aria-label="PDF page"></canvas>
            </div>
            <noscript><p>JavaScript is needed for the reader. Use Download original to open the PDF.</p></noscript>
        </div>
    </x-filament::section>
</x-filament-panels::page>
