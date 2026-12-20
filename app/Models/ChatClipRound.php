<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Сбор корма на ролик и его показ на одном уроке. */
class ChatClipRound extends Model
{
    public const COLLECTING = 'collecting';

    public const SHOWN = 'shown';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    protected $fillable = ['lesson_id', 'clip_id', 'category', 'message_id', 'user_id', 'author_name', 'goal', 'status', 'collect_until', 'paused_at', 'starts_at', 'ends_at'];

    protected $casts = [
        'collect_until' => 'datetime', 'paused_at' => 'datetime',
        'starts_at' => 'datetime', 'ends_at' => 'datetime',
    ];

    public function clip()
    {
        return $this->belongsTo(ChatClip::class, 'clip_id');
    }

    public function pledges()
    {
        return $this->hasMany(ChatClipPledge::class, 'round_id')->orderBy('id');
    }

    public function isShowing(): bool
    {
        return $this->status === self::SHOWN && $this->ends_at->isFuture();
    }
}
