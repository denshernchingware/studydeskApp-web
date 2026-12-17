<?php

namespace App\Filament\Resources\StudyLibrary\Pages;

use App\Actions\ImportStudyResource;
use App\Filament\Resources\StudyLibrary\StudyResourceResource;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class ListStudyResources extends ListRecords
{
    protected static string $resource = StudyResourceResource::class;

    protected static ?string $title = 'Library';

    protected string $view = 'filament.study-library.index';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('uploadDocuments')
                ->label('Upload resources')
                ->modalHeading('Upload study resources')
                ->modalDescription('Add PDFs and Word documents to your private Library. Text extraction runs locally, without AI. Scanned pages without a text layer won’t be available for quizzes.')
                ->schema([
                    FileUpload::make('documents')->label('PDF or DOCX')
                        ->multiple()->maxFiles(8)->maxParallelUploads(2)->maxSize(10240)
                        ->acceptedFileTypes(['application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'])
                        ->storeFiles(false)->required()
                        ->helperText('Up to 8 per batch, 10 MB each. Upload more batches whenever you need.'),
                    Select::make('subject_id')->label('Subject (optional)')
                        ->options(fn (): array => StudyResourceResource::subjectOptions())->searchable(),
                ])
                ->action(function (array $data): void {
                    $owner = StudyResourceResource::owner();
                    $documents = array_values((array) ($data['documents'] ?? []));
                    $subjectId = $data['subject_id'] ?? null;
                    if (filled($subjectId) && ! $owner->subjects()->whereKey($subjectId)->exists()) {
                        throw ValidationException::withMessages(['subject_id' => 'Choose one of your own subjects.']);
                    }
                    if (count($documents) < 1 || count($documents) > 8
                        || collect($documents)->contains(fn ($file): bool => ! $file instanceof UploadedFile)) {
                        throw ValidationException::withMessages(['documents' => 'Upload between 1 and 8 PDF or DOCX files.']);
                    }
                    $import = app(ImportStudyResource::class);
                    $ready = $other = $rejected = 0;
                    foreach ($documents as $document) {
                        try {
                            $resource = $import->handle($owner, $document, filled($subjectId) ? (int) $subjectId : null);
                            $resource->extraction_status === 'ready' ? $ready++ : $other++;
                        } catch (ValidationException) {
                            $rejected++;
                        }
                    }
                    $details = "$ready ready for quizzes.";
                    if ($other) {
                        $details .= " $other saved without usable text. Check their Text status.";
                    }
                    if ($rejected) {
                        $details .= " $rejected rejected. Check the file type and 10 MB limit.";
                    }
                    $notice = Notification::make()->title('Upload finished')->body($details);
                    ($other || $rejected ? $notice->warning() : $notice->success())->send();
                }),
        ];
    }
}
