<?php

namespace App\Filament\Pages;

use App\Actions\AttendanceStatistics;
use App\Actions\SaveAttendanceRecord;
use App\Enums\AttendanceStatus;
use App\Filament\Resources\Semesters\SemesterResource;
use App\Filament\Resources\TimetableSlots\TimetableSlotResource;
use App\Models\AttendanceRecord;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class Attendance extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $navigationLabel = 'Attendance';

    protected static string|\UnitEnum|null $navigationGroup = 'Attendance tracking';

    protected static ?string $title = 'Attendance';

    protected string $view = 'filament.pages.attendance';

    protected function getHeaderActions(): array
    {
        return [Action::make('replan')->label('Replan')->icon(Heroicon::OutlinedCalendarDays)
            ->url(StudyReplan::getUrl(['semester' => $this->selectedSemesterId]))];
    }

    #[Url(as: 'semester')]
    public ?int $selectedSemesterId = null;

    #[Url(as: 'date')]
    public ?string $selectedDate = null;

    /** @var array{slotId: int, semesterId: int, sessionDate: string}|null */
    #[Locked]
    public ?array $pendingAbsence = null;

    public function mount(): void
    {
        $user = $this->authenticatedUser();

        if (! $user instanceof User) {
            abort(403);
        }

        $semester = $this->resolveSemester($user);
        $this->selectedSemesterId = $semester?->getKey();
        $this->selectedDate = $this->clampDateToSemester($this->selectedDate, $semester);
    }

    public static function canAccess(): bool
    {
        return Filament::auth()->user() instanceof User;
    }

    public function updatedSelectedSemesterId(): void
    {
        $user = $this->authenticatedUser();

        if (! $user instanceof User) {
            abort(403);
        }

        $semester = $this->resolveSemester($user);
        $this->selectedSemesterId = $semester?->getKey();
        $this->selectedDate = $this->clampDateToSemester($this->selectedDate, $semester);
        $this->resetValidation('selectedDate');
    }

    public function updatedSelectedDate(): void
    {
        $this->validateOnly('selectedDate', [
            'selectedDate' => ['required', 'date_format:Y-m-d'],
        ]);

        $semester = $this->selectedSemester();

        if (! $semester instanceof Semester) {
            return;
        }

        Validator::make(
            ['selectedDate' => $this->selectedDate],
            ['selectedDate' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.$semester->starts_on->toDateString(),
                'before_or_equal:'.$semester->ends_on->toDateString(),
            ]],
        )->validate();
    }

    /**
     * Toggle a Present or Absent mark for a scheduled session.
     */
    public function toggleAttendance(int $slotId, string $status, bool $clearOnly = false): void
    {
        $user = $this->authenticatedUser();
        $semester = $this->selectedSemester();
        $attendanceStatus = AttendanceStatus::tryFrom($status);

        if (! $user instanceof User || ! $semester instanceof Semester) {
            abort(403);
        }

        if (! $attendanceStatus instanceof AttendanceStatus) {
            throw ValidationException::withMessages([
                'selectedDate' => 'Choose Present or Absent.',
            ]);
        }

        $this->validateSelectedDate($semester);

        if ($attendanceStatus === AttendanceStatus::Absent && ! $clearOnly) {
            $this->pendingAbsence = [
                'slotId' => $slotId,
                'semesterId' => (int) $semester->getKey(),
                'sessionDate' => (string) $this->selectedDate,
            ];
            $this->mountAction('markAbsent');

            return;
        }

        try {
            $record = app(SaveAttendanceRecord::class)->toggle(
                $user,
                $slotId,
                (int) $semester->getKey(),
                (string) $this->selectedDate,
                $attendanceStatus,
                clearOnly: $clearOnly,
            );
        } catch (ValidationException $exception) {
            $messages = $exception->errors();
            $firstFieldMessages = reset($messages);

            Notification::make()
                ->title('Attendance was not saved')
                ->body(is_array($firstFieldMessages) ? (string) reset($firstFieldMessages) : $exception->getMessage())
                ->warning()
                ->send();

            return;
        }

        Notification::make()
            ->title($record instanceof AttendanceRecord ? 'Attendance saved' : 'Attendance cleared')
            ->success()
            ->send();
    }

    public function markAbsentAction(): Action
    {
        return Action::make('markAbsent')
            ->modalHeading('Mark attendance absent')
            ->modalDescription(fn (): string => $this->pendingAbsence === null
                ? 'Select a session before marking it absent.'
                : 'Enter a reason for missing the session on '.$this->pendingAbsence['sessionDate'].'.')
            ->modalSubmitActionLabel('Mark absent')
            ->color('danger')
            ->schema([
                Textarea::make('absence_reason')->label('Reason for absence')->required()->maxLength(500)->rows(3),
            ])
            ->action(function (array $data, Action $action): void {
                $user = $this->authenticatedUser();
                abort_unless($user instanceof User, 403);
                $session = $this->pendingAbsence;
                if ($session === null) {
                    Notification::make()->title('Select the session again')->warning()->send();
                    $action->cancel();
                }

                $reason = trim((string) ($data['absence_reason'] ?? ''));
                if (blank($reason)) {
                    $action->halt();
                }

                try {
                    app(SaveAttendanceRecord::class)->set(
                        $user,
                        $session['slotId'],
                        $session['semesterId'],
                        $session['sessionDate'],
                        AttendanceStatus::Absent,
                        $reason,
                    );
                } catch (ValidationException|ModelNotFoundException $exception) {
                    Notification::make()
                        ->title('Attendance was not saved')
                        ->body($exception instanceof ValidationException ? $exception->getMessage() : 'This session is no longer available.')
                        ->warning()
                        ->send();
                    $action->halt();
                }

                $this->pendingAbsence = null;
                Notification::make()->title('Attendance saved')->success()->send();
            });
    }

    /**
     * @return Collection<int, Semester>
     */
    public function getSemestersProperty(): Collection
    {
        $user = $this->authenticatedUser();

        return $user instanceof User
            ? $user->semesters()->orderByDesc('starts_on')->get()
            : new Collection;
    }

    public function getSelectedSemesterProperty(): ?Semester
    {
        return $this->selectedSemester();
    }

    /**
     * @return array<int, array{slot: TimetableSlot, record: AttendanceRecord|null}>
     */
    public function getSessionsProperty(): array
    {
        $user = $this->authenticatedUser();
        $semester = $this->selectedSemester();
        $date = $this->selectedDateValue($semester);

        if (! $user instanceof User || ! $semester instanceof Semester || ! $date instanceof CarbonImmutable) {
            return [];
        }

        if ($date->lt($user->study_start_date->startOfDay())) {
            return [];
        }

        $slots = TimetableSlot::query()
            ->with([
                'subject',
                'attendanceRecords' => fn ($query) => $query
                    ->where('user_id', $user->getKey())
                    ->whereDate('session_date', $date->toDateString()),
            ])
            ->where('timetable_slots.user_id', $user->getKey())
            ->scheduledOn($date)
            ->whereHas('subject', fn ($query) => $query
                ->where('user_id', $user->getKey())
                ->where('semester_id', $semester->getKey()))
            ->orderBy('start_time')
            ->get();

        return $slots->map(fn (TimetableSlot $slot): array => [
            'slot' => $slot,
            'record' => $slot->attendanceRecords->first(),
        ])->all();
    }

    /**
     * @return array<int, array{subject: Subject, expected_sessions: int, present: int, absent: int, marked_sessions: int, unmarked_sessions: int, rate: float|null}>
     */
    public function getSummariesProperty(): array
    {
        $user = $this->authenticatedUser();
        $semester = $this->selectedSemester();

        if (! $user instanceof User || ! $semester instanceof Semester) {
            return [];
        }

        return app(AttendanceStatistics::class)->forSemester($user, $semester);
    }

    /**
     * @return Collection<int, AttendanceRecord>
     */
    public function getRecentHistoryProperty(): Collection
    {
        $user = $this->authenticatedUser();
        $semester = $this->selectedSemester();

        if (! $user instanceof User || ! $semester instanceof Semester) {
            return new Collection;
        }

        return AttendanceRecord::query()
            ->select('attendance_records.*')
            ->join('timetable_slots', 'attendance_records.timetable_slot_id', '=', 'timetable_slots.id')
            ->with(['timetableSlot.subject'])
            ->where('attendance_records.user_id', $user->getKey())
            ->where('timetable_slots.user_id', $user->getKey())
            ->whereBetween('session_date', [
                $semester->starts_on->toDateString(),
                $semester->ends_on->toDateString(),
            ])
            ->whereHas('timetableSlot', fn ($query) => $query
                ->where('user_id', $user->getKey())
                ->whereHas('subject', fn ($subjectQuery) => $subjectQuery
                    ->where('user_id', $user->getKey())
                    ->where('semester_id', $semester->getKey())))
            ->orderByDesc('session_date')
            ->orderByDesc('timetable_slots.start_time')
            ->limit(10)
            ->get();
    }

    public function semesterIndexUrl(): string
    {
        return SemesterResource::getUrl('index');
    }

    public function timetableIndexUrl(): string
    {
        return TimetableSlotResource::getUrl('index');
    }

    private function authenticatedUser(): ?User
    {
        $user = Filament::auth()->user();

        return $user instanceof User ? $user : null;
    }

    private function selectedSemester(): ?Semester
    {
        $user = $this->authenticatedUser();

        if (! $user instanceof User || $this->selectedSemesterId === null) {
            return null;
        }

        return $user->semesters()->whereKey($this->selectedSemesterId)->first();
    }

    private function resolveSemester(User $user): ?Semester
    {
        $requestedSemester = $user->semesters()->whereKey($this->selectedSemesterId)->first();

        if ($requestedSemester instanceof Semester) {
            return $requestedSemester;
        }

        return $user->semesters()->whereKey($user->active_semester_id)->first();
    }

    private function clampDateToSemester(?string $selectedDate, ?Semester $semester): ?string
    {
        if (! $semester instanceof Semester) {
            return null;
        }

        $date = CarbonImmutable::today(config('app.timezone'));

        if (filled($selectedDate) && Validator::make(
            ['selectedDate' => $selectedDate],
            ['selectedDate' => ['date_format:Y-m-d']],
        )->passes()) {
            $date = CarbonImmutable::parse($selectedDate, config('app.timezone'));
        }

        if ($date->lt($semester->starts_on->startOfDay())) {
            return $semester->starts_on->toDateString();
        }

        if ($date->gt($semester->ends_on->startOfDay())) {
            return $semester->ends_on->toDateString();
        }

        return $date->toDateString();
    }

    private function selectedDateValue(?Semester $semester): ?CarbonImmutable
    {
        if (! $semester instanceof Semester || ! filled($this->selectedDate)) {
            return null;
        }

        if (! Validator::make(
            ['selectedDate' => $this->selectedDate],
            ['selectedDate' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.$semester->starts_on->toDateString(),
                'before_or_equal:'.$semester->ends_on->toDateString(),
            ]],
        )->passes()) {
            return null;
        }

        return CarbonImmutable::parse($this->selectedDate, config('app.timezone'))->startOfDay();
    }

    private function validateSelectedDate(Semester $semester): void
    {
        Validator::make(
            ['selectedDate' => $this->selectedDate],
            ['selectedDate' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.$semester->starts_on->toDateString(),
                'before_or_equal:'.$semester->ends_on->toDateString(),
            ]],
        )->validate();
    }
}
