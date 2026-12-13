<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Прогресс ученика по экспонату: шаг сетки, дата повторения и журнал видов
 * заданий (task_log: вид => номер повторения), чтобы следующим давать вид,
 * который давно не выпадал. Строка появляется после экскурсии.
 */
class UserCulture extends Model
{
    protected $table = 'user_culture';

    protected $fillable = [
        'user_id', 'culture_item_id', 'step', 'due_on', 'learned_on', 'last_reviewed_on', 'task_log', 'reviews', 'last_failed',
    ];

    protected $casts = [
        'due_on' => 'date',
        'learned_on' => 'date',
        'last_reviewed_on' => 'date',
        'task_log' => 'array',
        'last_failed' => 'boolean',
    ];

    public function item()
    {
        return $this->belongsTo(CultureItem::class, 'culture_item_id');
    }
}
