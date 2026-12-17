<?php

namespace App\Filament\Resources\StudyLibrary;

use App\Actions\ImportStudyResource;
use App\Filament\Resources\StudyLibrary\Pages\ListStudyResources;
use App\Filament\Resources\StudyLibrary\Pages\ReadStudyResource;
use App\Models\StudyResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class StudyResourceResource extends Resource
{
    protected static ?string $model = StudyResource::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|\UnitEnum|null $navigationGroup = 'Study tools';

    protected static ?string $navigationLabel = 'Library';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'library';

    protected static ?string $recordTitleAttribute = 'original_name';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('user_id', static::owner()->id)
            ->select(['id', 'user_id', 'subject_id', 'original_name', 'kind', 'size_bytes', 'extraction_status', 'extraction_error', 'created_at'])
            ->with('subject:id,user_id,name');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->paginated([12, 24, 48])
            ->contentGrid(['default' => 1, 'sm' => 2, 'lg' => 3, 'xl' => 4])
            ->searchPlaceholder('Search documents')
            ->recordAction(null)
            ->emptyStateHeading('No study resources yet')
            ->emptyStateDescription('Upload a text-based PDF or a Word document. Ready resources can be selected when generating a quiz.')
            ->columns([
                Stack::make([
                    ViewColumn::make('original_name')->label('Document')->searchable()->view('filament.study-library.card'),
                ]),
            ])
            ->filters([
                SelectFilter::make('subject_id')->label('Subject')->options(fn (): array => static::subjectOptions()),
                SelectFilter::make('extraction_status')->label('Text status')->options([
                    'ready' => 'Ready for quizzes', 'no_text' => 'No readable text', 'failed' => 'Could not extract',
                ]),
            ])
            ->recordActions([
                Action::make('openPdf')->label('Open PDF')->icon(Heroicon::OutlinedDocumentText)->button()
                    ->visible(fn (StudyResource $record): bool => $record->kind === 'pdf')
                    ->url(fn (StudyResource $record): string => static::getUrl('read', ['record' => $record->id])),
                ActionGroup::make([
                    Action::make('download')->label('Download')->icon(Heroicon::OutlinedArrowDownTray)
                        ->url(fn (StudyResource $record): string => route('study-library.download', ['resource' => $record->id])),
                    Action::make('changeSubject')->label('Change subject')->icon(Heroicon::OutlinedPencil)
                        ->schema([Select::make('subject_id')->label('Subject')->options(fn (): array => static::subjectOptions())->searchable()])
                        ->fillForm(fn (StudyResource $record): array => ['subject_id' => $record->subject_id])
                        ->action(function (StudyResource $record, array $data): void {
                            $resource = StudyResource::query()->where('user_id', static::owner()->id)->findOrFail($record->id);
                            $id = $data['subject_id'] ?? null;
                            if (filled($id) && ! static::owner()->subjects()->whereKey($id)->exists()) {
                                throw ValidationException::withMessages(['subject_id' => 'Choose one of your own subjects.']);
                            }
                            $resource->forceFill(['subject_id' => filled($id) ? (int) $id : null])->save();
                            Notification::make()->title('Subject updated')->success()->send();
                        }),
                    Action::make('removeDocument')->label('Delete')->color('danger')->icon(Heroicon::OutlinedTrash)
                        ->requiresConfirmation()->modalHeading('Delete this resource?')
                        ->modalDescription('This removes the original upload and its extracted text. Existing quiz attempts are not changed.')
                        ->action(function (StudyResource $record): void {
                            $owner = static::owner();
                            $resource = StudyResource::query()->where('user_id', $owner->id)->findOrFail($record->id);
                            app(ImportStudyResource::class)->delete($owner, $resource);
                            Notification::make()->title('Resource deleted')->success()->send();
                        }),
                ])->label('Document actions')->iconButton(),
            ]);
    }

    public static function subjectOptions(): array
    {
        return static::owner()->subjects()->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function owner(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && ! $user->isBlocked(), 403);

        return $user;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStudyResources::route('/'),
            'read' => ReadStudyResource::route('/{record}/read'),
        ];
    }
}
