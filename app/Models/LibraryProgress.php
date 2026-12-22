<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Чтение книги учеником: место в главах, закладки, золотой корешок. */
class LibraryProgress extends Model
{
    protected $table = 'library_progress';

    protected $fillable = ['user_id', 'library_book_id', 'level', 'chapters', 'bookmarks', 'read_at', 'gold_at'];

    protected $casts = [
        'chapters' => 'array',
        'bookmarks' => 'array',
        'read_at' => 'datetime',
        'gold_at' => 'datetime',
    ];
}
