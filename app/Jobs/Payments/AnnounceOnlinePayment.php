<?php

namespace App\Jobs\Payments;

use App\Models\Course;
use App\Models\OnlinePayment;
use App\Service\Payments\OnlinePayments;
use App\Service\Telegram\AdminTopics;
use App\Service\Telegram\TelegramApi;
use App\Service\Telegram\TelegramApiException;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Онлайн-оплата → тема «💳 Оплаты» в админ-группе, со звуком. Заодно
 * напоминание: чек в «Мой налог» самозанятый выбивает сам (ЮKassa чеки
 * самозанятым больше не формирует), отметка — в /admin/payments/online.
 */
class AnnounceOnlinePayment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public function __construct(public int $paymentId)
    {
    }

    public function backoff(): array
    {
        return [10, 60, 300, 1800];
    }

    public function handle(): void
    {
        $payment = OnlinePayment::with('user')->find($this->paymentId);
        if (! $payment || ! $payment->user || ! AdminTopics::adminChatId()) {
            return;
        }

        $courses = Course::whereIn('id', $payment->course_ids)->pluck('title')->implode(', ');
        $lines = [
            '💳 <b>Оплата '.e(Money::format($payment->amount_cents)).'</b>'.($payment->is_test ? ' (тестовая)' : ''),
            'Ученик: <a href="'.e(route('admin.user.show', $payment->user)).'">'.e(OnlinePayments::studentName($payment->user)).'</a>',
            'Курсы: '.e($courses),
            'Платил: '.$payment->paidBy().($payment->methodLabel() ? ' · '.e($payment->methodLabel()) : ''),
            '',
            '🧾 Выбить чек в «Мой налог» и отметить: '.e(route('admin.payments.online')),
        ];

        try {
            (new AdminTopics(TelegramApi::funnel()))->postToService('payments', implode("\n", $lines), false);
        } catch (TelegramApiException $e) {
            if ($e->isRateLimited() && $e->retryAfter) {
                $this->release($e->retryAfter + 1);

                return;
            }
            throw $e;
        }
    }
}
