<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Заход в карту: этап, результат, корм. */
class MapRun extends Model
{
    protected $guarded = [];

    protected $casts = ['passed' => 'boolean', 'day' => 'date'];
}
