<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Вопрос книги, на котором ученик ошибся: вернётся в «Повторить». */
class LibraryReview extends Model
{
    protected $fillable = ['user_id', 'library_book_id', 'check_key', 'step', 'due_on', 'wrong_count'];

    protected $casts = ['due_on' => 'date'];
}
