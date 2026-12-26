<?php

namespace App\Service\Payments;

use App\Models\Course;
use App\Models\CourseUser;
use App\Models\Payment;
use App\Models\StudentTariff;
use App\Models\User;
use App\Service\BillingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Цены учеников без ручной работы. Цена закрепляется за учеником
 * (StudentTariff) при выдаче курса или при первой записанной оплате и
 * дальше сама не меняется: новая цена курса на закреплённых не влияет,
 * поднять можно только руками (решение 26.12.2026).
 *
 * Если цену нельзя определить наверняка (старый ученик со своей ценой
 * добавил или убрал курс, цена за две недели), она не угадывается — ученик
 * попадает в список «Без цены» (unpriced()).
 */
class StudentPricing
{
    private const LIVE = ['active', 'suspended'];

    public function __construct(private Tariffs $tariffs)
    {
    }

    /**
     * Обычная цена (за месяц, для полумесяца — половина): один курс — его цена, два — пакет из
     * config/legal.php. Для трёх и больше обычной цены нет.
     *
     * @param  Collection<int, Course>  $courses
     */
    public function standardPrice(Collection $courses, int $intervalDays = BillingService::MONTH): ?int
    {
        $prices = $courses->map(fn (Course $c) => (int) $c->price_cents)->filter(fn (int $cents) => $cents > 0);

        $month = match ($prices->count()) {
            1 => $prices->first(),
            2 => min($prices->sum(), $this->packagePrice() ?? PHP_INT_MAX),
            default => null,
        };

        return $month === null ? null : self::forPeriod($month, $intervalDays);
    }

    /** Месячная сумма за нужный период: полмесяца — ровно половина. */
    private static function forPeriod(int $monthCents, int $intervalDays): int
    {
        return $intervalDays === BillingService::HALF_MONTH ? intdiv($monthCents, 2) : $monthCents;
    }

    public function packagePrice(): ?int
    {
        $rub = config('legal.prices.2');

        return $rub ? (int) $rub * 100 : null;
    }

    /** Платил ли ученик раньше: тогда у него могла быть своя, старая цена. */
    public function hasPaidBefore(User $user): bool
    {
        return Payment::where('user_id', $user->id)
            ->where('status', 'succeeded')->where('is_promise', false)->where('amount_cents', '>', 0)
            ->exists();
    }

    /**
     * Ученику только что выдали курсы, цену не ввели: закрепляем обычную.
     *
     * @param  int[]  $newCourseIds
     */
    public function assignForNewCourses(User $user, array $newCourseIds): void
    {
        if (! $this->isPriceable($user) || $newCourseIds === []) {
            return;
        }

        $live = $this->livePivots($user);
        $priced = $live->whereNotNull('tariff_id');
        $new = $live->whereNull('tariff_id')->whereIn('course_id', $newCourseIds);
        $unpricedBefore = $live->filter(fn (CourseUser $p) => $this->needsPrice($p))->whereNotIn('course_id', $newCourseIds);
        if ($new->isEmpty() || $unpricedBefore->isNotEmpty() || ! $this->isMonthly($new->concat($priced))) {
            return;
        }

        $tariffIds = $priced->pluck('tariff_id')->unique();
        if ($tariffIds->count() > 1) {
            return;
        }

        $tariff = $tariffIds->isEmpty() ? null : StudentTariff::find($tariffIds->first());
        $guessable = $tariff
            ? $tariff->amount_cents === $this->standardPrice($priced->pluck('course'))
            : ! $this->hasPaidBefore($user);
        $all = $priced->concat($new);
        $amount = $this->standardPrice($all->pluck('course'));
        if ($guessable && $amount !== null) {
            $this->tariffs->save($user, $all->pluck('course_id')->all(), $amount, $tariff);
        }
    }

    /**
     * Курсы закрыты. Цена пакета за оставшийся курс уже не верна: обычная —
     * пересчитывается, своя — снимается (ученик уйдёт в «Без цены»).
     *
     * @param  int[]  $courseIds
     */
    public function coursesRemoved(User $user, array $courseIds): void
    {
        $removed = CourseUser::with('course')->where('user_id', $user->id)
            ->whereIn('course_id', $courseIds)->whereNotNull('tariff_id')->get();

        foreach ($removed->groupBy('tariff_id') as $tariffId => $gone) {
            $tariff = StudentTariff::find($tariffId);
            $left = $this->livePivots($user)->where('tariff_id', $tariffId)->whereNotIn('course_id', $courseIds);
            if (! $tariff) {
                continue;
            }

            $wasStandard = $tariff->amount_cents === $this->standardPrice($left->concat($gone)->pluck('course')->filter(), $tariff->interval_days);
            $amount = $this->standardPrice($left->pluck('course'), $tariff->interval_days);
            if ($left->isNotEmpty() && $wasStandard && $amount !== null) {
                $this->tariffs->save($user, $left->pluck('course_id')->all(), $amount, $tariff);
            } else {
                $this->tariffs->delete($tariff);
            }
        }
    }

    /**
     * Записана оплата: если у курсов ещё нет цены, закрепляем
     * заплаченную сумму. Уже закреплённую цену оплата не меняет.
     *
     * @param  int[]  $courseIds  все курсы, которые продлила эта оплата
     */
    public function pinFromPayment(User $user, array $courseIds, int $amountCents): void
    {
        if (! $this->isPriceable($user) || $amountCents < 100) {
            return;
        }

        $live = $this->livePivots($user);
        $paid = $live->whereIn('course_id', $courseIds);
        $tariffIds = $paid->pluck('tariff_id')->filter()->unique();
        if (! $paid->contains(fn (CourseUser $p) => $this->needsPrice($p)) || $paid->contains(fn (CourseUser $p) => (bool) $p->promo_code_id)) {
            return;
        }
        // Период — тот, на который записали оплату; у всех курсов он один.
        $intervals = $paid->map(fn (CourseUser $p) => $p->billing_interval_days ?? BillingService::MONTH)->unique();
        if ($intervals->count() > 1) {
            return;
        }
        // Оплата закрыла лишь часть уже заведённого пакета — не разбираем его.
        if ($live->whereIn('tariff_id', $tariffIds)->whereNotIn('course_id', $courseIds)->isNotEmpty()) {
            return;
        }

        $this->tariffs->save($user, $paid->pluck('course_id')->all(), $amountCents, null, null, $intervals->first());
    }

    /** Отменён ошибочный платёж: снимаем цену, закреплённую им же. */
    public function undoPaymentPin(Payment $payment): void
    {
        if ($payment->amount_cents <= 0 || ! $payment->created_at) {
            return;
        }

        StudentTariff::where('user_id', $payment->user_id)
            ->whereNull('set_by')
            ->where('amount_cents', $payment->amount_cents)
            ->whereBetween('created_at', [$payment->created_at, $payment->created_at->copy()->addMinute()])
            ->whereHas('enrollments', fn ($q) => $q->where('course_id', $payment->course_id))
            ->get()
            ->each(fn (StudentTariff $t) => $this->tariffs->delete($t));
    }

    /**
     * Ученики с активными курсами без закреплённой цены и предложение, что
     * записать. amountCents = null — сумму должен вписать админ. В общем
     * списке — только «Активный ученик» по CRM (User::crmStatus()): ушедшие
     * и просрочившие оплату не нужны. Для одного ученика статус не важен.
     *
     * @return Collection<int, array{key: string, user: User, courseIds: int[], titles: string, amountCents: ?int, interval: int, hint: string, period: string}>
     */
    public function unpriced(?User $only = null): Collection
    {
        $byUser = CourseUser::with(['course', 'tariff'])
            ->whereIn('status', self::LIVE)
            ->whereHas('course')
            ->whereIn('user_id', User::visibleInCrm()->where('role', User::ROLE_READER)
                ->when($only, fn ($q) => $q->whereKey($only->id))->select('id'))
            ->get()
            ->groupBy('user_id')
            ->filter(fn (Collection $pivots) => $pivots->contains(fn ($p) => $this->needsPrice($p)));

        $users = User::with('courses')->whereIn('id', $byUser->keys())->orderBy('first_name')->orderBy('last_name')->get()
            ->when(! $only, fn ($c) => $c->filter(fn (User $u) => $u->crmStatus()['key'] === 'active'));
        $payments = $this->tariffs->paidPayments($byUser->keys()->all())->groupBy('user_id');

        return $users->flatMap(fn (User $user) => $this->proposals(
            $user, $byUser[$user->id], $payments->get($user->id, collect()),
        ))->values();
    }

    /**
     * Сохранить цены из общего списка разом. Пишем только тех, кто всё ещё в
     * списке: страница могла устареть, закреплённую цену не перетираем.
     *
     * @param  array<string, mixed>  $rubByKey  key строки unpriced() => ₽, пусто — пропустить
     */
    public function saveMany(array $rubByKey, ?int $setBy = null): int
    {
        $rows = $this->unpriced()->concat($this->wrongPeriod())->filter(fn (array $r) => filled($rubByKey[$r['key']] ?? null));
        DB::transaction(fn () => $rows->each(fn (array $r) => $this->tariffs->save(
            $r['user'], $r['courseIds'], (int) round($rubByKey[$r['key']] * 100), null, $setBy, $r['interval'],
        )));

        return $rows->count();
    }

    public static function periodLabel(?int $intervalDays): string
    {
        return $intervalDays === BillingService::HALF_MONTH ? 'за 2 недели' : 'за месяц';
    }

    public static function period(iterable $pivots): string
    {
        return collect($pivots)->contains(fn ($p) => (int) $p->billing_interval_days === BillingService::HALF_MONTH)
            ? self::periodLabel(BillingService::HALF_MONTH) : self::periodLabel(BillingService::MONTH);
    }

    /** Все ли курсы ученика оплачиваются помесячно и без промокода на скидку. */
    public function isMonthly(Collection $pivots): bool
    {
        return $pivots->every(fn (CourseUser $p) => $p->billing_interval_days !== BillingService::HALF_MONTH
            && $p->tariff?->interval_days !== BillingService::HALF_MONTH && ! $p->promo_code_id);
    }

    /** @return Collection<int, CourseUser> */
    public function livePivots(User $user): Collection
    {
        return CourseUser::with('course')->where('user_id', $user->id)
            ->whereIn('status', self::LIVE)->whereHas('course')->get();
    }

    /**
     * У ученика стоит один период оплаты, а цена назначена за другой (раньше
     * период ученик переключал сам). Онлайн платит за период цены, лишнего не
     * возьмём, но разобраться должен админ. Строки — как в unpriced().
     */
    public function wrongPeriod(): Collection
    {
        $wrong = fn (CourseUser $p) => $p->status === 'active' && $p->tariff && $p->billing_interval_days !== null
            && $p->billing_interval_days !== $p->tariff->interval_days;

        return CourseUser::with(['course', 'tariff', 'user.courses'])
            ->whereIn('status', self::LIVE)->whereNotNull('tariff_id')->whereHas('course')
            ->whereIn('user_id', User::visibleInCrm()->where('role', User::ROLE_READER)->select('id'))
            ->get()
            ->groupBy('tariff_id')
            ->filter(fn (Collection $g) => $g->contains($wrong) && $g->first()->user->crmStatus()['key'] === 'active')
            ->map(function (Collection $g) {
                $tariff = $g->first()->tariff;
                $toHalf = $tariff->interval_days === BillingService::MONTH;
                $interval = $toHalf ? BillingService::HALF_MONTH : BillingService::MONTH;

                return [
                    'key' => $g->first()->user_id.'-'.$g->pluck('course_id')->sort()->implode('_'),
                    'user' => $g->first()->user,
                    'courseIds' => $g->pluck('course_id')->values()->all(),
                    'titles' => $g->pluck('course.title')->implode(' + '),
                    'amountCents' => $toHalf ? self::forPeriod($tariff->amount_cents, $interval) : $tariff->amount_cents * 2,
                    'interval' => $interval,
                    'hint' => 'сейчас цена '.self::rub($tariff->amount_cents).' '.self::periodLabel($tariff->interval_days),
                    'period' => self::periodLabel($interval),
                ];
            })
            ->values();
    }

    private function proposals(User $user, Collection $pivots, Collection $payments): Collection
    {
        $intervalOf = fn (Collection $group) => $group->contains(fn ($p) => $p->billing_interval_days === BillingService::HALF_MONTH)
            ? BillingService::HALF_MONTH : BillingService::MONTH;
        $row = function (Collection $group, ?int $amount, string $hint) use ($user, $intervalOf) {
            $interval = $intervalOf($group);

            return [
                'key' => $user->id.'-'.$group->pluck('course_id')->sort()->implode('_'),
                'user' => $user,
                'courseIds' => $group->pluck('course_id')->values()->all(),
                'titles' => $group->pluck('course.title')->implode(' + '),
                'amountCents' => $amount,
                'interval' => $interval,
                'hint' => $hint,
                'period' => self::periodLabel($interval),
            ];
        };

        $unpriced = $pivots->whereNull('tariff_id');
        $rows = collect();
        $covered = [];
        foreach ($this->tariffs->suggestionsFrom($unpriced->pluck('course_id'), $payments) as $s) {
            $group = $unpriced->whereIn('course_id', $s['course_ids']);
            if (! $group->contains(fn ($p) => $this->needsPrice($p)) || $group->contains(fn ($p) => $p->promo_code_id)) {
                continue;
            }
            // Стоит «раз в 2 недели», а заплачено похоже на месяц — берём половину.
            $amount = $s['amountCents'];
            $hint = 'последняя оплата '.$s['paidAt']->format('d.m.Y');
            $month = $this->standardPrice($group->pluck('course'));
            if ($intervalOf($group) === BillingService::HALF_MONTH && $month && $amount > $month * 0.7) {
                $hint .= ', '.self::rub($amount).' — похоже, за месяц, здесь половина';
                $amount = self::forPeriod($amount, BillingService::HALF_MONTH);
            }
            $rows->push($row($group, $amount, $hint));
            $covered = [...$covered, ...$s['course_ids']];
        }

        $rest = $unpriced->whereNotIn('course_id', $covered)->filter(fn ($p) => $this->needsPrice($p));
        if ($rest->isEmpty()) {
            return $rows;
        }

        // Один тариф уже есть — предлагаем общую цену за все курсы.
        $priced = $pivots->whereNotNull('tariff_id');
        if ($rows->isEmpty() && $priced->pluck('tariff_id')->unique()->count() === 1) {
            $was = (int) $priced->first()->tariff?->amount_cents;
            $all = $priced->concat($rest);
            $standard = $was === $this->standardPrice($priced->pluck('course')) && $this->isMonthly($all);

            return $rows->push($row($all, $standard ? $this->standardPrice($all->pluck('course')) : null,
                'добавлен курс, раньше платил '.self::rub($was)));
        }

        if ($rows->isNotEmpty() || $priced->isNotEmpty() ) {
            return $rows->push($row($rest, null, 'впишите цену'));
        }

        return $payments->contains(fn ($p) => $p->amount_cents > 0)
            ? $rows->push($row($rest, null, 'платил за другой набор курсов — впишите цену'))
            : $rows->push($row($rest, $this->standardPrice($rest->pluck('course'), $intervalOf($rest)), 'оплат не было — обычная цена'));
    }

    /** Нужна ли курсу цена: не нужна бессрочному, бесплатному и промодоступу. */
    private function needsPrice(CourseUser $p): bool
    {
        return $p->status === 'active'
            && $p->tariff_id === null
            && ! $p->promo_code_id
            && (int) $p->course?->price_cents > 0
            && ! ($p->billing_interval_days === null && ($p->expires_at === null || $p->source === 'promo'));
    }

    private function isPriceable(User $user): bool
    {
        return $user->isStudent() && ! $user->is_demo && ! $user->crm_excluded;
    }

    public static function rub(int $cents): string
    {
        return number_format($cents / 100, $cents % 100 ? 2 : 0, ',', ' ').' ₽';
    }
}
