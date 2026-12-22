<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'semester_id', 'request_id', 'thread_key', 'question', 'answer', 'document_ids'])]
class WebAdvisorTurn extends Model
{
    protected function casts(): array
    {
        return ['document_ids' => 'array'];
    }
}
