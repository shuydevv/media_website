<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Цена обучения конкретного ученика — вводит админ на странице ученика.
 * Курсы тарифа — записи course_user с этим tariff_id: один курс — обычная
 * цена, несколько — пакет (одна оплата продлевает все курсы пакета).
 */
class StudentTariff extends Model
{
    protected $fillable = ['user_id', 'amount_cents', 'interval_days', 'set_by'];

    protected $casts = [
        'amount_cents' => 'integer',
        'interval_days' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function enrollments()
    {
        return $this->hasMany(CourseUser::class, 'tariff_id');
    }
}
