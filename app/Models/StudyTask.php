<?php

namespace App\Models;

use App\Enums\StudyTaskPriority;
use Database\Factories\StudyTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['title', 'due_at', 'priority', 'completed_at', 'catch_up_attendance_id', 'catch_up_minutes'])]
class StudyTask extends Model
{
    /** @use HasFactory<StudyTaskFactory> */
    use HasFactory;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function catchUpAttendance(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'catch_up_attendance_id');
    }

    public function scopeByPriority(Builder $query): Builder
    {
        return $query->orderBy('priority')->orderBy('due_at')->orderBy('id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('completed_at');
    }

    protected function casts(): array
    {
        return [
            'due_at' => 'immutable_datetime',
            'priority' => StudyTaskPriority::class,
            'completed_at' => 'immutable_datetime',
            'catch_up_minutes' => 'integer',
        ];
    }
}
