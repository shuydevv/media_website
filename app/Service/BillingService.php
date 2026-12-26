<?php

namespace App\Service;

use App\Models\Course;
use App\Models\CourseUser;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentConfirmedNotification;
use App\Service\Pricing\PromoLookup;
use App\Service\Pricing\PromoPricing;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class BillingService
{
    public const PROMISE_DAYS = 5;
    public const MONTH = 30;

    /**
     * «Раз в 2 недели» — ровно половина календарного месяца (решение
     * 26.12.2026: честно, 24 оплаты в год, а не 26). 14 — только обозначение
     * в billing_interval_days, дни по нему не считаются.
     */
    public const HALF_MONTH = 14;

    public const ALLOWED_INTERVALS = [self::HALF_MONTH, self::MONTH];

    /**
     * Порог "слишком большого разрыва" для recordPayment() — один и тот же
     * для всех периодичностей (не зависит от billing_interval_days), в том
     * числе для двухнедельного плана.
     */
    public const MAX_CATCH_UP_DAYS = 30;

    public function __construct(private EnrollmentService $enroll)
    {
    }

    /**
     * Активные ученики курса, у которых прямо сейчас есть доступ (не
     * приостановлен просрочкой) — общий источник "кому слать курсовые
     * уведомления" (запись урока появилась, урок скоро начнётся и т.п.),
     * тот же billing-фильтр, что уже применяется в HomeworkController и
     * DashboardController для списков.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public function activeStudentsWithAccess(Course $course): \Illuminate\Support\Collection
    {
        return $course->students()
            ->wherePivot('status', 'active')
            ->get()
            ->filter(fn (User $user) => $this->hasAccess($user, $course))
            ->values();
    }

    public function hasAccess(User $user, Course $course): bool
    {
        $pivot = $this->pivot($user, $course);
        if (!$pivot || $pivot->status !== 'active') {
            return false;
        }

        if ($pivot->billing_interval_days === null) {
            // Не на регулярной оплате (промокод/ручной разовый доступ) — старая логика.
            return $pivot->expires_at === null || $pivot->expires_at->gte(now());
        }

        if ($pivot->next_payment_due_at === null) {
            // Защитный случай: recordPayment() всегда пишет оба поля вместе,
            // так что это не должно происходить — не блокируем из-за рассинхрона данных.
            return true;
        }

        if (now()->lt($pivot->next_payment_due_at)) {
            return true;
        }

        // Просрочка — доступ остаётся только если ещё действует обещанный платёж.
        return $pivot->promised_payment_expires_at !== null
            && now()->lt($pivot->promised_payment_expires_at);
    }

    public function isPastDue(User $user, Course $course): bool
    {
        $pivot = $this->pivot($user, $course);

        return $pivot
            && $pivot->status === 'active'
            && $pivot->billing_interval_days !== null
            && $pivot->next_payment_due_at !== null
            && now()->gte($pivot->next_payment_due_at);
    }

    public function isPromiseAvailable(User $user, Course $course): bool
    {
        $pivot = $this->pivot($user, $course);

        return $this->isPastDue($user, $course) && $pivot->promised_payment_used_at === null;
    }

    /**
     * Обещанный платёж сейчас в силе: доступ уже держится не по обычному
     * сроку оплаты, а на честном слове, и ещё не истёк.
     */
    public function isPromiseActive(User $user, Course $course): bool
    {
        $pivot = $this->pivot($user, $course);

        return $pivot !== null
            && $pivot->promised_payment_expires_at !== null
            && now()->lt($pivot->promised_payment_expires_at);
    }

    public function promiseDaysLeft(User $user, Course $course): ?int
    {
        $pivot = $this->pivot($user, $course);
        if (!$pivot || !$this->isPromiseActive($user, $course)) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($pivot->promised_payment_expires_at->copy()->startOfDay(), false);
    }

    public function dueInDays(User $user, Course $course): ?int
    {
        $pivot = $this->pivot($user, $course);
        if (!$pivot || $pivot->billing_interval_days === null || !$pivot->next_payment_due_at) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($pivot->next_payment_due_at->copy()->startOfDay(), false);
    }

    public function nextDueDate(User $user, Course $course): ?Carbon
    {
        return $this->pivot($user, $course)?->next_payment_due_at;
    }

    public function isBillingEnabled(User $user, Course $course): bool
    {
        return $this->pivot($user, $course)?->billing_interval_days !== null;
    }

    public function intervalDays(User $user, Course $course): ?int
    {
        return $this->pivot($user, $course)?->billing_interval_days;
    }

    public function attachedPromoCode(User $user, Course $course): ?\App\Models\PromoCode
    {
        return $this->pivot($user, $course)?->promoCode;
    }

    /**
     * Пока нет реального шлюза, включение автоплатежа ничего физически не
     * списывает — это просто флаг, который переключает уведомления (см.
     * BillingBannerComposer): при автоплатеже баннер "скоро оплата" не нужен,
     * пользователя просто предупреждают письмом. Баннер "доступ приостановлен"
     * при просрочке показывается в любом случае, независимо от автоплатежа.
     */
    public function isAutopayEnabled(User $user, Course $course): bool
    {
        return (bool) $this->pivot($user, $course)?->autopay_enabled;
    }

    public function setAutopayEnabled(User $user, Course $course, bool $enabled): void
    {
        $pivot = $this->pivotOrFail($user, $course);
        $pivot->autopay_enabled = $enabled;
        $pivot->save();
    }

    /**
     * Единая точка записи успешного платежа — используется и ручной
     * фиксацией администратором, и (в будущем) обработчиком вебхука шлюза.
     *
     * @param array{
     *   billing_interval_days?: int|null,
     *   paid_at?: \DateTimeInterface|string|null,
     *   currency?: string,
     *   recorded_by_user_id?: int|null,
     *   note?: string|null,
     * } $meta
     */
    public function recordPayment(User $user, Course $course, int $amountCents, string $method, array $meta = []): Payment
    {
        return DB::transaction(function () use ($user, $course, $amountCents, $method, $meta) {
            $pivot = CourseUser::where('user_id', $user->id)->where('course_id', $course->id)->first();

            if (!$pivot) {
                $this->enroll->enrollUser($user, $course, [
                    'source' => $method === 'manual' ? 'manual' : 'payment',
                ]);
                $pivot = CourseUser::where('user_id', $user->id)->where('course_id', $course->id)->firstOrFail();
            }

            $intervalDays = $meta['billing_interval_days'] ?? $pivot->billing_interval_days ?? 30;
            $paidAt = isset($meta['paid_at']) ? Carbon::parse($meta['paid_at']) : now();

            // Снимок до платежа — для кнопки «отменить» в CRM (rollbackPayment()).
            $rollbackState = [];
            foreach (self::ROLLBACK_FIELDS as $field) {
                $value = $pivot->getAttribute($field);
                $rollbackState[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value;
            }

            $pivot->status = 'active';
            [$nextDue, $anchorDay] = $this->scheduleAfterPayment($pivot, $paidAt, $intervalDays);
            $pivot->next_payment_due_at = $nextDue;
            $pivot->billing_anchor_day = $anchorDay;
            $pivot->billing_interval_days = $intervalDays;
            // Платёж всегда переводит запись на регулярную оплату — дата
            // ручного/промо зачисления (expires_at) дальше не нужна, а если
            // её оставить, enrollments:expire заморозит запись по старой дате
            // (то же, что делает AccessController).
            $pivot->expires_at = null;
            $pivot->promised_payment_used_at = null;
            $pivot->promised_payment_expires_at = null;
            $pivot->reminder_sent_at = null;
            // Новый платёж закрывает и просрочку, и обещанный период — сбрасываем
            // оба dedup-флага уведомлений, иначе при следующей просрочке эти
            // уведомления больше никогда не придут (колонка так и останется
            // занятой с первого раза).
            $pivot->overdue_notified_at = null;
            $pivot->promise_expiring_notified_at = null;
            // Пометка админа «напомнил» относится к закрытому периоду.
            $pivot->admin_reminded_at = null;
            $pivot->admin_reminded_by = null;
            $pivot->save();

            $payment = Payment::create([
                'course_user_id' => $pivot->id,
                'user_id' => $user->id,
                'course_id' => $course->id,
                'amount_cents' => $amountCents,
                'currency' => $meta['currency'] ?? 'RUB',
                'method' => $method,
                'status' => 'succeeded',
                'is_promise' => false,
                'paid_at' => $paidAt,
                'recorded_by_user_id' => $meta['recorded_by_user_id'] ?? null,
                'note' => $meta['note'] ?? null,
                'rollback_state' => $rollbackState,
            ]);

            // 0 ₽ — второй курс пакета (вся сумма записана на первый, см.
            // AccessController): «оплата получена» на ноль рублей ученика запутает.
            if ($amountCents > 0) {
                $user->notify(new PaymentConfirmedNotification($payment));
            }

            return $payment;
        });
    }

    /**
     * Поля course_user, которые меняет recordPayment() — их снимок кладётся
     * в payments.rollback_state.
     */
    public const ROLLBACK_FIELDS = [
        'status', 'billing_interval_days', 'billing_anchor_day', 'next_payment_due_at', 'expires_at',
        'promised_payment_used_at', 'promised_payment_expires_at', 'reminder_sent_at',
        'overdue_notified_at', 'promise_expiring_notified_at',
        'admin_reminded_at', 'admin_reminded_by',
    ];

    /**
     * До какой даты продлится доступ после оплаты от $paidAt.
     *
     * Новый период всегда считается поверх уже установленной даты платежа,
     * а не от дня фактической оплаты — уроки за период с 5 по 5 число всё
     * равно шли по расписанию, даже если оплатили 10-го. Это верно и для
     * досрочной оплаты, и для небольшого опоздания. Откатываемся к дате
     * оплаты только если старой даты вообще нет (самый первый платёж) или
     * просрочка больше MAX_CATCH_UP_DAYS — порог фиксированный и одинаковый
     * для любой периодичности (в том числе для двухнедельного плана), не
     * привязан к billing_interval_days. Для ручного/промо зачисления
     * (billing_interval_days пусто) старая дата — expires_at.
     * Тот же расчёт повторяет окно «Оплатил» в CRM (layout.blade.php) для
     * предпросмотра — при правке меняй оба места.
     */
    public function nextDueAfterPayment(CourseUser $pivot, \DateTimeInterface $paidAt, int $intervalDays): Carbon
    {
        return $this->scheduleAfterPayment($pivot, $paidAt, $intervalDays)[0];
    }

    /**
     * [новая дата «до», число графика для course_user.billing_anchor_day].
     *
     * «Месяц» (30) — календарный: то же число следующего месяца, иначе дата
     * сползала бы (16 окт → 15 ноя → 15 дек → 14 янв), и выравнивается по
     * числу графика — так после февраля 28-е снова становится 31-м. Число
     * графика: сохранённое у записи → число первой оплаты с суммой (старые
     * записи) → день оплаты. При возврате после перерыва больше
     * MAX_CATCH_UP_DAYS график начинается заново от дня оплаты.
     * Полмесяца (HALF_MONTH) — чередование двух чисел через 15 дней: 5-е и
     * 20-е (nextHalfMonth()), две такие оплаты всегда дают ровно месяц.
     */
    public function scheduleAfterPayment(CourseUser $pivot, \DateTimeInterface $paidAt, int $intervalDays): array
    {
        $paidAt = Carbon::instance($paidAt);
        $baseline = $pivot->next_payment_due_at
            ?? ($pivot->billing_interval_days === null ? $pivot->expires_at : null);

        $restart = $baseline === null || $baseline->copy()->addDays(self::MAX_CATCH_UP_DAYS)->lt($paidAt);
        if ($restart) {
            $baseline = $paidAt;
        }

        if ($intervalDays === self::HALF_MONTH) {
            $anchorDay = $restart ? $paidAt->day : ($pivot->billing_anchor_day ?? $this->firstPaymentDay($pivot));

            return self::nextHalfMonth($baseline, $anchorDay);
        }

        $anchorDay = $restart
            ? $paidAt->day
            : ($pivot->billing_anchor_day ?? $this->firstPaymentDay($pivot) ?? $baseline->day);

        return [self::snapToAnchorDay($baseline->copy()->addMonthNoOverflow(), $anchorDay), $anchorDay];
    }

    /**
     * Следующая дата графика «раз в полмесяца» и число графика. Дата не на
     * графике (сдвинули вручную) начинает новый график от себя — период
     * всегда ровно полмесяца. Тот же расчёт — в окне «Оплатил»
     * (layout.blade.php, nextHalfMonth()), при правке меняй оба места.
     *
     * @return array{0: Carbon, 1: int}
     */
    public static function nextHalfMonth(Carbon $from, ?int $anchorDay): array
    {
        $last = $from->daysInMonth;
        $onDay = fn (int $day) => $from->day === min($day, $last);
        if ($anchorDay === null || ! ($onDay(self::halfMonthDays($anchorDay)[0]) || $onDay(self::halfMonthDays($anchorDay)[1]))) {
            $anchorDay = $from->day;
        }

        [$first, $second] = self::halfMonthDays($anchorDay);
        if ($from->day === $first) {
            return [$from->copy()->day(min($second, $last)), $anchorDay];
        }

        return [$from->copy()->startOfMonth()->addMonth()->setTimeFrom($from)->day($first), $anchorDay];
    }

    /** Два числа месяца, по которым идёт оплата: 5 → [5, 20], 20 → [5, 20]. */
    private static function halfMonthDays(int $anchorDay): array
    {
        return $anchorDay <= 15 ? [$anchorDay, $anchorDay + 15] : [$anchorDay - 15, $anchorDay];
    }

    /**
     * Перевести запись на оплату раз в месяц или раз в полмесяца (решает
     * только админ — вместе с ценой, Payments\Tariffs::save()). Оплаченная
     * дата не меняется, новый период — со следующей оплаты.
     */
    public function setPeriod(CourseUser $pivot, int $days): void
    {
        if (! in_array($days, self::ALLOWED_INTERVALS, true)) {
            throw new \InvalidArgumentException('Unsupported billing interval');
        }
        $current = $pivot->billing_interval_days;
        if ($current === $days) {
            return;
        }

        if ($current === null) {
            // Доступ по дате: помесячный остаётся как есть, бессрочный не трогаем.
            if ($days === self::MONTH || $pivot->expires_at === null) {
                return;
            }
            $pivot->next_payment_due_at = $pivot->expires_at;
            $pivot->billing_anchor_day = $pivot->expires_at->day;
            $pivot->expires_at = null;
        } elseif ($days === self::MONTH && $pivot->next_payment_due_at) {
            // Месяц идёт от той половины, на которой остановились; для конца
            // февраля берём настоящее число графика (30-е), а не 28-е.
            $due = $pivot->next_payment_due_at;
            $pivot->billing_anchor_day = collect($pivot->billing_anchor_day ? self::halfMonthDays($pivot->billing_anchor_day) : [])
                ->first(fn (int $day) => min($day, $due->daysInMonth) === $due->day) ?? $due->day;
        }
        $pivot->billing_interval_days = $days;
        $pivot->save();
    }

    /** Насколько далеко (в днях) дата может «притянуться» к числу первой оплаты. */
    public const ANCHOR_SNAP_DAYS = 3;

    /**
     * Выравнивает дату по числу первой оплаты курса: после февраля 28-е
     * снова становится 31-м, а сползшие на день-два старые даты (17-е при
     * первой оплате 16-го) возвращаются к своему числу. Только если разница
     * не больше ANCHOR_SNAP_DAYS — сознательно сдвинутую дату (подарили
     * неделю) не трогаем. Тот же расчёт — в окне «Оплатил» (layout.blade.php).
     */
    public static function snapToAnchorDay(Carbon $date, ?int $anchorDay): Carbon
    {
        if ($anchorDay === null) {
            return $date;
        }

        $candidate = $date->copy()->day(min($anchorDay, $date->daysInMonth));

        return abs($candidate->diffInDays($date, false)) <= self::ANCHOR_SNAP_DAYS ? $candidate : $date;
    }

    /**
     * Число месяца первой оплаты с суммой по этой записи — опора графика для
     * старых записей без billing_anchor_day. Нулевые платежи не берём: так
     * пишутся правки даты карандашом в CRM (paid_at = день правки).
     */
    public function firstPaymentDay(CourseUser $pivot): ?int
    {
        $first = Payment::query()
            ->where('course_user_id', $pivot->id)
            ->where('status', 'succeeded')
            ->where('is_promise', false)
            ->where('amount_cents', '>', 0)
            ->orderBy('paid_at')
            ->first();

        return $first?->paid_at ? Carbon::parse($first->paid_at)->day : null;
    }

    /**
     * Отмена ошибочно внесённого платежа: удаляет его и возвращает запись
     * course_user в состояние до него. Только последний платёж по записи и
     * только со снимком (rollback_state) — иначе «вернуть как было» не к чему.
     * Уведомление «оплата получена» уже ушло, его не отозвать.
     */
    public function rollbackPayment(Payment $payment): CourseUser
    {
        return DB::transaction(function () use ($payment) {
            $pivot = CourseUser::whereKey($payment->course_user_id)->lockForUpdate()->firstOrFail();

            if (!$this->canRollback($payment)) {
                throw new \DomainException('Этот платёж отменить нельзя.');
            }

            foreach (self::ROLLBACK_FIELDS as $field) {
                if (array_key_exists($field, $payment->rollback_state)) {
                    $pivot->setAttribute($field, $payment->rollback_state[$field]);
                }
            }
            $pivot->save();
            $payment->delete();

            return $pivot;
        });
    }

    public function canRollback(Payment $payment): bool
    {
        if ($payment->is_promise || !is_array($payment->rollback_state)) {
            return false;
        }

        $latestId = Payment::where('course_user_id', $payment->course_user_id)
            ->orderByDesc('id')->value('id');

        return $latestId === $payment->id;
    }

    public function grantPromisedPayment(User $user, Course $course): Payment
    {
        return DB::transaction(function () use ($user, $course) {
            if (!$this->isPromiseAvailable($user, $course)) {
                throw new \DomainException('Обещанный платёж недоступен для этой записи прямо сейчас.');
            }

            $pivot = $this->pivotOrFail($user, $course);
            $expiresAt = now()->addDays(self::PROMISE_DAYS);

            $pivot->promised_payment_expires_at = $expiresAt;
            $pivot->promised_payment_used_at = now();
            // Обещанный платёж снимает текущую просрочку (доступ снова есть) и
            // открывает новое окно на дедлайн "обещание скоро истечёт" — оба
            // dedup-флага нужно перевзвести.
            $pivot->overdue_notified_at = null;
            $pivot->promise_expiring_notified_at = null;
            $pivot->save();

            return Payment::create([
                'course_user_id' => $pivot->id,
                'user_id' => $user->id,
                'course_id' => $course->id,
                'amount_cents' => 0,
                'currency' => 'RUB',
                'method' => 'promised',
                'status' => 'succeeded',
                'is_promise' => true,
                'promise_expires_at' => $expiresAt,
                'paid_at' => null,
            ]);
        });
    }

    /**
     * Подключает промокод со скидкой к записи на курс — постоянно, пока не снят.
     * Валидируется один раз, в момент подключения (см. PromoLookup); лимит
     * использований (used_count) увеличивается тоже только сейчас, не на
     * каждый платёжный цикл.
     */
    public function applyPromoCode(User $user, Course $course, string $code): \App\Models\PromoCode
    {
        [$promo, $error] = PromoLookup::find(
            $code,
            $course->id,
            'discount',
            'Этот промокод не даёт скидку на регулярную оплату.'
        );

        if (!$promo) {
            throw new \DomainException($error);
        }

        return DB::transaction(function () use ($promo, $user, $course) {
            // lockForUpdate: без этого два параллельных applyPromoCode() (или
            // конкурентный access-редемпшн того же кода из RedeemController)
            // оба видят один used_count из PromoLookup::find() выше и оба
            // проходят проверку лимита — используем ещё раз, уже под
            // блокировкой, прежде чем инкрементить.
            $locked = \App\Models\PromoCode::whereKey($promo->id)->lockForUpdate()->first();

            if (!is_null($locked->max_uses) && $locked->used_count >= $locked->max_uses) {
                throw new \DomainException('Достигнут лимит использований промокода');
            }

            // lockForUpdate тоже на пивоте — без этого два параллельных
            // applyPromoCode() для одной и той же записи оба видят
            // promo_code_id === null и оба проходят проверку ниже, тратя
            // used_count дважды на один и тот же слот подписки.
            $pivot = CourseUser::where('user_id', $user->id)
                ->where('course_id', $course->id)
                ->lockForUpdate()
                ->first();

            if (!$pivot) {
                throw new \DomainException('User is not enrolled in this course.');
            }

            // В UI форма подключения кода скрыта, если код уже подключён, но
            // это только фронтовая защита — прямой POST на
            // student.billing.promo.apply/admin.billing.promo.store раньше
            // позволял переподключать коды поверх старого сколько угодно раз,
            // каждый раз тратя used_count без какого-либо per-user лимита
            // (в отличие от access-кодов, которые защищены уникальным
            // индексом на promo_redemptions).
            if ($pivot->promo_code_id !== null) {
                throw new \DomainException('К этой записи уже подключён промокод — сначала отключите текущий.');
            }

            $pivot->promo_code_id = $locked->id;
            $pivot->save();

            $locked->increment('used_count');

            return $locked;
        });
    }

    public function removePromoCode(User $user, Course $course): void
    {
        $pivot = $this->pivotOrFail($user, $course);
        $pivot->promo_code_id = null;
        $pivot->save();
    }

    /**
     * Реальная сумма к оплате за эту запись: базовая цена курса, либо со
     * скидкой, если к записи подключён промокод (PromoPricing — та же чистая
     * функция, что уже применяется в предпросмотре чекаута).
     */
    public function priceForEnrollment(User $user, Course $course): int
    {
        $base = (int) ($course->price_cents ?? 0);

        $pivot = $this->pivot($user, $course);
        if ($pivot && $pivot->promo_code_id && $pivot->promoCode) {
            return PromoPricing::apply($base, $pivot->promoCode);
        }

        return $base;
    }

    private function pivot(User $user, Course $course): ?CourseUser
    {
        return CourseUser::where('user_id', $user->id)->where('course_id', $course->id)->first();
    }

    private function pivotOrFail(User $user, Course $course): CourseUser
    {
        return $this->pivot($user, $course) ?? throw new \DomainException('User is not enrolled in this course.');
    }
}
