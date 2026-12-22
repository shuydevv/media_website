<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Этап карты у ученика (App\Service\Maps\MapTrainer). */
class UserMap extends Model
{
    protected $table = 'user_maps';

    protected $guarded = [];

    protected $casts = ['due_on' => 'date', 'started_on' => 'date', 'last_on' => 'date'];

    public function map()
    {
        return $this->belongsTo(HistMap::class, 'hist_map_id');
    }
}
