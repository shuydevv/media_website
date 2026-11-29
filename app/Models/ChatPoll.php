<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Опрос в чате трансляции: «Пон / Не пон» (options = null), «1 или 2» или свои варианты. */
class ChatPoll extends Model
{
    protected $fillable = ['lesson_id', 'created_by', 'options', 'question', 'ends_at', 'closed_at'];

    protected $casts = [
        'ends_at' => 'datetime',
        'closed_at' => 'datetime',
        'options' => 'array',
    ];

    public const PON = ['Пон', 'Не пон'];

    public function votes()
    {
        return $this->hasMany(ChatPollVote::class, 'poll_id');
    }

    /** «Пон / Не пон» — по нему считаются итоги урока и «не понял» в отчёте. */
    public function isPon(): bool
    {
        return $this->options === null;
    }

    /** @return list<string> */
    public function labels(): array
    {
        return $this->options ?? self::PON;
    }

    public function isActive(): bool
    {
        return ! $this->closed_at && $this->ends_at->isFuture();
    }
}
