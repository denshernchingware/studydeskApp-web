<?php

namespace App\Models;

use App\Enums\TimetableMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['effective_on', 'mode'])]
class TimetableModeChange extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['effective_on' => 'immutable_date', 'mode' => TimetableMode::class];
    }
}
