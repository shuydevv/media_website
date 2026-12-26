<?php

namespace App\Http\Controllers\Admin\User;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\User;
use App\Service\Payments\PayLink;
use App\Service\Payments\StudentPricing;

class EditController extends Controller
{
    public function __invoke(User $user, StudentPricing $pricing) {
        $roles = User::getRoles();
        $courses = Course::orderBy('title')->get(['id', 'title', 'price_cents']);

        // course_id => текущая дата доступа (для предзаполнения) — та же
        // развилка по billing_interval_days, что и в /admin/crm.
        // Только активные зачисления: у приостановленных дата в базе
        // остаётся, но галочку показывать нельзя — иначе после отзыва
        // доступа она в форме тут же "возвращается".
        $enrolledUntil = $user->courses
            ->filter(fn ($course) => $course->pivot->status === 'active')
            ->mapWithKeys(function ($course) {
                $pivot = $course->pivot;
                $raw = $pivot->billing_interval_days === null ? $pivot->expires_at : $pivot->next_payment_due_at;
                return [$course->id => $raw ? \Illuminate\Support\Carbon::parse($raw)->format('Y-m-d') : null];
            });

        $priceForm = $this->priceForm($user, $pricing);

        return view('admin.users.edit', compact('user', 'roles', 'courses', 'enrolledUntil', 'priceForm') + ['payUrl' => PayLink::url($user)]);
    }

    /**
     * Поле «Цена за месяц» — одна сумма за все активные курсы. Если цены
     * устроены сложнее (раздельные, две недели, промокод, замороженный
     * курс в пакете) — null: их правят на странице ученика.
     */
    private function priceForm(User $user, StudentPricing $pricing): ?array
    {
        $live = $pricing->livePivots($user);
        $active = $live->where('status', 'active');
        $tariffIds = $active->pluck('tariff_id')->unique();
        if (! $user->isStudent() || $tariffIds->count() > 1 || ! $pricing->isMonthly($live)
            || $live->where('status', '!=', 'active')->whereNotNull('tariff_id')->isNotEmpty()) {
            return null;
        }

        $amount = $active->first()?->tariff?->amount_cents;

        return [
            'courseIds' => $active->pluck('course_id')->values()->all(),
            'amountCents' => $amount,
            // Подставлять ли обычную цену при смене курсов: у ученика со
            // своей (старой) ценой новую вписывает админ.
            'guess' => $amount !== null
                ? $amount === $pricing->standardPrice($active->pluck('course'))
                : $active->isEmpty() && ! $pricing->hasPaidBefore($user),
            'package' => $pricing->packagePrice(),
        ];
    }
}
