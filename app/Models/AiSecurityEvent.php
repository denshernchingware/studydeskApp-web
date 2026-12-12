<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'feature', 'outcome', 'score', 'excerpt'])]
#[Hidden(['excerpt'])]
class AiSecurityEvent extends Model
{
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('AI security events are append-only.'));
        static::deleting(fn () => throw new \LogicException('AI security events are append-only.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return ['score' => 'decimal:4', 'excerpt' => 'encrypted'];
    }
}
