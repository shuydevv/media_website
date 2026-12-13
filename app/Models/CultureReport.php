<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Жалоба ученика из задания тренажёра культуры: экспонат и задание целиком. */
class CultureReport extends Model
{
    protected $fillable = ['user_id', 'culture_item_id', 'task', 'payload', 'comment', 'resolved_at'];

    protected $casts = [
        'payload' => 'array',
        'resolved_at' => 'datetime',
    ];

    public function item()
    {
        return $this->belongsTo(CultureItem::class, 'culture_item_id');
    }
}
