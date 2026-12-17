<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'type', 'period_start', 'period_end', 'published_at', 'payload'])]
class StudyReport extends Model
{
    public const WEEKLY = 'weekly';

    public const MONTHLY = 'monthly';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function setPeriodStartAttribute(mixed $value): void
    {
        $this->attributes['period_start'] = Carbon::parse($value)->toDateString();
    }

    public function setPeriodEndAttribute(mixed $value): void
    {
        $this->attributes['period_end'] = Carbon::parse($value)->toDateString();
    }

    protected function casts(): array
    {
        return [
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'published_at' => 'immutable_datetime',
            'payload' => 'array',
        ];
    }
}
