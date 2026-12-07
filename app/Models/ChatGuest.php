<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Гость чата трансляции по гостевой ссылке урока (не пользователь сайта).
 * bot — ключ личности, если это бот (App\Service\LiveChat\Bots): плашка «Бот».
 */
class ChatGuest extends Model
{
    protected $fillable = ['lesson_id', 'name', 'ip', 'bot'];
}
