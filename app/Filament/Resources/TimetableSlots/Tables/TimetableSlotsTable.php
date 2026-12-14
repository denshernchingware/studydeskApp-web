<?php

namespace App\Filament\Resources\TimetableSlots\Tables;

use App\Enums\TimetableMode;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TimetableSlotsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => ($mode = Filament::auth()->user()?->timetable_mode) === null
                ? $query
                : $query->ofMode($mode))
            ->emptyStateHeading('No timetable set')
            ->paginated([7, 14, 21])
            ->defaultPaginationPageOption(7)
            ->columns([
                TextColumn::make('weekday_name')
                    ->label('Day')
                    ->badge(),
                TextColumn::make('start_time')
                    ->label('Start')
                    ->time('H:i')
                    ->sortable(),
                TextColumn::make('end_time')
                    ->label('End')
                    ->time('H:i'),
                TextColumn::make('subject.name')
                    ->label('Subject')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('label')
                    ->placeholder('-'),
                TextColumn::make('effective_from')
                    ->label('From')
                    ->date(),
                TextColumn::make('effective_until')
                    ->hidden(fn (): bool => Filament::auth()->user()?->timetable_mode === TimetableMode::Repeating)
                    ->label('Through')
                    ->date()
                    ->placeholder('Repeats until ended'),
            ])
            ->filters([
                Filter::make('week')
                    ->hidden(fn (): bool => Filament::auth()->user()?->timetable_mode !== TimetableMode::Weekly)
                    ->schema([DatePicker::make('date')->label('Week of')])
                    ->query(function (Builder $query, array $data): Builder {
                        if (Filament::auth()->user()?->timetable_mode !== TimetableMode::Weekly || blank($data['date'] ?? null)) {
                            return $query;
                        }

                        $start = CarbonImmutable::parse($data['date'])->startOfWeek(CarbonInterface::MONDAY);

                        return $query->scheduledDuringWeek($start, $start->addDays(6), respectMode: false);
                    }),
                SelectFilter::make('semester')
                    ->options(fn (): array => Semester::query()
                        ->where('user_id', Filament::auth()->user()?->getAuthIdentifier())
                        ->orderByDesc('starts_on')
                        ->pluck('name', 'id')
                        ->all())
                    ->default(function (): ?int {
                        $user = Filament::auth()->user();

                        if (! $user instanceof User || $user->active_semester_id === null) {
                            return null;
                        }

                        $semesterId = $user->semesters()
                            ->whereKey($user->active_semester_id)
                            ->value('id');

                        return filled($semesterId) ? (int) $semesterId : null;
                    })
                    ->query(function (Builder $query, array $data): Builder {
                        $semesterId = $data['value'] ?? null;

                        if (blank($semesterId)) {
                            return $query;
                        }

                        return $query->whereHas('subject.semester', function (Builder $semesterQuery) use ($semesterId): void {
                            $semesterQuery
                                ->where('user_id', Filament::auth()->user()?->getAuthIdentifier())
                                ->whereKey($semesterId);
                        });
                    }),
                SelectFilter::make('subject')
                    ->options(fn (): array => Subject::query()
                        ->where('user_id', Filament::auth()->user()?->getAuthIdentifier())
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->query(function (Builder $query, array $data): Builder {
                        $subjectId = $data['value'] ?? null;

                        if (blank($subjectId)) {
                            return $query;
                        }

                        return $query->whereHas('subject', function (Builder $subjectQuery) use ($subjectId): void {
                            $subjectQuery
                                ->where('user_id', Filament::auth()->user()?->getAuthIdentifier())
                                ->whereKey($subjectId);
                        });
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription('Only slots with no saved attendance can be deleted.'),
            ])
            ->groups([
                Group::make('weekday')
                    ->label('Day')
                    ->getTitleFromRecordUsing(fn (TimetableSlot $record): string => $record->weekday_name)
                    ->orderQueryUsing(function (Builder $query, string $direction): Builder {
                        $direction = in_array($direction, ['asc', 'desc'], true) ? $direction : 'asc';

                        return $query->orderByRaw("CASE WHEN timetable_slots.weekday = 0 THEN 7 ELSE timetable_slots.weekday END {$direction}");
                    }),
            ])
            ->defaultGroup('weekday', 'asc')
            ->groupingSettingsHidden()
            ->defaultSort(fn (Builder $query): Builder => $query
                ->when(Filament::auth()->user()?->timetable_mode === TimetableMode::Weekly,
                    fn (Builder $query): Builder => $query->orderBy('effective_from'))
                ->orderBy('start_time')
                ->orderBy('effective_from'));
    }
}
