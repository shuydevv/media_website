<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Сессия тренажёра культуры: экскурсия (learn) или повторение. Состояние — в state. */
class CultureSession extends Model
{
    public const KIND_LEARN = 'learn';

    public const KIND_REVIEW = 'review';

    protected $fillable = [
        'user_id', 'kind', 'day', 'hall', 'state', 'total', 'correct_first', 'corm_awarded', 'finished_at',
    ];

    protected $casts = [
        'day' => 'date',
        'state' => 'array',
        'finished_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
