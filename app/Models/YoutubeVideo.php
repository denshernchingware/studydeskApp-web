<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class YoutubeVideo extends Model
{
    protected $fillable = ['user_id', 'subject_id', 'youtube_video_id', 'title', 'thumbnail_url', 'duration_seconds', 'made_for_kids', 'embeddable'];

    protected function casts(): array
    {
        return ['made_for_kids' => 'boolean', 'embeddable' => 'boolean'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
}
