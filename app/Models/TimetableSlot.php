<?php

namespace App\Models;

use App\Enums\TimetableMode;
use Carbon\CarbonInterface;
use Database\Factories\TimetableSlotFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'subject_id', 'weekday', 'start_time', 'end_time', 'label', 'effective_from', 'effective_until', 'schedule_mode'])]
class TimetableSlot extends Model
{
    public const WEEKDAYS = [
        0 => 'Sunday',
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
    ];

    /** @use HasFactory<TimetableSlotFactory> */
    use HasFactory;

    /**
     * Get the user who owns the slot.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the subject scheduled by the slot.
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * Get the attendance records for the slot.
     *
     * @return HasMany<AttendanceRecord, $this>
     */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /** Filter to slots that occur on the given calendar date. */
    public function scopeScheduledOn(Builder $query, CarbonInterface $date): Builder
    {
        return $this->scopeDatedOn($query, $date)
            ->whereRaw('COALESCE((select mode from timetable_mode_changes
                where timetable_mode_changes.user_id = timetable_slots.user_id and date(effective_on) <= ?
                order by effective_on desc limit 1), '.self::MODE_SQL.') = '.self::MODE_SQL, [$date->toDateString()]);
    }

    // Before a user adopts an effective mode, legacy dated occurrences remain unchanged.
    private const MODE_SQL = "COALESCE(timetable_slots.schedule_mode, CASE WHEN timetable_slots.effective_until IS NULL THEN 'repeating' ELSE 'weekly' END)";

    public function scopeOfMode(Builder $query, TimetableMode $mode): Builder
    {
        return $query->whereRaw(self::MODE_SQL.' = ?', [$mode->value]);
    }

    public function scopeDatedOn(Builder $query, CarbonInterface $date): Builder
    {
        return $query
            ->where('timetable_slots.weekday', $date->dayOfWeek)
            ->whereDate('timetable_slots.effective_from', '<=', $date->toDateString())
            ->where(function (Builder $query) use ($date): void {
                $query->whereNull('timetable_slots.effective_until')
                    ->orWhereDate('timetable_slots.effective_until', '>=', $date->toDateString());
            });
    }

    public function scopeScheduledDuringWeek(Builder $query, CarbonInterface $weekStart, CarbonInterface $weekEnd, bool $respectMode = true): Builder
    {
        return $query->where(function (Builder $query) use ($weekStart, $weekEnd, $respectMode): void {
            for ($date = $weekStart->copy(); $date->lte($weekEnd); $date = $date->copy()->addDay()) {
                $query->orWhere(fn (Builder $day): Builder => $respectMode ? $day->scheduledOn($date) : $day->datedOn($date));
            }
        });
    }

    public function scheduleMode(): TimetableMode
    {
        return $this->schedule_mode ?? ($this->effective_until === null ? TimetableMode::Repeating : TimetableMode::Weekly);
    }

    public function occursOn(CarbonInterface $date, ?User $owner = null): bool
    {
        if (! $this->matchesDate($date)) {
            return false;
        }

        $mode = ($owner ?? $this->user)?->timetableModeOn($date);

        return $mode === null || $mode === $this->scheduleMode();
    }

    private function matchesDate(CarbonInterface $date): bool
    {
        $day = $date->toDateString();

        return $this->weekday === $date->dayOfWeek
            && $this->effective_from->toDateString() <= $day
            && ($this->effective_until === null || $this->effective_until->toDateString() >= $day);
    }

    /**
     * Get the weekday label for this slot.
     */
    public function getWeekdayNameAttribute(): string
    {
        return self::WEEKDAYS[$this->weekday] ?? 'Unknown';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'schedule_mode' => TimetableMode::class,
            'effective_from' => 'date',
            'effective_until' => 'date',
        ];
    }
}
