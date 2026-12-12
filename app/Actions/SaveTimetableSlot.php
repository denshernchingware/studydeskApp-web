<?php

namespace App\Actions;

use App\Enums\TimetableMode;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveTimetableSlot
{
    /**
     * Create a timetable slot in the owner's active semester.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): TimetableSlot
    {
        return $this->save($user, $data);
    }

    /**
     * Update an owner's slot without changing its original effective date or semester.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, TimetableSlot $timetableSlot, array $data): TimetableSlot
    {
        return $this->save($user, $data, $timetableSlot);
    }

    /**
     * Persist a slot while serializing schedule changes for the owner.
     *
     * @param  array<string, mixed>  $data
     */
    private function save(User $user, array $data, ?TimetableSlot $timetableSlot = null): TimetableSlot
    {
        return DB::transaction(function () use ($user, $data, $timetableSlot): TimetableSlot {
            $owner = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $subject = Subject::query()
                ->with('semester')
                ->where('user_id', $owner->getKey())
                ->whereKey($data['subject_id'])
                ->first();

            if (! $subject instanceof Subject || ! $subject->semester instanceof Semester) {
                throw ValidationException::withMessages([
                    'data.subject_id' => 'Choose one of your subjects in a semester.',
                ]);
            }

            $existingSlot = null;

            if ($timetableSlot instanceof TimetableSlot) {
                $existingSlot = TimetableSlot::query()
                    ->with('subject.semester')
                    ->where('user_id', $owner->getKey())
                    ->whereKey($timetableSlot->getKey())
                    ->lockForUpdate()
                    ->first();

                if (! $existingSlot instanceof TimetableSlot) {
                    throw (new ModelNotFoundException)->setModel(TimetableSlot::class, [$timetableSlot->getKey()]);
                }

                if ((int) $existingSlot->subject->semester_id !== (int) $subject->semester_id) {
                    throw ValidationException::withMessages([
                        'data.subject_id' => 'A slot cannot be moved to another semester. Create a new slot in that semester instead.',
                    ]);
                }

                $effectiveFrom = CarbonImmutable::parse($existingSlot->effective_from->toDateString());
            } else {
                if ((int) $owner->active_semester_id !== (int) $subject->semester_id) {
                    throw ValidationException::withMessages([
                        'data.subject_id' => 'Choose a subject in your active semester.',
                    ]);
                }

                Validator::make($data, ['effective_from' => ['required', 'date_format:Y-m-d']])->validate();
                $effectiveFrom = CarbonImmutable::parse($data['effective_from']);
                if ($owner->timetable_mode !== TimetableMode::Repeating) {
                    $effectiveFrom = $effectiveFrom->startOfWeek(CarbonInterface::MONDAY);
                }
            }

            $weekday = (int) $data['weekday'];

            if (! array_key_exists($weekday, TimetableSlot::WEEKDAYS)) {
                throw ValidationException::withMessages([
                    'data.weekday' => 'Choose a valid weekday.',
                ]);
            }

            $startTime = CarbonImmutable::parse($data['start_time'])->format('H:i:s');
            $endTime = CarbonImmutable::parse($data['end_time'])->format('H:i:s');

            if ($endTime <= $startTime) {
                throw ValidationException::withMessages([
                    'data.end_time' => 'The end time must be later than the start time.',
                ]);
            }

            $semester = $subject->semester;
            $semesterStart = CarbonImmutable::parse($semester->starts_on->toDateString());
            $semesterEnd = CarbonImmutable::parse($semester->ends_on->toDateString());
            $effectiveUntil = $existingSlot?->effective_until?->toDateString();

            $scheduleMode = $existingSlot?->scheduleMode() ?? $owner->timetable_mode ?? TimetableMode::Weekly;

            if ($existingSlot === null) {
                $effectiveUntil = $scheduleMode === TimetableMode::Repeating
                    ? null
                    : $effectiveFrom->addDays(6)->min($semesterEnd)->toDateString();
                $modeStart = $owner->timetableModeChanges->first()?->effective_on;
                if ($modeStart !== null && ($effectiveUntil === null ? $effectiveFrom->lt($modeStart) : $effectiveUntil < $modeStart->toDateString())) {
                    throw ValidationException::withMessages([
                        'data.effective_from' => 'Choose a date on or after this timetable mode starts ('.$modeStart->toDateString().').',
                    ]);
                }
                $effectiveFrom = $effectiveFrom->max($semesterStart)->max($modeStart ?? $semesterStart);
            } elseif (array_key_exists('effective_until', $data)) {
                Validator::make($data, ['effective_until' => ['nullable', 'date_format:Y-m-d']])->validate();
                if (filled($data['effective_until'])) {
                    $effectiveUntil = $data['effective_until'];
                }
            }

            $lastDay = $effectiveUntil === null ? $semesterEnd : CarbonImmutable::parse($effectiveUntil);
            $firstOccurrence = $effectiveFrom->max($semesterStart);
            $firstOccurrence = $firstOccurrence->addDays(($weekday - $firstOccurrence->dayOfWeek + 7) % 7);

            if ($firstOccurrence->gt($lastDay) || $lastDay->gt($semesterEnd)) {
                throw ValidationException::withMessages([
                    $existingSlot === null ? 'data.effective_from' : 'data.effective_until' => 'Choose dates that include the scheduled weekday within this semester.',
                ]);
            }

            if ($existingSlot !== null && $effectiveUntil !== null && $existingSlot->effective_until !== null
                && $effectiveUntil > $existingSlot->effective_until->toDateString()) {
                throw ValidationException::withMessages([
                    'data.effective_until' => 'Create another slot for a later date instead of extending this slot.',
                ]);
            }

            if ($existingSlot !== null && $existingSlot->attendanceRecords()->exists()) {
                if ((int) $existingSlot->subject_id !== (int) $subject->getKey()
                    || $existingSlot->weekday !== $weekday
                    || $existingSlot->start_time !== $startTime
                    || $existingSlot->end_time !== $endTime) {
                    throw ValidationException::withMessages([
                        'data.subject_id' => 'This slot has attendance history. End it and create a separate slot instead.',
                    ]);
                }

                if ($effectiveUntil !== null && $existingSlot->attendanceRecords()->whereDate('session_date', '>', $effectiveUntil)->exists()) {
                    throw ValidationException::withMessages([
                        'data.effective_until' => 'The end date cannot exclude attendance already recorded for this slot.',
                    ]);
                }
            }

            $overlappingSlots = TimetableSlot::query()
                ->where('user_id', $owner->getKey())
                ->where('weekday', $weekday)
                ->where('start_time', '<', $endTime)
                ->where('end_time', '>', $startTime)
                ->whereHas('subject', fn ($query) => $query->where('semester_id', $semester->getKey()));

            if ($existingSlot instanceof TimetableSlot) {
                $overlappingSlots->where('id', '<>', $existingSlot->getKey());
            }

            $conflict = $overlappingSlots->get()->contains(function (TimetableSlot $slot) use ($firstOccurrence, $lastDay, $weekday, $owner, $scheduleMode): bool {
                $firstDay = $firstOccurrence->max(CarbonImmutable::parse($slot->effective_from->toDateString()));
                $endDay = $slot->effective_until === null
                    ? $lastDay
                    : $lastDay->min(CarbonImmutable::parse($slot->effective_until->toDateString()));

                $overlapDate = $firstDay->addDays(($weekday - $firstDay->dayOfWeek + 7) % 7);

                return $overlapDate->lte($endDay)
                    && ($slot->scheduleMode() === $scheduleMode || $owner->timetableModeOn($overlapDate) === null);
            });

            if ($conflict) {
                throw ValidationException::withMessages([
                    'data.start_time' => 'This time overlaps another slot on a date when both classes are scheduled. End the old slot first if it is being replaced.',
                ]);
            }

            $attributes = [
                'user_id' => $owner->getKey(),
                'subject_id' => $subject->getKey(),
                'weekday' => $weekday,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'label' => $data['label'] ?? null,
                'effective_from' => $effectiveFrom->toDateString(),
                'effective_until' => $effectiveUntil,
                'schedule_mode' => $scheduleMode,
            ];

            if ($existingSlot instanceof TimetableSlot) {
                $existingSlot->update($attributes);

                return $existingSlot->refresh();
            }

            return TimetableSlot::query()->create($attributes);
        });
    }
}
