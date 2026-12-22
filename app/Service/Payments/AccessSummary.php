<?php

namespace App\Service\Payments;

use App\Models\CourseUser;
use App\Models\Payment;
use App\Models\User;
use App\Service\BillingService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Доступ к курсам и история оплат — для блока «Оплата и доступ»
 * (parent/partials/billing): на странице родителя и на странице оплаты
 * ученика. Только читает.
 */
class AccessSummary
{
    /** «Скоро продление» — за столько дней до конца доступа. */
    public const SOON_DAYS = 5;

    public function __construct(private BillingService $billing)
    {
    }

    /**
     * Активные и приостановленные курсы ученика с состоянием доступа.
     *
     * @return Collection<int, array{course: \App\Models\Course, access: array}>
     */
    public function courses(User $user): Collection
    {
        return CourseUser::where('user_id', $user->id)
            ->whereIn('status', ['active', 'suspended'])
            ->with('course')
            ->get()
            ->filter(fn (CourseUser $cu) => $cu->course !== null)
            ->sortBy(fn (CourseUser $cu) => $cu->course->title)
            ->values()
            ->map(fn (CourseUser $cu) => ['course' => $cu->course, 'access' => $this->access($user, $cu)]);
    }

    /**
     * До какого числа открыт доступ: state — open | soon | promise | closed |
     * frozen | unlimited, + сколько дней осталось и доля периода для полоски.
     */
    public function access(User $user, ?CourseUser $cu): array
    {
        if (! $cu || $cu->status === 'suspended') {
            return $this->state('frozen', null);
        }
        // Полоска «сколько осталось» — от длины оплаченного периода.
        $period = (int) ($cu->billing_interval_days ?? 30);

        if ($this->billing->isPromiseActive($user, $cu->course)) {
            return $this->state('promise', $cu->promised_payment_expires_at, BillingService::PROMISE_DAYS);
        }
        $until = $cu->billing_interval_days !== null ? $cu->next_payment_due_at : $cu->expires_at;
        if ($until === null) {
            return $this->state('unlimited', null);
        }
        if ($until->isPast()) {
            return $this->state('closed', $until, $period);
        }

        return $this->state($until->lte(now()->addDays(self::SOON_DAYS)) ? 'soon' : 'open', $until, $period);
    }

    private function state(string $state, ?CarbonInterface $until, int $periodDays = 30): array
    {
        $daysLeft = $until ? (int) now()->startOfDay()->diffInDays($until->copy()->startOfDay(), false) : null;

        return [
            'state' => $state,
            'until' => $until,
            'daysLeft' => $daysLeft,
            // Доля оставшегося периода для полоски, 0–100.
            'percentLeft' => $daysLeft === null ? null : (int) max(0, min(100, round($daysLeft / max(1, $periodDays) * 100))),
        ];
    }

    /**
     * Все оплаты, от новых к старым. Пакетная оплата — одна строка: сумма
     * записана на один курс, остальные курсы продлены тем же моментом за 0 ₽.
     * Обещанный платёж — не оплата, в историю не идёт.
     *
     * @return Collection<int, array{paidAt: CarbonInterface, amountCents: int, courses: Collection<int, string>, online: bool}>
     */
    public function payments(User $user): Collection
    {
        $all = Payment::where('user_id', $user->id)
            ->where('status', 'succeeded')
            ->where('is_promise', false)
            ->whereNotNull('paid_at')
            ->with('course:id,title')
            ->orderByDesc('paid_at')
            ->get();

        $zeroByMoment = $all->where('amount_cents', 0)->groupBy(fn ($p) => $p->paid_at->format('Y-m-d H:i:s'));

        return $all->where('amount_cents', '>', 0)->values()->map(fn ($p) => [
            'paidAt' => $p->paid_at,
            'amountCents' => (int) $p->amount_cents,
            'courses' => collect([$p->course?->title])
                ->merge($zeroByMoment->get($p->paid_at->format('Y-m-d H:i:s'), collect())->pluck('course.title'))
                ->filter()->unique()->values(),
            'online' => $p->method === 'yookassa',
        ]);
    }
}
