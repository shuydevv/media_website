<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Бот на уроке (см. миграцию create_chat_bot_runs, App\Service\LiveChat\Bots\ChatBots). */
class ChatBotRun extends Model
{
    protected $fillable = ['lesson_id', 'persona', 'guest_id', 'tempo', 'running', 'state', 'next_tick_at', 'started_at', 'stopped_at'];

    protected $casts = [
        'running' => 'boolean',
        'state' => 'array',
        'next_tick_at' => 'datetime',
        'started_at' => 'datetime',
        'stopped_at' => 'datetime',
    ];
}
