<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['title', 'name_key', 'completed_at', 'estimated_minutes'])]
class SyllabusTopic extends Model
{
    public function unit(): BelongsTo
    {
        return $this->belongsTo(SyllabusUnit::class, 'syllabus_unit_id');
    }

    protected function casts(): array
    {
        return ['completed_at' => 'datetime', 'estimated_minutes' => 'integer'];
    }
}
