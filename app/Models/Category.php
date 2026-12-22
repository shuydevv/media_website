<?php

namespace App\Models;

use App\Support\Exam;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Категория — предмет курса и банка заданий, вместе с экзаменом
 * (`exam`: ege | oge, см. App\Support\Exam). «Обществознание» (ЕГЭ) и
 * «Обществознание ОГЭ» — разные категории: у них свои номера заданий,
 * критерии и тренажёры. Предмет по-прежнему узнаётся по названию
 * (config terms.subject_keyword и т.п.), но только среди категорий ЕГЭ —
 * scopeEge().
 */
class Category extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'categories';
    protected $guarded = false; // позволяет изменять данные в таблице

    protected $attributes = ['exam' => Exam::EGE];

    public function tasks()
    {
        return $this->hasMany(\App\Models\Task::class);
    }

    public function scopeEge($query)
    {
        return $query->where('exam', Exam::EGE);
    }

    public function scopeOge($query)
    {
        return $query->where('exam', Exam::OGE);
    }

    public function isOge(): bool
    {
        return $this->exam === Exam::OGE;
    }

    /** «ЕГЭ» / «ОГЭ». */
    public function examLabel(): string
    {
        return Exam::label($this->exam);
    }
}
