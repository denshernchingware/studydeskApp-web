<?php

namespace App\Models;

use Database\Factories\SubjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable(['user_id', 'semester_id', 'name', 'code', 'description', 'color', 'required_sessions', 'exam_on', 'exam_remaining_minutes', 'exam_study_focus'])]
class Subject extends Model
{
    /** @use HasFactory<SubjectFactory> */
    use HasFactory;

    /**
     * Get the user who owns the subject.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the semester this subject belongs to.
     */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /**
     * Get the weekly timetable slots for the subject.
     *
     * @return HasMany<TimetableSlot, $this>
     */
    public function timetableSlots(): HasMany
    {
        return $this->hasMany(TimetableSlot::class);
    }

    public function syllabusUnits(): HasMany
    {
        return $this->hasMany(SyllabusUnit::class)->orderBy('syllabus_units.id');
    }

    public function syllabusTopics(): HasManyThrough
    {
        return $this->hasManyThrough(SyllabusTopic::class, SyllabusUnit::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'required_sessions' => 'integer',
            'syllabus_completed' => 'boolean',
            'exam_on' => 'date',
            'exam_remaining_minutes' => 'integer',
        ];
    }
}
