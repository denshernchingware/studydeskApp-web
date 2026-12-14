<?php

namespace App\Filament\Resources\TimetableSlots\Pages;

use App\Actions\SetTimetableMode;
use App\Enums\TimetableMode;
use App\Filament\Resources\Semesters\SemesterResource;
use App\Filament\Resources\Subjects\SubjectResource;
use App\Filament\Resources\TimetableSlots\TimetableSlotResource;
use App\Filament\Widgets\TimetableSlotStats;
use App\Models\TimetableSlot;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class ListTimetableSlots extends ListRecords
{
    protected static string $resource = TimetableSlotResource::class;

    protected string $view = 'filament.pages.timetable-mode-list';

    public function timetableMode(): ?TimetableMode
    {
        return Filament::auth()->user()?->timetable_mode;
    }

    public function setTimetableMode(string $mode): void
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && ! $user->isBlocked(), 403);

        $selection = TimetableMode::tryFrom($mode);
        if ($selection === null) {
            throw ValidationException::withMessages(['mode' => 'Choose a valid timetable mode.']);
        }

        app(SetTimetableMode::class)->set($user, $selection);
        $this->redirect(static::getResource()::getUrl('index'));
    }

    /** @return array<string, Tab> */
    #[Unexposed]
    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make('All days')];

        foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday) {
            $label = substr(TimetableSlot::WEEKDAYS[$weekday], 0, 3);
            $tabs[strtolower($label)] = Tab::make($label)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('timetable_slots.weekday', $weekday))
                ->excludeQueryWhenResolvingRecord();
        }

        return $tabs;
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->visible(function (): bool {
                    $user = Filament::auth()->user();

                    return $this->timetableMode() !== null && $user instanceof User && filled($user->active_semester_id) && $user->subjects()
                        ->where('semester_id', $user->active_semester_id)
                        ->exists();
                }),
            Action::make('createSemester')
                ->label('Create a semester first')
                ->url(SemesterResource::getUrl('create'))
                ->visible(function (): bool {
                    $user = Filament::auth()->user();

                    return ! ($user instanceof User) || blank($user->active_semester_id);
                }),
            Action::make('createSubject')
                ->label('Add a subject to the active semester')
                ->url(SubjectResource::getUrl('index'))
                ->visible(function (): bool {
                    $user = Filament::auth()->user();

                    return $user instanceof User && filled($user->active_semester_id) && ! $user->subjects()
                        ->where('semester_id', $user->active_semester_id)
                        ->exists();
                }),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return $this->timetableMode() === null ? [] : [TimetableSlotStats::class];
    }

    public function getWidgetData(): array
    {
        $filters = $this->tableFilters ?? [];
        if ($this->timetableMode() === TimetableMode::Repeating) {
            unset($filters['week']);
        }

        return ['tableFilters' => $filters];
    }
}
