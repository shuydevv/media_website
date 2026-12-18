<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Чему научили бота чата (см. миграцию create_chat_bot_learnings, BotMemory). */
class ChatBotLearning extends Model
{
    protected $fillable = ['persona', 'kind', 'text', 'from_word', 'to_word', 'strength', 'lesson_id', 'taught_by',
        'taught_by_name', 'reinforced_at', 'forgotten_at', 'forgotten_by'];

    protected $casts = [
        'reinforced_at' => 'datetime',
        'forgotten_at' => 'datetime',
    ];
}
