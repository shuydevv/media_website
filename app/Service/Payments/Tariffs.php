<?php

namespace App\Service\Payments;

use App\Models\CourseUser;
use App\Models\Payment;
use App\Models\StudentTariff;
use App\Models\User;
use App\Service\BillingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Тарифы учеников: сколько стоит обучение именно этому ученику (вводит
 * админ). Подсказка для старых учеников — по последней оплате: сумма и
 * какие курсы ей продлены (пакетная оплата в CRM пишет сумму на один курс,
 * а остальные курсы — тем же моментом за 0 ₽ с пометкой «пакет»).
 */
class Tariffs
{
    public function __construct(private BillingService $billing)
    {
    }

    /**
     * Создаёт тариф или меняет существующий: сумма + набор курсов. Курс,
     * который был в другом тарифе ученика, переходит в этот; опустевший
     * тариф удаляется.
     *
     * @param  int[]  $courseIds
     * @param  ?int  $intervalDays  за какой период сумма (BillingService::MONTH | HALF_MONTH):
     *                              задан — все курсы переводятся на него; null — период не меняется
     */
    public function save(User $user, array $courseIds, int $amountCents, ?StudentTariff $tariff = null, ?int $setBy = null, ?int $intervalDays = null): StudentTariff
    {
        return DB::transaction(function () use ($user, $courseIds, $amountCents, $tariff, $setBy, $intervalDays) {
            $tariff ??= new StudentTariff(['user_id' => $user->id]);
            $tariff->amount_cents = $amountCents;
            $tariff->set_by = $setBy;
            $tariff->interval_days = $intervalDays ?? $tariff->interval_days ?? BillingService::MONTH;
            $tariff->save();

            CourseUser::where('user_id', $user->id)->where('tariff_id', $tariff->id)
                ->whereNotIn('course_id', $courseIds)
                ->update(['tariff_id' => null]);
            CourseUser::where('user_id', $user->id)->whereIn('course_id', $courseIds)
                ->update(['tariff_id' => $tariff->id]);

            if ($intervalDays !== null) {
                CourseUser::where('tariff_id', $tariff->id)->get()
                    ->each(fn (CourseUser $p) => $this->billing->setPeriod($p, $intervalDays));
            }

            $this->dropEmpty($user);

            return $tariff;
        });
    }

    public function delete(StudentTariff $tariff): void
    {
        DB::transaction(function () use ($tariff) {
            CourseUser::where('tariff_id', $tariff->id)->update(['tariff_id' => null]);
            $tariff->delete();
        });
    }

    private function dropEmpty(User $user): void
    {
        StudentTariff::where('user_id', $user->id)
            ->whereDoesntHave('enrollments')
            ->delete();
    }

    /**
     * Подсказки по прошлым оплатам для курсов без тарифа.
     *
     * @return Collection<int, array{course_ids: int[], amountCents: int, paidAt: \Illuminate\Support\Carbon}>
     */
    public function suggestions(User $user): Collection
    {
        $untariffed = CourseUser::where('user_id', $user->id)
            ->whereIn('status', ['active', 'suspended'])
            ->whereNull('tariff_id')
            ->pluck('course_id');

        return $untariffed->isEmpty() ? collect() : $this->suggestionsFrom($untariffed, $this->paidPayments([$user->id]));
    }

    /**
     * Состоявшиеся оплаты учеников, свежие сверху.
     *
     * @param  int[]  $userIds
     */
    public function paidPayments(array $userIds): Collection
    {
        return Payment::whereIn('user_id', $userIds)
            ->where('status', 'succeeded')
            ->where('is_promise', false)
            ->whereNotNull('paid_at')
            ->orderByDesc('paid_at')
            ->get(['id', 'user_id', 'course_id', 'amount_cents', 'paid_at', 'note']);
    }

    /** То же по готовым данным одного ученика (список «Без цены» считает всех разом). */
    public function suggestionsFrom(Collection $untariffed, Collection $payments): Collection
    {
        $out = collect();
        $covered = [];
        foreach ($untariffed as $courseId) {
            if (isset($covered[$courseId])) {
                continue;
            }
            // Опора — самая свежая оплата курса; если это 0 ₽ из пакета, то
            // сумма пакета записана на другой курс в тот же момент.
            $latest = $payments->first(fn ($p) => $p->course_id === $courseId);
            $last = match (true) {
                $latest === null => null,
                $latest->amount_cents > 0 => $latest,
                default => $payments->first(fn ($p) => $p->amount_cents > 0 && $p->paid_at->equalTo($latest->paid_at)),
            };
            if (! $last || ! $untariffed->contains($last->course_id)) {
                continue;
            }
            // Курсы, продлённые той же пакетной оплатой: 0 ₽ в тот же момент.
            $siblings = $payments
                ->filter(fn ($p) => $p->amount_cents === 0 && $p->paid_at->equalTo($last->paid_at)
                    && str_contains(mb_strtolower((string) $p->note), 'пакет'))
                ->pluck('course_id');
            // Пакет был на большее число курсов (один потом убрали) — его
            // сумма для оставшегося курса не цена.
            if ($siblings->diff($untariffed)->isNotEmpty()) {
                continue;
            }

            $ids = collect([$last->course_id])->merge($siblings)->unique()->values()->all();
            foreach ($ids as $id) {
                $covered[$id] = true;
            }
            $out->push(['course_ids' => $ids, 'amountCents' => (int) $last->amount_cents, 'paidAt' => $last->paid_at]);
        }

        return $out;
    }
}
