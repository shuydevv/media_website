<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * День, в который ученик был на платформе — см. TrackStudentActivity.
 */
class UserActivityDay extends Model
{
    /** Длина отрезка active_slots в минутах — старый подсчёт, до active_minutes. */
    public const SLOT_MINUTES = 5;

    public $timestamps = false;

    protected $fillable = ['user_id', 'date', 'active_slots', 'active_minutes', 'first_seen_at', 'last_seen_at'];

    protected $casts = [
        'date' => 'date',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];

    /** false — день посчитан по-старому, с завышением. */
    public function isExact(): bool
    {
        return $this->active_minutes !== null;
    }

    public function minutes(): int
    {
        return $this->active_minutes ?? (int) $this->active_slots * self::SLOT_MINUTES;
    }
}
