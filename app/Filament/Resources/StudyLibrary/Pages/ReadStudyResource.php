<?php

namespace App\Filament\Resources\StudyLibrary\Pages;

use App\Filament\Resources\StudyLibrary\StudyResourceResource;
use Filament\Resources\Pages\Page;
use Livewire\Attributes\Locked;

class ReadStudyResource extends Page
{
    protected static string $resource = StudyResourceResource::class;

    protected static ?string $title = 'PDF reader';

    protected string $view = 'filament.study-library.reader';

    #[Locked]
    public string $resourceKey;

    public function mount(string $record): void
    {
        $this->resourceKey = $record;
    }

    protected function getViewData(): array
    {
        $resource = StudyResourceResource::getEloquentQuery()
            ->where('kind', 'pdf')->whereKey($this->resourceKey)->firstOrFail();

        return ['resource' => $resource];
    }
}
