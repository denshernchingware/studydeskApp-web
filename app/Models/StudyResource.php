<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudyResource extends Model
{
    protected $fillable = ['user_id', 'subject_id', 'original_name', 'storage_path', 'kind', 'size_bytes', 'extracted_text', 'extraction_status', 'extraction_error'];

    protected $hidden = ['storage_path', 'extracted_text'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
