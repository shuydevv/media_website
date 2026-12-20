<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Взнос корма на ролик; is_team — докинул преподаватель. */
class ChatClipPledge extends Model
{
    protected $fillable = ['round_id', 'user_id', 'name', 'corm', 'is_team', 'refunded_at'];

    protected $casts = ['corm' => 'integer', 'is_team' => 'boolean', 'refunded_at' => 'datetime'];
}
