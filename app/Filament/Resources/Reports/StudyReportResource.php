<?php

namespace App\Filament\Resources\Reports;

use App\Filament\Resources\Reports\Pages\ListStudyReports;
use App\Filament\Resources\Reports\Pages\ViewStudyReport;
use App\Models\StudyReport;
use App\Models\User;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StudyReportResource extends Resource
{
    protected static ?string $model = StudyReport::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|\UnitEnum|null $navigationGroup = 'Planning';

    protected static ?string $navigationLabel = 'Reports';

    protected static ?int $navigationSort = 60;

    protected static ?string $slug = 'reports';

    protected static ?string $modelLabel = 'report';

    protected static ?string $pluralModelLabel = 'reports';

    public static function getEloquentQuery(): Builder
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && ! $user->isBlocked(), 403);

        return parent::getEloquentQuery()
            ->where('user_id', $user->getKey())
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('period_end', 'desc')
            ->paginated([10, 25, 50])
            ->emptyStateHeading('No published reports found')
            ->emptyStateDescription('New reports appear here on the scheduled release date. Try clearing your filter to see all published reports.')
            ->columns([
                TextColumn::make('type')->label('Report')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'monthly' ? 'Monthly' : 'Weekly')
                    ->color(fn (string $state): string => $state === 'monthly' ? 'info' : 'primary'),
                TextColumn::make('period_end')->label('Period')->sortable()->wrap()
                    ->formatStateUsing(fn (StudyReport $record): string => static::formatPeriod($record)),
                TextColumn::make('published_at')->label('Published')->dateTime('j M Y, H:i')
                    ->timezone(config('app.timezone'))->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')->label('Report type')->options([
                    'weekly' => 'Weekly', 'monthly' => 'Monthly',
                ]),
            ])
            ->recordActions([ViewAction::make()->label('Open report')]);
    }

    public static function formatPeriod(StudyReport $record): string
    {
        return $record->period_start->format('j M Y').' – '.$record->period_end->format('j M Y');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStudyReports::route('/'),
            'view' => ViewStudyReport::route('/{record}'),
        ];
    }
}
