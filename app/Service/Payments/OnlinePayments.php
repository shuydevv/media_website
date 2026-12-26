<?php

namespace App\Service\Payments;

use App\Jobs\Payments\AnnounceOnlinePayment;
use App\Models\Course;
use App\Models\CourseUser;
use App\Models\OnlinePayment;
use App\Models\User;
use App\Service\BillingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Онлайн-оплата обучения через ЮKassa — для ученика (кабинет) и родителя
 * (страница по ссылке, без входа).
 *
 * Что оплачивается («предложение», offers()): тариф ученика (цена, которую
 * ввёл админ; несколько курсов — пакет, одна оплата продлевает все) или
 * курс без тарифа — по цене курса со скидкой промокода (как раньше считал
 * BillingService::priceForEnrollment()). Сумма всегда пересчитывается на
 * сервере — из формы приходит только ключ предложения.
 *
 * Путь платежа: start() → ЮKassa (страница оплаты) → возврат на
 * /pay/return/<uuid> и webhook → refresh()/handleNotification() → apply().
 * Статус всегда берётся запросом в API, а не из webhook-а (его тело можно
 * подделать). apply() продлевает доступ один раз: блокировка строки
 * online_payments + applied_at.
 */
class OnlinePayments
{
    /** Курсы, которые можно продлить: замороженный — только если он в тарифе. */
    private const PAYABLE_STATUSES = ['active', 'suspended'];

    public function __construct(
        private YooKassaClient $api,
        private BillingService $billing,
        private StudentPricing $pricing,
    ) {
    }

    public static function enabled(): bool
    {
        return (bool) config('yookassa.enabled');
    }

    /** Открыта ли оплата этому человеку: включена всем или он — проверяющий ЮKassa. */
    public static function enabledFor(?User $user): bool
    {
        return self::enabled() || self::isReviewer($user);
    }

    /** Тестовый профиль для проверки сайта ЮKassa (команда yookassa:reviewer). */
    public static function isReviewer(?User $user): bool
    {
        return $user !== null && $user->is_demo && $user->email === config('yookassa.reviewer_login');
    }

    /**
     * Что ученику (или его родителю) можно оплатить сейчас.
     *
     * @return Collection<int, array{key: string, tariff_id: ?int, amountCents: int, intervalDays: int, isPackage: bool,
     *     rows: Collection<int, array{course: Course, pivot: CourseUser, dueAt: ?Carbon, newDueAt: Carbon, pastDue: bool}>}>
     */
    public function offers(User $user): Collection
    {
        $pivots = CourseUser::query()
            ->where('user_id', $user->id)
            ->whereIn('status', self::PAYABLE_STATUSES)
            ->with(['course', 'tariff', 'promoCode'])
            ->get()
            ->filter(fn (CourseUser $p) => $p->course !== null);

        $offers = collect();

        foreach ($pivots->whereNotNull('tariff_id')->groupBy('tariff_id') as $tariffId => $group) {
            $tariff = $group->first()->tariff;
            if (! $tariff || $tariff->amount_cents < 100) {
                continue;
            }
            $offers->push($this->offer('t'.$tariffId, (int) $tariffId, $tariff->amount_cents, $group, $tariff->interval_days));
        }

        foreach ($pivots->whereNull('tariff_id') as $pivot) {
            // Без тарифа: замороженный курс и бессрочный доступ (без регулярной
            // оплаты и без даты окончания) — оплачивать нечего.
            if ($pivot->status !== 'active') {
                continue;
            }
            if ($pivot->billing_interval_days === null && $pivot->expires_at === null) {
                continue;
            }
            $amount = $this->billing->priceForEnrollment($user, $pivot->course);
            if ($amount < 100) {
                continue;
            }
            $offers->push($this->offer('c'.$pivot->course_id, null, $amount, collect([$pivot]), BillingService::MONTH));
        }

        // Сначала то, что уже просрочено или ближе к сроку.
        return $offers
            ->sortBy(fn ($o) => $o['rows']->min(fn ($r) => $r['dueAt']?->timestamp ?? PHP_INT_MAX))
            ->values();
    }

    /** Продлеваем ровно на тот период, за который назначена сумма, а не на период из записи курса. */
    private function offer(string $key, ?int $tariffId, int $amountCents, Collection $pivots, int $intervalDays): array
    {
        $rows = $pivots
            ->sortBy(fn (CourseUser $p) => $p->course->title)
            ->values()
            ->map(function (CourseUser $p) use ($intervalDays) {
                $dueAt = $p->billing_interval_days !== null ? $p->next_payment_due_at : $p->expires_at;

                return [
                    'course' => $p->course,
                    'pivot' => $p,
                    'dueAt' => $dueAt,
                    'newDueAt' => $this->billing->nextDueAfterPayment($p, now(), $intervalDays),
                    'pastDue' => $dueAt !== null && $dueAt->lte(now()),
                ];
            });

        return [
            'key' => $key,
            'tariff_id' => $tariffId,
            'amountCents' => $amountCents,
            'intervalDays' => $intervalDays,
            'isPackage' => $rows->count() > 1,
            'rows' => $rows,
        ];
    }

    /**
     * Создаёт платёж в ЮKassa и возвращает его с confirmation_url — туда
     * отправляем плательщика. С $method (ключ yookassa.methods) — сразу на
     * страницу этого способа, без него — на общий выбор ЮKassa.
     *
     * @throws \DomainException понятное плательщику сообщение
     */
    public function start(User $user, string $offerKey, string $payer, ?string $method = null): OnlinePayment
    {
        $method = array_key_exists((string) $method, config('yookassa.methods')) ? $method : null;
        if (! self::enabledFor($user)) {
            throw new \DomainException('Онлайн-оплата пока не подключена.');
        }
        if (! self::enabled() && ! $this->api->isConfigured()) {
            throw new \DomainException('Здесь откроется страница оплаты ЮKassa — как только магазин будет подключён.');
        }

        $offer = $this->offers($user)->firstWhere('key', $offerKey);
        if (! $offer) {
            throw new \DomainException('Эта оплата больше недоступна — обновите страницу.');
        }

        $courseIds = $offer['rows']->map(fn ($r) => $r['course']->id)->values()->all();

        // Двойное нажатие: тот же счёт, созданный только что и ещё не
        // оплаченный, — отдаём его, а не заводим второй платёж.
        $recent = OnlinePayment::where('user_id', $user->id)
            ->where('status', OnlinePayment::STATUS_PENDING)
            ->where('amount_cents', $offer['amountCents'])
            ->where('interval_days', $offer['intervalDays'])
            ->where('payer', $payer)
            ->where('payment_method', $method)
            ->where('created_at', '>=', now()->subMinutes(10))
            ->whereNotNull('confirmation_url')
            ->latest('id')
            ->get()
            ->first(fn (OnlinePayment $p) => $p->course_ids == $courseIds);
        if ($recent) {
            return $recent;
        }

        $payment = OnlinePayment::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'tariff_id' => $offer['tariff_id'],
            'course_ids' => $courseIds,
            'amount_cents' => $offer['amountCents'],
            'interval_days' => $offer['intervalDays'],
            'currency' => 'RUB',
            'payer' => $payer,
            'provider' => 'yookassa',
            'payment_method' => $method,
            'idempotence_key' => (string) Str::uuid(),
            'status' => OnlinePayment::STATUS_NEW,
        ]);

        try {
            $object = $this->create($payment, $this->paymentBody($payment, $user, $offer));
        } catch (YooKassaException $e) {
            Log::warning('ЮKassa: платёж не создан', ['online_payment' => $payment->id, 'error' => $e->getMessage()]);
            $payment->update(['status' => OnlinePayment::STATUS_ERROR, 'cancel_reason' => 'create_failed']);

            throw new \DomainException('Не получилось открыть оплату. Попробуйте ещё раз через минуту.');
        }

        $payment->update([
            'provider_payment_id' => $object['id'] ?? null,
            'status' => OnlinePayment::STATUS_PENDING,
            'confirmation_url' => $object['confirmation']['confirmation_url'] ?? null,
            'is_test' => (bool) ($object['test'] ?? false),
        ]);

        if (! $payment->confirmation_url) {
            $payment->update(['status' => OnlinePayment::STATUS_ERROR, 'cancel_reason' => 'no_confirmation_url']);

            throw new \DomainException('Не получилось открыть оплату. Попробуйте ещё раз через минуту.');
        }

        return $payment;
    }

    /**
     * Выбранный способ ЮKassa может отклонить (отключён в магазине) — тогда
     * открываем общую страницу выбора, а не теряем оплату. Тело запроса
     * другое, поэтому и ключ идемпотентности новый.
     */
    private function create(OnlinePayment $payment, array $body): array
    {
        try {
            return $this->api->createPayment($body, $payment->idempotence_key);
        } catch (YooKassaException $e) {
            if (! $payment->payment_method || ! in_array($e->getCode(), [400, 403], true)) {
                throw $e;
            }
            Log::warning('ЮKassa: способ оплаты отклонён', ['online_payment' => $payment->id, 'method' => $payment->payment_method, 'error' => $e->getMessage()]);
            $payment->update(['payment_method' => null, 'idempotence_key' => (string) Str::uuid()]);
            unset($body['payment_method_data']);

            return $this->api->createPayment($body, $payment->idempotence_key);
        }
    }

    private function paymentBody(OnlinePayment $payment, User $user, array $offer): array
    {
        $titles = $offer['rows']->map(fn ($r) => $r['course']->title)->implode(', ');
        $description = Str::limit('Обучение: '.$titles.' — '.self::studentName($user), 125, '…');
        $amount = ['value' => number_format($payment->amount_cents / 100, 2, '.', ''), 'currency' => 'RUB'];

        $body = [
            'amount' => $amount,
            'capture' => true,
            'confirmation' => [
                'type' => 'redirect',
                'return_url' => route('pay.return', $payment->uuid),
            ],
            'description' => $description,
            'metadata' => [
                'online_payment_id' => (string) $payment->id,
                'user_id' => (string) $user->id,
            ],
        ];

        if ($payment->payment_method) {
            $body['payment_method_data'] = ['type' => $payment->payment_method];
        }

        // Чеки от ЮKassa (54-ФЗ) — только для ИП/ООО; самозанятому выключено
        // (config/yookassa.php), чек выбивается в «Мой налог» вручную.
        if (config('yookassa.receipt.enabled') && filled($user->email)) {
            $body['receipt'] = [
                'customer' => ['email' => $user->email],
                'items' => [[
                    'description' => Str::limit('Обучение: '.$titles, 125, '…'),
                    'quantity' => '1.00',
                    'amount' => $amount,
                    'vat_code' => (int) config('yookassa.receipt.vat_code', 1),
                    'payment_mode' => 'full_prepayment',
                    'payment_subject' => 'service',
                ]],
            ];
        }

        return $body;
    }

    /**
     * Перепроверяет платёж в API (возврат со страницы оплаты, опрос по
     * расписанию). Ошибка связи — не беда: проверим в следующий раз.
     */
    public function refresh(OnlinePayment $payment): OnlinePayment
    {
        if (! $payment->provider_payment_id || $payment->applied_at || $payment->isFinal()) {
            return $payment;
        }

        try {
            $object = $this->api->getPayment($payment->provider_payment_id);
        } catch (YooKassaException $e) {
            Log::info('ЮKassa: проверка платежа не удалась', ['online_payment' => $payment->id, 'error' => $e->getMessage()]);

            return $payment;
        }

        return $this->applyObject($payment, $object);
    }

    /**
     * Webhook: тело говорит только «посмотри платёж такой-то» — сам статус
     * запрашиваем в API.
     */
    public function handleNotification(array $body): void
    {
        $id = $body['object']['id'] ?? null;
        $event = (string) ($body['event'] ?? '');
        if (! is_string($id) || ! str_starts_with($event, 'payment.')) {
            return;
        }

        $payment = OnlinePayment::where('provider_payment_id', $id)->first();
        if (! $payment) {
            Log::warning('ЮKassa: уведомление о незнакомом платеже', ['id' => $id, 'event' => $event]);

            return;
        }

        // Ошибка API здесь пробрасывается: ответ не 200 — ЮKassa повторит
        // уведомление, а опрос по расписанию всё равно подхватит.
        $this->applyObject($payment, $this->api->getPayment($id));
    }

    private function applyObject(OnlinePayment $payment, array $object): OnlinePayment
    {
        $status = (string) ($object['status'] ?? '');
        $payment->checked_at = now();

        if (($object['id'] ?? null) !== $payment->provider_payment_id) {
            Log::error('ЮKassa: ответ не о том платеже', ['online_payment' => $payment->id]);
            $payment->save();

            return $payment;
        }

        // Чем заплатили на самом деле — на странице ЮKassa способ могли сменить.
        $payment->payment_method = $object['payment_method']['type'] ?? $payment->payment_method;
        $payment->save();

        if ($status === 'succeeded' && ! empty($object['paid'])) {
            $value = (string) ($object['amount']['value'] ?? '');
            $cents = (int) round(((float) $value) * 100);
            if ($cents !== $payment->amount_cents || ($object['amount']['currency'] ?? '') !== $payment->currency) {
                // Сумма не наша — доступ не продлеваем, разбирается админ.
                Log::error('ЮKassa: сумма оплаты не совпала', ['online_payment' => $payment->id, 'amount' => $object['amount'] ?? null]);
                $payment->status = OnlinePayment::STATUS_ERROR;
                $payment->cancel_reason = 'amount_mismatch';
                $payment->save();

                return $payment;
            }

            $paidAt = isset($object['captured_at']) ? Carbon::parse($object['captured_at'])->setTimezone(config('app.timezone')) : now();

            return $this->apply($payment, $paidAt);
        }

        if ($status === 'canceled') {
            $payment->status = OnlinePayment::STATUS_CANCELED;
            $payment->cancel_reason = Str::limit((string) ($object['cancellation_details']['reason'] ?? ''), 60, '');
        }

        $payment->save();

        return $payment;
    }

    /** Продлевает доступ ровно один раз. */
    public function apply(OnlinePayment $payment, Carbon $paidAt): OnlinePayment
    {
        $applied = DB::transaction(function () use ($payment, $paidAt) {
            /** @var OnlinePayment $locked */
            $locked = OnlinePayment::whereKey($payment->id)->lockForUpdate()->first();
            if ($locked->applied_at) {
                return false;
            }

            $user = $locked->user;
            $courses = Course::whereIn('id', $locked->course_ids)->get()->keyBy('id');
            $payerLabel = $locked->paidBy();

            $paymentIds = [];
            $first = null;
            foreach ($locked->course_ids as $courseId) {
                $course = $courses->get($courseId);
                if (! $course) {
                    continue;
                }
                // Пакет: вся сумма — на первый курс, остальные за 0 ₽ (как
                // пакетная оплата в CRM), чтобы суммы в отчётах не двоились.
                $amount = $first === null ? $locked->amount_cents : 0;
                $record = $this->billing->recordPayment($user, $course, $amount, 'yookassa', [
                    'paid_at' => $paidAt,
                    'billing_interval_days' => $locked->interval_days ?? $locked->tariff?->interval_days ?? BillingService::MONTH,
                    'note' => $first === null
                        ? 'ЮKassa, платил '.$payerLabel.($locked->is_test ? ' (тест)' : '')
                        : 'ЮKassa: пакет — оплата записана на «'.$first->title.'»',
                ]);
                $first ??= $course;
                $paymentIds[] = $record->id;
            }

            // Платил по цене курса — она и закрепляется за учеником.
            if (! $locked->is_test) {
                $this->pricing->pinFromPayment($user, $courses->keys()->all(), $locked->amount_cents);
            }

            if ($locked->corm() > 0) {
                app(\App\Service\FishFoodService::class)->awardSbpPayment($user);
            }

            $locked->forceFill([
                'status' => OnlinePayment::STATUS_SUCCEEDED,
                'paid_at' => $paidAt,
                'applied_at' => now(),
                'checked_at' => now(),
                'payment_ids' => $paymentIds,
            ])->save();

            return true;
        });

        $payment->refresh();
        if ($applied) {
            AnnounceOnlinePayment::dispatch($payment->id)->onQueue(config('telegram_funnel.queue'));
        }

        return $payment;
    }

    public static function studentName(User $user): string
    {
        return trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: ($user->name ?: 'ученик #'.$user->id);
    }
}
